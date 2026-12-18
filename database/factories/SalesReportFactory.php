<?php

namespace Database\Factories;

use App\Enums\ReportStatus;
use App\Models\Event;
use App\Models\SalesReport;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SalesReport>
 */
class SalesReportFactory extends Factory
{
    /**
     * Define the model's default state: a report waiting for the queue.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'event_id' => Event::factory()->published(),
            'requested_by' => User::factory(),
            'status' => ReportStatus::Pending,
            'path' => null,
            'row_count' => null,
            'completed_at' => null,
        ];
    }
}
