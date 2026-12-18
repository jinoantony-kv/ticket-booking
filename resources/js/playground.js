/**
 * Booking playground: a dependency-free page for exercising the booking API by hand.
 * The token lives in sessionStorage so each browser tab can be signed in as a different user.
 */

const POLL_MS = 2500;
const CANCELLATION_CUTOFF_HOURS = 24;
const MAX_LOG_ENTRIES = 50;
const DEMO_USERS = [
    { label: 'Admin', email: 'admin@example.com' },
    { label: 'Organizer', email: 'organizer@example.com' },
    { label: 'Alice (attendee)', email: 'alice@example.com' },
    { label: 'Bob (attendee)', email: 'bob@example.com' },
];
const DEMO_PASSWORD = 'password';

const state = {
    token: sessionStorage.getItem('playground.token'),
    user: null,
    events: [],
    bookings: [],
    waitlist: [],
    stats: null,
    reports: [],
    publicEvents: [],
    publicMeta: null,
    publicQuery: {},
    log: [],
    quantities: {},
    capacities: {},
    lastRendered: { events: '', bookings: '', admin: '', reportOptions: '' },
    pollTimer: null,
};

const $ = (selector) => document.querySelector(selector);

const escapeHtml = (value) =>
    String(value ?? '').replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[char]);

const money = (amount) => (Number(amount) === 0 ? 'Free' : Number(amount).toFixed(2));

