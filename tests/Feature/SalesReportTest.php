<?php

use App\Enums\BookingStatus;
use App\Enums\ReportStatus;
use App\Enums\UserRole;
use App\Jobs\GenerateSalesReport;
use App\Models\Booking;
use App\Models\Event;
use App\Models\SalesReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake(SalesReport::DISK);
});

function actingAsRole(UserRole $role): User
{
    $user = User::factory()->create(['role' => $role]);
    Sanctum::actingAs($user);

    return $user;
}

/**
 * Run the report job for the event and return the generated CSV as rows.
 *
 * @return array<int, array<int, string>>
 */
function generateReportRows(Event $event): array
{
    $report = SalesReport::factory()->for($event)->create();

    (new GenerateSalesReport($report))->handle();

    $report->refresh();
    expect($report->status)->toBe(ReportStatus::Completed);

    $lines = array_filter(explode("\n", Storage::disk(SalesReport::DISK)->get($report->path)));

    return array_map(fn (string $line) => str_getcsv($line, escape: ''), array_values($lines));
}

test('an admin queues a sales report for an event', function () {
    Queue::fake();
    $admin = actingAsRole(UserRole::Admin);
    $event = Event::factory()->published()->create();

    $this->postJson("/api/admin/events/{$event->id}/sales-reports")
        ->assertAccepted()
        ->assertJsonPath('data.status', ReportStatus::Pending->value)
        ->assertJsonPath('data.download_url', null)
        ->assertJsonPath('data.event.title', $event->title);

    $report = SalesReport::sole();
    expect($report->requested_by)->toBe($admin->id);
    Queue::assertPushed(GenerateSalesReport::class, fn (GenerateSalesReport $job) => $job->report->is($report));
});

test('only admins can request, see or download sales reports', function (UserRole $role) {
    Queue::fake();
    actingAsRole($role);
    $report = SalesReport::factory()->create();

    $this->postJson("/api/admin/events/{$report->event_id}/sales-reports")->assertForbidden();
    $this->getJson('/api/admin/sales-reports')->assertForbidden();
    $this->getJson("/api/admin/sales-reports/{$report->id}")->assertForbidden();
    $this->getJson("/api/admin/sales-reports/{$report->id}/download")->assertForbidden();

    Queue::assertNothingPushed();
})->with([UserRole::Organizer, UserRole::Attendee]);

test('the report lists every sold booking of the event, including later cancellations', function () {
    $event = Event::factory()->published()->create();
    $confirmed = Booking::factory()->confirmed()->for($event)->count(3)->create();
    $cancelled = Booking::factory()->confirmed()->for($event)->create(['status' => BookingStatus::Cancelled]);
    Booking::factory()->for($event)->create();
    Booking::factory()->expired()->for($event)->create();
    Booking::factory()->confirmed()->create();

    $rows = generateReportRows($event);

    expect($rows[0])->toBe(GenerateSalesReport::HEADER)
        ->and(array_column(array_slice($rows, 1), 0))->toBe(
            $confirmed->pluck('id')->push($cancelled->id)->map(fn (int $id) => (string) $id)->all(),
        );

    $first = $confirmed->first()->load('user');
    expect($rows[1])->toBe([
        (string) $first->id,
        $first->confirmed_at->toIso8601String(),
        $first->user->name,
        $first->user->email,
        (string) $first->quantity,
        $first->unit_price,
        $first->total_amount,
        'confirmed',
    ])->and(end($rows)[7])->toBe('cancelled');

    expect(SalesReport::sole()->row_count)->toBe(4);
});

test('customer names that look like spreadsheet formulas are written as text', function () {
    $event = Event::factory()->published()->create();
    $user = User::factory()->create(['name' => '=HYPERLINK("http://evil.test")']);
    Booking::factory()->confirmed()->for($event)->for($user)->create();

    $rows = generateReportRows($event);

    expect($rows[1][2])->toBe('\'=HYPERLINK("http://evil.test")');
});

test('a failed report is marked as failed', function () {
    $report = SalesReport::factory()->create();

    (new GenerateSalesReport($report))->failed(new RuntimeException('Disk full'));

    expect($report->refresh()->status)->toBe(ReportStatus::Failed);
});

test('an admin downloads a report once it is ready', function () {
    actingAsRole(UserRole::Admin);
    $event = Event::factory()->published()->create(['title' => 'Indie Rock Night']);
    Booking::factory()->confirmed()->for($event)->create();
    $report = SalesReport::factory()->for($event)->create();

    $this->getJson("/api/admin/sales-reports/{$report->id}/download")->assertConflict();

    (new GenerateSalesReport($report))->handle();

    $this->getJson("/api/admin/sales-reports/{$report->id}")
        ->assertOk()
        ->assertJsonPath('data.status', ReportStatus::Completed->value)
        ->assertJsonPath('data.row_count', 1)
        ->assertJsonPath('data.download_url', route('sales-reports.download', $report));

    $response = $this->get("/api/admin/sales-reports/{$report->id}/download");

    $response->assertOk()
        ->assertDownload()
        ->assertHeader('Content-Type', 'text/csv; charset=utf-8');
    expect($response->streamedContent())
        ->toBe(Storage::disk(SalesReport::DISK)->get($report->refresh()->path))
        ->and($response->headers->get('Content-Disposition'))->toContain('sales-indie-rock-night-');
});

test('admins list the latest reports first', function () {
    actingAsRole(UserRole::Admin);
    [$older, $newer] = SalesReport::factory()->count(2)->create();

    $this->getJson('/api/admin/sales-reports')
        ->assertOk()
        ->assertJsonPath('data.0.id', $newer->id)
        ->assertJsonPath('data.1.id', $older->id)
        ->assertJsonPath('data.0.event.title', $newer->event->title);
});
