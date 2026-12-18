<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>Booking playground · {{ config('app.name', 'Laravel') }}</title>

        @fonts

        @vite(['resources/css/app.css', 'resources/js/playground.js'])
    </head>
    <body class="min-h-screen bg-stone-100 font-sans text-stone-900 antialiased">
        <header class="border-b border-stone-200 bg-white">
            <div class="mx-auto flex max-w-7xl items-center justify-between gap-4 px-6 py-4">
                <div>
                    <h1 class="text-lg font-semibold">Booking playground</h1>
                    <p class="text-xs text-stone-500">Local-only test page for the ticket booking API</p>
                </div>
                <div id="session" class="flex items-center gap-3 text-sm"></div>
            </div>
        </header>

        <div id="toasts" class="pointer-events-none fixed right-4 top-4 z-50 flex w-80 flex-col gap-2"></div>

        <main class="mx-auto max-w-7xl px-6 py-6">
            <section id="login-view" class="mx-auto hidden max-w-md">
                <div class="rounded-xl border border-stone-200 bg-white p-6 shadow-sm">
                    <h2 class="text-base font-semibold">Sign in</h2>
                    <p class="mt-1 text-sm text-stone-500">
                        Seed demo users with <code class="rounded bg-stone-100 px-1">php artisan db:seed --class=DemoSeeder</code>.
                        Each browser tab keeps its own session, so you can be two users side by side.
                    </p>

                    <div class="mt-4 grid grid-cols-2 gap-2" id="quick-logins"></div>

                    <form id="login-form" class="mt-4 space-y-3">
                        <label class="block text-sm">
                            <span class="text-stone-600">Email</span>
                            <input name="email" type="email" required class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2 text-sm focus:border-stone-500 focus:outline-none">
                        </label>
                        <label class="block text-sm">
                            <span class="text-stone-600">Password</span>
                            <input name="password" type="password" required class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2 text-sm focus:border-stone-500 focus:outline-none">
                        </label>
                        <button class="w-full rounded-md bg-stone-900 px-3 py-2 text-sm font-medium text-white hover:bg-stone-700">Sign in</button>
                    </form>
                </div>
            </section>

            <section id="app-view" class="hidden">
                <div class="mb-6 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                    Payment webhooks and confirmation emails need a queue worker, and expired holds need the scheduler.
                    <code class="rounded bg-amber-100 px-1">composer run dev</code> starts both. Emails go to
                    <code class="rounded bg-amber-100 px-1">storage/logs</code> with the log mailer.
                </div>

                <div class="grid gap-6 lg:grid-cols-5">
                    <div class="space-y-6 lg:col-span-3">
                        <div class="rounded-xl border border-stone-200 bg-white shadow-sm">
                            <div class="flex items-center justify-between border-b border-stone-200 px-5 py-3">
                                <h2 class="font-semibold">Events</h2>
                                <button data-action="refresh" class="text-sm text-stone-500 hover:text-stone-900">Refresh</button>
                            </div>
                            <ul id="events" class="divide-y divide-stone-100"></ul>
                        </div>

                        <details id="create-event" class="hidden rounded-xl border border-stone-200 bg-white shadow-sm">
                            <summary class="cursor-pointer px-5 py-3 font-semibold">Create event</summary>
                            <form id="create-event-form" class="grid grid-cols-2 gap-3 border-t border-stone-200 px-5 py-4 text-sm">
                                <label class="col-span-2">
                                    <span class="text-stone-600">Title</span>
                                    <input name="title" required class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2">
                                </label>
                                <label class="col-span-2">
                                    <span class="text-stone-600">Venue</span>
                                    <input name="venue" required class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2">
                                </label>
                                <label>
                                    <span class="text-stone-600">Date</span>
                                    <input name="date" type="datetime-local" required class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2">
                                </label>
                                <label>
                                    <span class="text-stone-600">Capacity</span>
                                    <input name="capacity" type="number" min="1" value="10" required class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2">
                                </label>
                                <label>
                                    <span class="text-stone-600">Price</span>
                                    <input name="price" type="number" min="0" step="0.01" value="10" required class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2">
                                </label>
                                <label class="flex items-end gap-2 pb-2">
                                    <input name="is_published" type="checkbox" class="rounded border-stone-300">
                                    <span class="text-stone-600">Publish now</span>
                                </label>
                                <button class="col-span-2 rounded-md bg-stone-900 px-3 py-2 font-medium text-white hover:bg-stone-700">Create</button>
                            </form>
                        </details>
                    </div>

                    <div class="space-y-6 lg:col-span-2">
                        <div id="admin-panel" class="hidden rounded-xl border border-stone-200 bg-white shadow-sm">
                            <div class="flex items-center justify-between border-b border-stone-200 px-5 py-3">
                                <h2 class="font-semibold">Admin</h2>
                                <button data-action="refresh-stats" class="text-sm text-stone-500 hover:text-stone-900">Refresh stats</button>
                            </div>
                            <div id="stats" class="grid grid-cols-2 gap-3 px-5 py-4"></div>
                            <form id="report-form" class="flex items-center gap-2 border-t border-stone-200 px-5 py-3 text-sm">
                                <select name="event" id="report-event" class="min-w-0 flex-1 rounded-md border border-stone-300 px-2 py-1.5"></select>
                                <button class="rounded-md bg-stone-900 px-3 py-1.5 font-medium text-white hover:bg-stone-700">Generate CSV</button>
                            </form>
                            <ul id="reports" class="divide-y divide-stone-100 border-t border-stone-200"></ul>
                        </div>

                        <div class="rounded-xl border border-stone-200 bg-white shadow-sm">
                            <div class="border-b border-stone-200 px-5 py-3">
                                <h2 class="font-semibold">My bookings</h2>
                            </div>
                            <ul id="bookings" class="divide-y divide-stone-100"></ul>
                        </div>
                    </div>
                </div>

                <div class="mt-6 rounded-xl border border-stone-200 bg-white shadow-sm">
                    <div class="flex items-center justify-between border-b border-stone-200 px-5 py-3">
                        <h2 class="font-semibold">Request log</h2>
                        <button data-action="clear-log" class="text-sm text-stone-500 hover:text-stone-900">Clear</button>
                    </div>
                    <ol id="log" class="max-h-96 divide-y divide-stone-100 overflow-y-auto font-mono text-xs"></ol>
                </div>
            </section>

            <section class="mt-6 rounded-xl border border-stone-200 bg-white shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-stone-200 px-5 py-3">
                    <div>
                        <h2 class="font-semibold">Public listing</h2>
                        <p class="text-xs text-stone-500">
                            <code class="rounded bg-stone-100 px-1">GET /api/public/events</code> without a token: cached, rate limited per IP
                        </p>
                    </div>
                    <span id="rate-limit" class="text-xs text-stone-500"></span>
                </div>
                <form id="public-filters" class="grid grid-cols-2 gap-3 border-b border-stone-200 px-5 py-4 text-sm md:grid-cols-4 lg:grid-cols-8">
                    <input name="search" placeholder="Title" class="col-span-2 rounded-md border border-stone-300 px-2 py-1.5">
                    <input name="venue" placeholder="Venue / city" class="col-span-2 rounded-md border border-stone-300 px-2 py-1.5">
                    <input name="from" type="date" title="From" class="rounded-md border border-stone-300 px-2 py-1.5">
                    <input name="to" type="date" title="To" class="rounded-md border border-stone-300 px-2 py-1.5">
                    <input name="min_price" type="number" min="0" placeholder="Min price" class="rounded-md border border-stone-300 px-2 py-1.5">
                    <input name="max_price" type="number" min="0" placeholder="Max price" class="rounded-md border border-stone-300 px-2 py-1.5">
                    <label class="flex items-center gap-2">
                        <input name="has_seats" type="checkbox" class="rounded border-stone-300">
                        <span class="text-stone-600">Has seats</span>
                    </label>
                    <select name="per_page" class="rounded-md border border-stone-300 px-2 py-1.5">
                        <option value="5">5 / page</option>
                        <option value="10" selected>10 / page</option>
                        <option value="20">20 / page</option>
                    </select>
                    <button class="rounded-md bg-stone-900 px-3 py-1.5 font-medium text-white hover:bg-stone-700">Search</button>
                    <button type="reset" class="rounded-md border border-stone-300 px-3 py-1.5 hover:border-stone-500">Reset</button>
                </form>
                <ul id="public-events" class="divide-y divide-stone-100"></ul>
                <div id="public-pagination" class="flex items-center justify-between border-t border-stone-200 px-5 py-3 text-sm"></div>
            </section>
        </main>
    </body>
</html>