const formatDate = (iso) =>
    new Date(iso).toLocaleString(undefined, { weekday: 'short', day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' });

/* ------------------------------------------------------------------ API */

async function api(method, path, body, { quiet = false, auth = true, headers: extraHeaders = {} } = {}) {
    const headers = { Accept: 'application/json', ...extraHeaders };

    if (body !== undefined) {
        headers['Content-Type'] = 'application/json';
    }

    if (auth && state.token) {
        headers.Authorization = `Bearer ${state.token}`;
    }

    const startedAt = performance.now();
    let response;

    try {
        response = await fetch(`/api${path}`, {
            method,
            headers,
            body: body === undefined ? undefined : JSON.stringify(body),
        });
    } catch (error) {
        addLog({ method, path, body, status: 'ERR', data: String(error), ms: 0 });
        toast('Network error — is the server running?', 'error');
        throw error;
    }

    const text = await response.text();
    let data = null;

    try {
        data = text ? JSON.parse(text) : null;
    } catch {
        data = text;
    }

    if (!quiet || !response.ok) {
        addLog({ method, path, body, headers: extraHeaders, status: response.status, data, ms: Math.round(performance.now() - startedAt) });
    }

    if (auth && response.status === 401 && path !== '/login') {
        signOut({ silent: true });
        toast('Session expired, sign in again.', 'error');
    }

    return { ok: response.ok, status: response.status, data, headers: response.headers };
}

/** Show the API's error message (and the first validation error, if any) as a toast. */
function toastError(result) {
    const firstFieldError = result.data?.errors ? Object.values(result.data.errors)[0]?.[0] : null;
    const message = firstFieldError ?? result.data?.message ?? `Request failed (${result.status})`;
    toast(`${result.status}: ${message}`, 'error');
}

/* ------------------------------------------------------------------ Session */

async function signIn(email, password) {
    const result = await api('POST', '/login', { email, password });

    if (!result.ok) {
        toastError(result);
        return;
    }

    state.token = result.data.token;
    sessionStorage.setItem('playground.token', state.token);
    await boot();
}

async function signOut({ silent = false } = {}) {
    if (!silent && state.token) {
        await api('POST', '/logout');
    }

    state.token = null;
    state.user = null;
    state.lastRendered = { events: '', bookings: '', admin: '', reportOptions: '' };
    sessionStorage.removeItem('playground.token');
    clearInterval(state.pollTimer);
    showView();
}

async function boot() {
    if (!state.token) {
        showView();
        return;
    }

    const result = await api('GET', '/user');

    if (!result.ok) {
        return;
    }

    state.user = result.data;
    showView();
    await refresh();

    clearInterval(state.pollTimer);
    state.pollTimer = setInterval(() => {
        if (document.visibilityState === 'visible') {
            refresh({ quiet: true });
        }
    }, POLL_MS);
}

async function refresh({ quiet = false } = {}) {
    const [events, bookings, waitlist] = await Promise.all([
        api('GET', '/events', undefined, { quiet }),
        api('GET', '/bookings', undefined, { quiet }),
        api('GET', '/waitlist', undefined, { quiet }),
    ]);

    if (waitlist.ok) {
        state.waitlist = waitlist.data.data;
    }

    if (events.ok) {
        state.events = events.data.data;
    }

    if (bookings.ok) {
        state.bookings = bookings.data.data;
    }

    if (isAdmin()) {
        await refreshAdmin({ quiet });
    }

    renderEvents();
    renderBookings();
}

async function refreshAdmin({ quiet = false } = {}) {
    const [stats, reports] = await Promise.all([
        api('GET', '/admin/stats', undefined, { quiet }),
        api('GET', '/admin/sales-reports', undefined, { quiet }),
    ]);

    if (stats.ok) {
        state.stats = stats.data.data;
    }

    if (reports.ok) {
        state.reports = reports.data.data;
    }

    renderAdmin();
}

async function loadPublicEvents(page = 1) {
    const query = new URLSearchParams({ ...state.publicQuery, page });
    const result = await api('GET', `/public/events?${query}`, undefined, { auth: false });

    if (result.headers?.get('X-RateLimit-Limit')) {
        $('#rate-limit').textContent = `Rate limit: ${result.headers.get('X-RateLimit-Remaining')} of ${result.headers.get('X-RateLimit-Limit')} left this minute`;
    }

    if (!result.ok) {
        toastError(result);
        return;
    }

    state.publicEvents = result.data.data;
    state.publicMeta = result.data.meta;
    renderPublicEvents();
}

/* ------------------------------------------------------------------ Permissions */

const isAdmin = () => state.user?.role === 'admin';
const isOrganizer = () => state.user?.role === 'organizer';
const canManage = (event) => isAdmin() || (isOrganizer() && event.created_by === state.user.id);
const activeHold = () => state.bookings.find((booking) => booking.status === 'pending');

/* ------------------------------------------------------------------ Rendering */

function showView() {
    const signedIn = Boolean(state.user);
    $('#login-view').classList.toggle('hidden', signedIn);
    $('#app-view').classList.toggle('hidden', !signedIn);
    $('#create-event').classList.toggle('hidden', !(isAdmin() || isOrganizer()));
    $('#admin-panel').classList.toggle('hidden', !isAdmin());

    $('#session').innerHTML = signedIn
        ? `<span class="text-stone-600">${escapeHtml(state.user.name)}</span>
           <span class="rounded-full bg-stone-900 px-2 py-0.5 text-xs font-medium text-white">${escapeHtml(state.user.role)}</span>
           <button data-action="sign-out" class="text-stone-500 hover:text-stone-900">Sign out</button>`
        : '';

    $('#quick-logins').innerHTML = DEMO_USERS.map(
        (user) =>
            `<button type="button" data-action="quick-login" data-email="${user.email}"
                class="rounded-md border border-stone-300 px-3 py-2 text-left text-sm hover:border-stone-500">
                <span class="block font-medium">${escapeHtml(user.label)}</span>
                <span class="block text-xs text-stone-500">${escapeHtml(user.email)}</span>
            </button>`,
    ).join('');
}

function badge(text, tone) {
    const tones = {
        green: 'bg-emerald-100 text-emerald-800',
        amber: 'bg-amber-100 text-amber-800',
        red: 'bg-rose-100 text-rose-800',
        stone: 'bg-stone-100 text-stone-700',
        blue: 'bg-sky-100 text-sky-800',
    };

    return `<span class="rounded-full px-2 py-0.5 text-xs font-medium ${tones[tone]}">${escapeHtml(text)}</span>`;
}

function renderEvents() {
    const html = state.events.length
        ? state.events.map(renderEvent).join('')
        : '<li class="px-5 py-8 text-center text-sm text-stone-500">No events yet.</li>';

    // Only touch the DOM when something changed, so polling does not steal focus from inputs.
    if (html === state.lastRendered.events) {
        return;
    }

    state.lastRendered.events = html;
    $('#events').innerHTML = html;
}

function renderEvent(event) {
    const soldOut = event.available_seats === 0;
    const bookable = event.is_published && new Date(event.date) > new Date();
    const held = activeHold();
    const quantity = state.quantities[event.id] ?? 1;
    const capacity = state.capacities[event.id] ?? event.capacity;
    const takenPercent = event.capacity ? ((event.capacity - event.available_seats) / event.capacity) * 100 : 0;

    const statusBadges = [
        event.is_published ? badge('published', 'green') : badge('draft', 'stone'),
        soldOut ? badge('sold out', 'red') : '',
    ].join(' ');

    const waitlistEntry = state.waitlist.find((entry) => entry.event_id === event.id);
    const waitlistControls = waitlistEntry
        ? `<div class="flex items-center gap-2 text-sm">
               ${badge(`waitlist #${waitlistEntry.position}`, 'blue')}
               <button data-action="leave-waitlist" data-entry="${waitlistEntry.id}" class="text-stone-500 hover:text-stone-900">Leave</button>
           </div>`
        : `<button data-action="join-waitlist" data-event="${event.id}"
               class="rounded-md bg-sky-700 px-3 py-1.5 text-sm font-medium text-white hover:bg-sky-600">Join waitlist</button>`;

    const bookingControls = bookable && soldOut
        ? waitlistControls
        : bookable
        ? `<div class="flex items-center gap-2">
               <input type="number" min="1" max="10" value="${quantity}" data-field="quantity" data-event="${event.id}"
                   class="w-16 rounded-md border border-stone-300 px-2 py-1 text-sm">
               <button data-action="hold" data-event="${event.id}" ${soldOut || held ? 'disabled' : ''}
                   title="${held ? 'You already have seats on hold' : ''}"
                   class="rounded-md bg-stone-900 px-3 py-1.5 text-sm font-medium text-white hover:bg-stone-700 disabled:cursor-not-allowed disabled:bg-stone-300">
                   Hold seats
               </button>
               <button data-action="hold-twice" data-event="${event.id}" ${held ? 'disabled' : ''}
                   title="Send the same request twice at once with one Idempotency-Key"
                   class="rounded-md border border-stone-300 px-2 py-1.5 text-xs text-stone-600 hover:border-stone-500 disabled:cursor-not-allowed disabled:opacity-40">
                   ×2
               </button>
           </div>`
        : `<span class="text-xs text-stone-500">${event.is_published ? 'Event has passed' : 'Not open for booking'}</span>`;

    const managementControls = canManage(event)
        ? `<div class="mt-3 flex flex-wrap items-center gap-2 border-t border-dashed border-stone-200 pt-3 text-sm">
               <span class="text-xs uppercase tracking-wide text-stone-400">Manage</span>
               ${event.is_published ? '' : `<button data-action="publish" data-event="${event.id}" class="rounded-md border border-stone-300 px-2 py-1 hover:border-stone-500">Publish</button>`}
               <label class="flex items-center gap-1">
                   <span class="text-stone-600">Capacity</span>
                   <input type="number" min="1" value="${capacity}" data-field="capacity" data-event="${event.id}"
                       class="w-20 rounded-md border border-stone-300 px-2 py-1">
               </label>
               <button data-action="save-capacity" data-event="${event.id}" class="rounded-md border border-stone-300 px-2 py-1 hover:border-stone-500">Save</button>
           </div>`
        : '';

    return `<li class="px-5 py-4">
        <div class="flex items-start justify-between gap-4">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <h3 class="font-medium">${escapeHtml(event.title)}</h3>
                    ${statusBadges}
                </div>
                <p class="mt-0.5 text-sm text-stone-500">${escapeHtml(event.venue)} · ${formatDate(event.date)} · ${money(event.price)}</p>
                <div class="mt-2 flex items-center gap-2 text-xs text-stone-500">
                    <div class="h-1.5 w-32 overflow-hidden rounded-full bg-stone-200">
                        <div class="h-full bg-stone-700" style="width: ${takenPercent}%"></div>
                    </div>
                    <span><strong class="text-stone-800">${event.available_seats}</strong> of ${event.capacity} seats left</span>
                </div>
            </div>
            ${bookingControls}
        </div>
        ${managementControls}
    </li>`;
}

function renderBookings() {
    const html = state.bookings.length
        ? state.bookings.map(renderBooking).join('')
        : '<li class="px-5 py-8 text-center text-sm text-stone-500">No bookings yet. Hold seats on an event to start.</li>';

    if (html === state.lastRendered.bookings) {
        return;
    }

    state.lastRendered.bookings = html;
    $('#bookings').innerHTML = html;
    tickCountdowns();
}

function renderBooking(booking) {
    const tones = { pending: 'amber', confirmed: 'green', expired: 'stone', cancelled: 'stone', failed: 'red' };
    const payment = booking.payments?.at(-1) ?? null;
    const pendingPayment = booking.payments?.find((candidate) => candidate.status === 'pending');
    const isPending = booking.status === 'pending';

    const paymentLine = payment
        ? `<p class="mt-1 text-xs text-stone-500">Payment <code>${escapeHtml(payment.reference)}</code> ${badge(payment.status, payment.status === 'succeeded' ? 'green' : payment.status === 'pending' ? 'blue' : 'red')}</p>`
        : '';

    let actions = '';

    if (isPending) {
        const payButtons = pendingPayment
            ? `<button data-action="simulate" data-outcome="succeeded" data-reference="${escapeHtml(pendingPayment.reference)}"
                   class="rounded-md bg-emerald-600 px-3 py-1.5 font-medium text-white hover:bg-emerald-500">Simulate success</button>
               <button data-action="simulate" data-outcome="failed" data-reference="${escapeHtml(pendingPayment.reference)}"
                   class="rounded-md bg-rose-600 px-3 py-1.5 font-medium text-white hover:bg-rose-500">Simulate failure</button>`
            : `<button data-action="pay" data-booking="${booking.id}"
                   class="rounded-md bg-stone-900 px-3 py-1.5 font-medium text-white hover:bg-stone-700">Pay ${money(booking.total_amount)}</button>`;

        actions = `<div class="mt-3 flex flex-wrap gap-2 text-sm">
            ${payButtons}
            <button data-action="cancel" data-booking="${booking.id}"
                class="rounded-md border border-stone-300 px-3 py-1.5 hover:border-stone-500">Cancel hold</button>
        </div>`;
    }

    if (booking.status === 'confirmed' && booking.event) {
        const cancellable = new Date(booking.event.date) - Date.now() > CANCELLATION_CUTOFF_HOURS * 3600 * 1000;

        actions = cancellable
            ? `<div class="mt-3 text-sm">
                   <button data-action="cancel" data-booking="${booking.id}"
                       class="rounded-md border border-stone-300 px-3 py-1.5 hover:border-stone-500">Cancel booking &amp; refund</button>
               </div>`
            : `<p class="mt-2 text-xs text-stone-500">Cancellation closed (less than ${CANCELLATION_CUTOFF_HOURS}h to the event)</p>`;
    }

    return `<li class="px-5 py-4 ${isPending ? 'bg-amber-50/50' : ''}">
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
                <p class="font-medium">${escapeHtml(booking.event?.title ?? `Event #${booking.event_id}`)}</p>
                <p class="text-sm text-stone-500">#${booking.id} · ${booking.quantity} seat${booking.quantity === 1 ? '' : 's'} · ${money(booking.total_amount)}</p>
                ${paymentLine}
            </div>
            <div class="text-right">
                ${badge(booking.status, tones[booking.status] ?? 'stone')}
                ${isPending ? `<p class="mt-1 font-mono text-sm" data-countdown="${escapeHtml(booking.expires_at)}"></p>` : ''}
            </div>
        </div>
        ${actions}
    </li>`;
}

function renderAdmin() {
    const reportOptions = state.events.map((event) => `<option value="${event.id}">${escapeHtml(event.title)}</option>`).join('');

    // Rebuild the event picker only when the events change, so polling keeps the selection.
    if (reportOptions !== state.lastRendered.reportOptions) {
        const select = $('#report-event');
        const selected = select.value;
        select.innerHTML = reportOptions;
        select.value = selected || select.value;
        state.lastRendered.reportOptions = reportOptions;
    }

    const stats = state.stats;
    const statTile = (label, value) =>
        `<div class="rounded-lg bg-stone-50 px-3 py-2">
            <p class="text-xs text-stone-500">${escapeHtml(label)}</p>
            <p class="text-lg font-semibold tabular-nums">${escapeHtml(value)}</p>
        </div>`;
    const statsHtml = stats
        ? `${statTile('Tickets sold', stats.tickets_sold)}
           ${statTile('Revenue', Number(stats.revenue).toFixed(2))}
           ${statTile('Confirmed bookings', stats.confirmed_bookings)}
           ${statTile('Computed at (cache)', new Date(stats.generated_at).toLocaleTimeString())}`
        : '';

    const tones = { pending: 'stone', processing: 'blue', completed: 'green', failed: 'red' };
    const reportsHtml = state.reports.length
        ? state.reports
              .map(
                  (report) => `<li class="flex items-center justify-between gap-3 px-5 py-3 text-sm">
                      <div class="min-w-0">
                          <p class="truncate font-medium">${escapeHtml(report.event?.title ?? `Event #${report.event_id}`)}</p>
                          <p class="text-xs text-stone-500">#${report.id} · ${new Date(report.created_at).toLocaleTimeString()}${report.row_count === null ? '' : ` · ${report.row_count} row${report.row_count === 1 ? '' : 's'}`}</p>
                      </div>
                      <div class="flex shrink-0 items-center gap-2">
                          ${badge(report.status, tones[report.status] ?? 'stone')}
                          ${report.download_url ? `<button data-action="download-report" data-report="${report.id}" class="rounded-md border border-stone-300 px-2 py-1 hover:border-stone-500">Download</button>` : ''}
                      </div>
                  </li>`,
              )
              .join('')
        : '<li class="px-5 py-4 text-center text-sm text-stone-500">No reports yet. Reports are built by the queue worker.</li>';

    const html = statsHtml + reportsHtml;

    if (html === state.lastRendered.admin) {
        return;
    }

    state.lastRendered.admin = html;
    $('#stats').innerHTML = statsHtml;
    $('#reports').innerHTML = reportsHtml;
}

function renderPublicEvents() {
    $('#public-events').innerHTML = state.publicEvents.length
        ? state.publicEvents
              .map(
                  (event) => `<li class="flex items-center justify-between gap-4 px-5 py-3 text-sm">
                      <div class="min-w-0">
                          <p class="font-medium">${escapeHtml(event.title)}</p>
                          <p class="text-stone-500">${escapeHtml(event.venue)} · ${formatDate(event.date)} · by ${escapeHtml(event.organizer?.name ?? 'unknown')}</p>
                      </div>
                      <div class="shrink-0 text-right">
                          <p class="font-medium">${money(event.price)}</p>
                          <p class="text-xs ${event.available_seats === 0 ? 'text-rose-600' : 'text-stone-500'}">
                              ${event.available_seats === 0 ? 'sold out' : `${event.available_seats} seats left`}
                          </p>
                      </div>
                  </li>`,
              )
              .join('')
        : '<li class="px-5 py-8 text-center text-sm text-stone-500">No upcoming events match these filters.</li>';

    const meta = state.publicMeta;
    $('#public-pagination').innerHTML = meta
        ? `<span class="text-stone-500">${meta.total ? `${meta.from}–${meta.to} of ${meta.total}` : 'No results'}</span>
           <div class="flex items-center gap-2">
               <button data-action="public-page" data-page="${meta.current_page - 1}" ${meta.current_page <= 1 ? 'disabled' : ''}
                   class="rounded-md border border-stone-300 px-3 py-1 hover:border-stone-500 disabled:cursor-not-allowed disabled:opacity-40">Previous</button>
               <span class="text-stone-500">Page ${meta.current_page} of ${meta.last_page}</span>
               <button data-action="public-page" data-page="${meta.current_page + 1}" ${meta.current_page >= meta.last_page ? 'disabled' : ''}
                   class="rounded-md border border-stone-300 px-3 py-1 hover:border-stone-500 disabled:cursor-not-allowed disabled:opacity-40">Next</button>
           </div>`
        : '';
}

/** Downloads need the bearer token, so fetch the CSV as a blob instead of following a plain link. */
async function downloadReport(reportId) {
    const response = await fetch(`/api/admin/sales-reports/${reportId}/download`, {
        headers: { Authorization: `Bearer ${state.token}` },
    });

    addLog({ method: 'GET', path: `/admin/sales-reports/${reportId}/download`, status: response.status, data: response.ok ? '(CSV file)' : await response.clone().text(), ms: 0 });

    if (!response.ok) {
        toast(`${response.status}: download failed`, 'error');
        return;
    }

    const filename = response.headers.get('Content-Disposition')?.match(/filename="?([^";]+)"?/)?.[1] ?? `report-${reportId}.csv`;
    const link = Object.assign(document.createElement('a'), {
        href: URL.createObjectURL(await response.blob()),
        download: filename,
    });
    link.click();
    URL.revokeObjectURL(link.href);
}

function tickCountdowns() {
    document.querySelectorAll('[data-countdown]').forEach((element) => {
        const remaining = Math.floor((new Date(element.dataset.countdown) - Date.now()) / 1000);

        if (remaining <= 0) {
            element.textContent = 'hold ran out';
            element.className = 'mt-1 text-xs text-rose-600';
            return;
        }

        const minutes = String(Math.floor(remaining / 60)).padStart(2, '0');
        const seconds = String(remaining % 60).padStart(2, '0');
        element.textContent = `${minutes}:${seconds}`;
        element.classList.toggle('text-rose-600', remaining < 60);
    });
}

function addLog(entry) {
    state.log.unshift({ ...entry, at: new Date() });
    state.log.length = Math.min(state.log.length, MAX_LOG_ENTRIES);
    renderLog();
}

function renderLog() {
    $('#log').innerHTML = state.log.length
        ? state.log
              .map((entry) => {
                  const tone = entry.status === 'ERR' || entry.status >= 400 ? 'text-rose-600' : 'text-emerald-700';
                  const requestHeaders = entry.headers && Object.keys(entry.headers).length
                      ? `<pre class="mt-1 whitespace-pre-wrap text-sky-700">${escapeHtml(Object.entries(entry.headers).map(([name, value]) => `${name}: ${value}`).join('\n'))}</pre>`
                      : '';
                  const requestBody = `${requestHeaders}${entry.body ? `<pre class="mt-1 whitespace-pre-wrap text-stone-500">→ ${escapeHtml(JSON.stringify(entry.body))}</pre>` : ''}`;

                  return `<li class="px-5 py-2">
                      <details>
                          <summary class="cursor-pointer">
                              <span class="text-stone-400">${entry.at.toLocaleTimeString()}</span>
                              <span class="font-semibold">${escapeHtml(entry.method)}</span>
                              <span>${escapeHtml(entry.path)}</span>
                              <span class="${tone} font-semibold">${escapeHtml(entry.status)}</span>
                              <span class="text-stone-400">${entry.ms}ms</span>
                          </summary>
                          ${requestBody}
                          <pre class="mt-1 whitespace-pre-wrap text-stone-700">${escapeHtml(JSON.stringify(entry.data, null, 2))}</pre>
                      </details>
                  </li>`;
              })
              .join('')
        : '<li class="px-5 py-4 text-stone-400">Requests appear here. Background polling is only logged when it fails.</li>';
}

function toast(message, tone = 'info') {
    const element = document.createElement('div');
    element.className = `pointer-events-auto rounded-lg px-4 py-3 text-sm shadow-lg ${
        tone === 'error' ? 'bg-rose-600 text-white' : tone === 'success' ? 'bg-emerald-600 text-white' : 'bg-stone-900 text-white'
    }`;
    element.textContent = message;
    $('#toasts').append(element);
    setTimeout(() => element.remove(), 4500);
}

/* ------------------------------------------------------------------ Actions */

function holdSeats(eventId, idempotencyKey) {
    return api('POST', `/events/${eventId}/bookings`, { quantity: Number(state.quantities[eventId] ?? 1) }, {
        headers: { 'Idempotency-Key': idempotencyKey },
    });
}

const actions = {
    'quick-login': (button) => signIn(button.dataset.email, DEMO_PASSWORD),

    'sign-out': () => signOut(),

    refresh: () => refresh(),

    'refresh-stats': () => refreshAdmin(),

    'download-report': (button) => downloadReport(button.dataset.report),

    'public-page': (button) => loadPublicEvents(Number(button.dataset.page)),

    'clear-log': () => {
        state.log = [];
        renderLog();
    },

    async hold(button) {
        const eventId = button.dataset.event;
        const result = await holdSeats(eventId, crypto.randomUUID());
        result.ok ? toast('Seats held for 10 minutes.', 'success') : toastError(result);
        await refresh();
    },

    /** Fire the same booking request twice at once with one key: only one booking should exist. */
    async 'hold-twice'(button) {
        const eventId = button.dataset.event;
        const key = crypto.randomUUID();
        const [first, second] = await Promise.all([holdSeats(eventId, key), holdSeats(eventId, key)]);
        const sameBooking = first.ok && second.ok && first.data.data.id === second.data.data.id;

        sameBooking
            ? toast(`Sent twice (${first.status} + ${second.status}): one booking, #${first.data.data.id}.`, 'success')
            : toastError(first.ok ? second : first);
        await refresh();
    },

    async 'join-waitlist'(button) {
        const result = await api('POST', `/events/${button.dataset.event}/waitlist`);
        result.ok ? toast(`Joined the waitlist at position ${result.data.data.position}.`, 'success') : toastError(result);
        await refresh();
    },

    async 'leave-waitlist'(button) {
        const result = await api('DELETE', `/waitlist/${button.dataset.entry}`);
        result.ok ? toast('Left the waitlist.') : toastError(result);
        await refresh();
    },

    async pay(button) {
        const result = await api('POST', `/bookings/${button.dataset.booking}/pay`);
        result.ok ? toast('Payment started. Now simulate the provider.', 'success') : toastError(result);
        await refresh();
    },

    async simulate(button) {
        const result = await api('POST', `/dev/payments/${button.dataset.reference}/simulate`, { outcome: button.dataset.outcome });
        result.ok ? toast('Webhook queued; it arrives once the queue worker picks it up.') : toastError(result);
        await refresh();
    },

    async cancel(button) {
        const result = await api('DELETE', `/bookings/${button.dataset.booking}`);
        result.ok ? toast('Cancelled, seats released.', 'success') : toastError(result);
        await refresh();
    },

    async publish(button) {
        const result = await api('PATCH', `/events/${button.dataset.event}/publish`);
        result.ok ? toast('Event published.', 'success') : toastError(result);
        await refresh();
    },

    async 'save-capacity'(button) {
        const eventId = button.dataset.event;
        const result = await api('PUT', `/events/${eventId}`, { capacity: Number(state.capacities[eventId]) });

        if (result.ok) {
            delete state.capacities[eventId];
            toast('Capacity updated.', 'success');
        } else {
            toastError(result);
        }

        await refresh();
    },
};

document.addEventListener('click', async (clickEvent) => {
    const button = clickEvent.target.closest('[data-action]');

    if (!button || button.disabled) {
        return;
    }

    clickEvent.preventDefault();
    button.disabled = true;

    try {
        await actions[button.dataset.action]?.(button);
    } finally {
        button.disabled = false;
    }
});

document.addEventListener('input', (inputEvent) => {
    const { field, event } = inputEvent.target.dataset;

    if (field === 'quantity') {
        state.quantities[event] = inputEvent.target.value;
    }

    if (field === 'capacity') {
        state.capacities[event] = inputEvent.target.value;
    }
});

$('#login-form').addEventListener('submit', (submitEvent) => {
    submitEvent.preventDefault();
    const form = new FormData(submitEvent.target);
    signIn(form.get('email'), form.get('password'));
});

$('#create-event-form').addEventListener('submit', async (submitEvent) => {
    submitEvent.preventDefault();
    const form = new FormData(submitEvent.target);
    const result = await api('POST', '/events', {
        title: form.get('title'),
        venue: form.get('venue'),
        date: form.get('date'),
        capacity: Number(form.get('capacity')),
        price: Number(form.get('price')),
        is_published: form.get('is_published') === 'on',
    });

    if (result.ok) {
        toast('Event created.', 'success');
        submitEvent.target.reset();
    } else {
        toastError(result);
    }

    await refresh();
});

$('#report-form').addEventListener('submit', async (submitEvent) => {
    submitEvent.preventDefault();
    const eventId = $('#report-event').value;
    const result = await api('POST', `/admin/events/${eventId}/sales-reports`);
    result.ok ? toast('Report queued; the queue worker builds it.', 'success') : toastError(result);
    await refreshAdmin();
});

$('#public-filters').addEventListener('submit', (submitEvent) => {
    submitEvent.preventDefault();
    const form = new FormData(submitEvent.target);
    state.publicQuery = Object.fromEntries(
        [...form.entries()]
            .map(([name, value]) => (name === 'has_seats' ? [name, '1'] : [name, value.trim()]))
            .filter(([, value]) => value !== ''),
    );
    loadPublicEvents();
});

$('#public-filters').addEventListener('reset', () => {
    state.publicQuery = {};
    setTimeout(() => loadPublicEvents());
});

setInterval(tickCountdowns, 1000);
renderLog();
boot();
loadPublicEvents();
