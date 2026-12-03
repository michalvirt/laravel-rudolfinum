#!/usr/bin/env node
/**
 * Load and security test: 100 virtual users sign in at the same time and use the whole application the way the
 * Inertia client does (session and XSRF cookies, `X-Inertia` requests, redirects after mutations).
 *
 * Run it against a disposable database seeded with `Database\Seeders\LoadTestSeeder`, never against real data:
 * administrators, planners and viewers create and delete events, objects, categories, accounts and reports.
 *
 *   node tests/Performance/load-test.mjs --base=http://127.0.0.1:8123 --users=100 --iterations=2 --ramp=20
 *
 * Options: --base, --users, --iterations, --ramp (seconds to start every user), --think (max pause in ms between
 * steps), --skip-security, --out (JSON result file, default storage/app/load-test/result-<timestamp>.json).
 */
import { mkdir, writeFile } from 'node:fs/promises';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const args = Object.fromEntries(
    process.argv.slice(2).map((argument) => {
        const [key, value] = argument.replace(/^--/, '').split('=');

        return [key, value ?? 'true'];
    }),
);

const BASE = args.base ?? 'http://127.0.0.1:8123';
const USERS = Number(args.users ?? 100);
const ITERATIONS = Number(args.iterations ?? 2);
const RAMP_SECONDS = Number(args.ramp ?? 20);
const MAX_THINK_MS = Number(args.think ?? 800);
const PASSWORD = 'password';
const ADMINISTRATORS = 5;
const PLANNERS = 15;
const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
const OUT =
    args.out ??
    resolve(
        ROOT,
        `storage/app/load-test/result-${new Date().toISOString().replace(/[:.]/g, '-')}.json`,
    );

const email = (number) =>
    `loadtest-${String(number).padStart(3, '0')}@example.test`;
const roleOf = (number) =>
    number <= ADMINISTRATORS
        ? 'administrator'
        : number <= ADMINISTRATORS + PLANNERS
          ? 'planner'
          : 'viewer';
const sleep = (ms) => new Promise((done) => setTimeout(done, ms));
const think = () => sleep(Math.round(Math.random() * MAX_THINK_MS));
const pick = (list) => list[Math.floor(Math.random() * list.length)];

/* ------------------------------------------------------------------------------------------------------------------ */
/* Metrics                                                                                                            */
/* ------------------------------------------------------------------------------------------------------------------ */

const metrics = new Map();
const problems = [];
const securityChecks = [];
let requestCount = 0;
let transferredBytes = 0;

function record(label, durationMs, status, bytes) {
    const metric = metrics.get(label) ?? {
        durations: [],
        statuses: {},
        bytes: 0,
    };
    metric.durations.push(durationMs);
    metric.statuses[status] = (metric.statuses[status] ?? 0) + 1;
    metric.bytes += bytes;
    metrics.set(label, metric);
}

function problem(kind, label, detail) {
    problems.push({ kind, label, detail: String(detail).slice(0, 500) });
}

function check(name, passed, detail = '', severity = 'high') {
    securityChecks.push({
        name,
        passed: Boolean(passed),
        severity,
        detail: String(detail).slice(0, 500),
    });
}

function percentile(sorted, p) {
    if (sorted.length === 0) {
        return 0;
    }

    return sorted[
        Math.min(sorted.length - 1, Math.ceil((p / 100) * sorted.length) - 1)
    ];
}

/* ------------------------------------------------------------------------------------------------------------------ */
/* HTTP client with a cookie jar that speaks the Inertia protocol                                                     */
/* ------------------------------------------------------------------------------------------------------------------ */

class Client {
    constructor(name) {
        this.name = name;
        this.cookies = new Map();
        this.version = null;
        this.currentUrl = `${BASE}/`;
        this.page = null;
        this.lastSetCookies = [];
    }

    cookieHeader() {
        return [...this.cookies]
            .map(([key, value]) => `${key}=${value}`)
            .join('; ');
    }

    storeCookies(response) {
        this.lastSetCookies = response.headers.getSetCookie?.() ?? [];

        for (const cookie of this.lastSetCookies) {
            const [pair] = cookie.split(';');
            const index = pair.indexOf('=');
            const key = pair.slice(0, index).trim();
            const value = pair.slice(index + 1).trim();

            if (
                /max-age=0|expires=thu, 01 jan 1970/i.test(cookie) ||
                value === '' ||
                value === 'deleted'
            ) {
                this.cookies.delete(key);
            } else {
                this.cookies.set(key, value);
            }
        }
    }

    xsrfToken() {
        const token = this.cookies.get('XSRF-TOKEN');

        return token === undefined ? undefined : decodeURIComponent(token);
    }

    static parsePage(text, contentType) {
        if (contentType.includes('application/json')) {
            try {
                return JSON.parse(text);
            } catch {
                return null;
            }
        }

        const match = text.match(
            /<script data-page="app" type="application\/json">([\s\S]*?)<\/script>/,
        );

        if (match === null) {
            return null;
        }

        try {
            return JSON.parse(match[1]);
        } catch {
            return null;
        }
    }

    /**
     * One HTTP request. Inertia requests follow redirects with an Inertia GET, like the browser client.
     *
     * @returns {Promise<{status: number, firstStatus: number, page: any, text: string, headers: Headers, durationMs: number}>}
     */
    async request(method, path, options = {}) {
        const {
            body,
            inertia = true,
            label = `${method} ${path.split('?')[0]}`,
            follow = true,
            hops = 0,
            csrf = true,
            headers: extraHeaders = {},
        } = options;
        const url = path.startsWith('http') ? path : `${BASE}${path}`;
        const headers = {
            Accept: inertia ? 'text/html, application/xhtml+xml' : '*/*',
            Referer: this.currentUrl,
            ...extraHeaders,
        };

        if (inertia) {
            headers['X-Inertia'] = 'true';
            headers['X-Requested-With'] = 'XMLHttpRequest';

            if (this.version !== null) {
                headers['X-Inertia-Version'] = this.version;
            }
        }

        if (method !== 'GET' && csrf && this.xsrfToken() !== undefined) {
            headers['X-XSRF-TOKEN'] = this.xsrfToken();
        }

        if (body !== undefined) {
            headers['Content-Type'] = 'application/json';
        }

        if (this.cookies.size > 0) {
            headers.Cookie = this.cookieHeader();
        }

        const started = performance.now();
        let response;
        let text = '';
        const init = {
            method,
            headers,
            redirect: 'manual',
        };

        // GET and HEAD cannot have a body; Node's fetch rejects that combination.
        if (body !== undefined && method !== 'GET' && method !== 'HEAD') {
            init.body = JSON.stringify(body);
        }

        try {
            response = await fetch(url, init);
            text =
                inertia ||
                response.headers.get('content-type')?.includes('text')
                    ? await response.text()
                    : '';

            if (text === '') {
                const buffer = await response.arrayBuffer();
                transferredBytes += buffer.byteLength;
                text = `[binary ${buffer.byteLength} bytes]`;
            } else {
                transferredBytes += Buffer.byteLength(text);
            }
        } catch (error) {
            const durationMs = performance.now() - started;
            requestCount++;
            record(label, durationMs, 'network-error', 0);
            problem(
                'network-error',
                label,
                `${this.name}: ${error.cause?.code ?? error.message}`,
            );

            return {
                status: 0,
                firstStatus: 0,
                page: null,
                text: '',
                headers: new Headers(),
                durationMs,
            };
        }

        requestCount++;
        this.storeCookies(response);
        const firstStatus = response.status;
        let status = firstStatus;
        let page = null;
        let finalHeaders = response.headers;

        if (status === 409 && response.headers.get('x-inertia-location')) {
            this.version = null;
        }

        if (
            follow &&
            [301, 302, 303].includes(status) &&
            response.headers.get('location')
        ) {
            const location = new URL(
                response.headers.get('location'),
                url,
            ).toString();
            const followed = await this.request('GET', location, {
                inertia,
                label: `__redirect`,
                follow: hops < 3,
                hops: hops + 1,
            });
            status = followed.status;
            page = followed.page;
            text = followed.text;
            finalHeaders = followed.headers;
            this.currentUrl = location;
        } else {
            page = Client.parsePage(
                text,
                response.headers.get('content-type') ?? '',
            );

            if (
                method === 'GET' &&
                status === 200 &&
                (inertia ||
                    response.headers.get('content-type')?.includes('text/html'))
            ) {
                this.currentUrl = url;
            }
        }

        if (page?.version !== undefined && page?.version !== null) {
            this.version = page.version;
        }

        if (page !== null) {
            this.page = page;
        }

        const durationMs = performance.now() - started;

        if (label !== '__redirect') {
            record(label, durationMs, status, Buffer.byteLength(text));
        }

        if (status >= 500) {
            problem(
                'server-error',
                label,
                `${this.name}: HTTP ${status} ${text.slice(0, 200)}`,
            );
        }

        return {
            status,
            firstStatus,
            page,
            text,
            headers: finalHeaders,
            durationMs,
        };
    }

    get(path, options = {}) {
        return this.request('GET', path, options);
    }

    async mutate(method, path, body, options = {}) {
        const result = await this.request(method, path, { body, ...options });
        const errors = result.page?.props?.errors ?? {};

        if (options.expectErrors !== true && Object.keys(errors).length > 0) {
            problem(
                'validation-error',
                options.label ?? `${method} ${path}`,
                `${this.name}: ${JSON.stringify(errors)}`,
            );
        }

        if (result.status === 0 || result.status >= 400) {
            if (!(options.allowStatus ?? []).includes(result.status)) {
                problem(
                    'unexpected-status',
                    options.label ?? `${method} ${path}`,
                    `${this.name}: HTTP ${result.status}`,
                );
            }
        }

        return result;
    }

    async login(userEmail, password = PASSWORD, label = 'POST /login') {
        await this.get('/login', {
            inertia: false,
            label: 'GET /login (HTML)',
        });
        const result = await this.request('POST', '/login', {
            body: { email: userEmail, password, remember: false },
            label,
        });

        return result;
    }
}

/* ------------------------------------------------------------------------------------------------------------------ */
/* Helpers that read the Inertia page props                                                                           */
/* ------------------------------------------------------------------------------------------------------------------ */

const allEvents = (page) =>
    (page?.props?.days ?? []).flatMap((day) =>
        day.events.map((event) => ({ ...event, date: day.date })),
    );

function nextMonthOf(month) {
    const [year, number] = month.split('-').map(Number);
    const date = new Date(Date.UTC(year, number, 1));

    return `${date.getUTCFullYear()}-${String(date.getUTCMonth() + 1).padStart(2, '0')}`;
}

function daysInMonth(month) {
    const [year, number] = month.split('-').map(Number);

    return new Date(Date.UTC(year, number, 0)).getUTCDate();
}

/* ------------------------------------------------------------------------------------------------------------------ */
/* User journeys                                                                                                      */
/* ------------------------------------------------------------------------------------------------------------------ */

async function commonJourney(client, number, iteration) {
    const home = await client.get('/', { label: 'GET / (home)' });
    const me = home.page?.props?.auth?.user;

    if (!me) {
        problem('journey', 'GET /', `${client.name}: not signed in`);

        return null;
    }

    await think();
    await client.mutate(
        'PUT',
        '/color-scheme',
        { color_scheme: 'dark' },
        { label: 'PUT /color-scheme' },
    );
    await client.mutate(
        'PUT',
        '/color-scheme',
        { color_scheme: 'light' },
        { label: 'PUT /color-scheme' },
    );
    await client.mutate(
        'PUT',
        '/profile',
        {
            name: me.name,
            surname: me.surname,
            email: me.email,
            phone: `+420 777 ${String(number).padStart(3, '0')} ${iteration}00`,
            color_scheme: 'light',
            locale: me.locale,
        },
        { label: 'PUT /profile' },
    );

    await think();
    const calendar = await client.get('/calendar', { label: 'GET /calendar' });
    const month = calendar.page?.props?.month;
    await client.get(`/calendar?month=${calendar.page?.props?.nextMonth}`, {
        label: 'GET /calendar',
    });

    await think();
    const view = await client.get('/plan-calendar-view', {
        label: 'GET /plan-calendar-view',
    });
    await client.mutate(
        'PUT',
        '/plan-calendar-view/events-filter',
        { events_filter: 'all' },
        { label: 'PUT /plan-calendar-view/events-filter' },
    );
    const nextMonth = nextMonthOf(month ?? view.page?.props?.month);
    const nextView = await client.get(
        `/plan-calendar-view?month=${nextMonth}`,
        { label: 'GET /plan-calendar-view' },
    );
    await client.mutate(
        'PUT',
        '/plan-calendar-view/events-filter',
        { events_filter: 'mine' },
        { label: 'PUT /plan-calendar-view/events-filter' },
    );

    await think();
    const freeDate = `${nextMonth}-${String(((number * 7 + iteration * 3) % daysInMonth(nextMonth)) + 1).padStart(2, '0')}`;
    await client.mutate(
        'PUT',
        '/plan-calendar-view/availability',
        { date: freeDate, available: true },
        { label: 'PUT /plan-calendar-view/availability (select)' },
    );
    await client.mutate(
        'PUT',
        '/plan-calendar-view/availability',
        { date: freeDate, available: false },
        { label: 'PUT /plan-calendar-view/availability (clear)' },
    );

    const today = view.page?.props?.today;
    const assignedDay = [
        ...(view.page?.props?.days ?? []),
        ...(nextView.page?.props?.days ?? []),
    ].find(
        (day) =>
            day.date >= today &&
            day.myEventNames.length > 0 &&
            day.availableUserIds.includes(me.id),
    );

    for (const event of [...allEvents(view.page), ...allEvents(nextView.page)]
        .filter((candidate) => candidate.awaitsChangeAcknowledgement)
        .slice(0, 2)) {
        await client.mutate(
            'POST',
            `/plan-events/${event.id}/change-acknowledgement`,
            undefined,
            { label: 'POST /plan-events/{id}/change-acknowledgement' },
        );
    }

    if (assignedDay && Math.random() < 0.3) {
        await client.mutate(
            'PUT',
            '/plan-calendar-view/availability',
            { date: assignedDay.date, available: false },
            {
                label: 'PUT /plan-calendar-view/availability (clear assigned day + notify)',
            },
        );
    }

    await think();
    const xlsx = await client.get(
        `/plan-calendar-view/export/xlsx?month=${nextMonth}`,
        { inertia: false, label: 'GET /plan-calendar-view/export/xlsx' },
    );
    const pdf = await client.get(
        `/plan-calendar-view/export/pdf?month=${nextMonth}`,
        { inertia: false, label: 'GET /plan-calendar-view/export/pdf' },
    );

    if (xlsx.status !== 200 || pdf.status !== 200) {
        problem(
            'unexpected-status',
            'export',
            `${client.name}: xlsx ${xlsx.status}, pdf ${pdf.status}`,
        );
    }

    await think();
    await client.get('/reports', { label: 'GET /reports' });
    const title = `Load test report ${number}-${iteration}-${Date.now()}`;
    const created = await client.mutate(
        'POST',
        '/reports',
        {
            kind: pick(['bug', 'feature']),
            title,
            description: 'Created by the load test.',
        },
        { label: 'POST /reports' },
    );
    const ownReport = (created.page?.props?.reports ?? []).find(
        (report) => report.title === title,
    );

    if (ownReport) {
        await client.mutate(
            'PUT',
            `/reports/${ownReport.id}`,
            {
                kind: ownReport.kind,
                title: `${title} (edited)`,
                description: 'Edited by the load test.',
            },
            { label: 'PUT /reports/{id}' },
        );
        await client.mutate('DELETE', `/reports/${ownReport.id}`, undefined, {
            label: 'DELETE /reports/{id}',
        });
    } else {
        problem(
            'journey',
            'POST /reports',
            `${client.name}: created report not found in the list`,
        );
    }

    return {
        me,
        month,
        nextMonth,
        reports: created.page?.props?.reports ?? [],
    };
}

async function viewerJourney(client, context) {
    const othersReport = context.reports.find((report) => !report.isOwn);

    const forbidden = [
        { method: 'GET', path: '/accounts' },
        { method: 'GET', path: '/plan-calendar-edit' },
        { method: 'GET', path: '/email-notifications' },
        {
            method: 'POST',
            path: '/plan-events',
            body: { date: `${context.nextMonth}-01` },
        },
    ];

    if (othersReport) {
        forbidden.push({
            method: 'PUT',
            path: `/reports/${othersReport.id}`,
            body: {
                kind: othersReport.kind,
                title: 'hijacked',
                description: 'hijacked',
            },
        });
        forbidden.push({
            method: 'DELETE',
            path: `/reports/${othersReport.id}`,
        });
    }

    for (const { method, path, body } of forbidden) {
        const result = await client.request(method, path, {
            body,
            label: 'security: viewer → forbidden endpoint',
        });

        if (result.status !== 403) {
            problem(
                'authorization',
                `${method} ${path}`,
                `${client.name}: expected 403, got ${result.status}`,
            );
        }
    }
}

async function plannerJourney(client, context, number, iteration) {
    const edit = await client.get(
        `/plan-calendar-edit?month=${context.nextMonth}`,
        { label: 'GET /plan-calendar-edit' },
    );
    const categories = (edit.page?.props?.categories ?? []).filter(
        (category) => !category.label.startsWith('LT '),
    );
    const date = `${context.nextMonth}-${String(((number - 1 + (iteration - 1) * (ADMINISTRATORS + PLANNERS)) % daysInMonth(context.nextMonth)) + 1).padStart(2, '0')}`;

    await think();
    const created = await client.mutate(
        'POST',
        '/plan-events',
        { date },
        { label: 'POST /plan-events' },
    );
    const event = allEvents(created.page)
        .filter(
            (candidate) =>
                candidate.date === date &&
                candidate.name === null &&
                !candidate.isImported &&
                candidate.objects.length === 0,
        )
        .at(-1);

    if (!event || categories.length === 0) {
        problem(
            'journey',
            'POST /plan-events',
            `${client.name}: new event not found`,
        );

        return;
    }

    const objectIds = [];

    for (const text of ['Stage left', 'Stage right']) {
        const added = await client.mutate(
            'POST',
            '/plan-event-objects',
            {
                plan_event_id: event.id,
                plan_event_category_id: pick(categories).id,
                text,
            },
            { label: 'POST /plan-event-objects' },
        );
        const saved = allEvents(added.page).find(
            (candidate) => candidate.id === event.id,
        );
        objectIds.splice(
            0,
            objectIds.length,
            ...(saved?.objects ?? []).map((object) => object.id),
        );
    }

    await think();

    if (objectIds.length === 2) {
        await client.mutate(
            'PUT',
            `/plan-event-objects/${objectIds[0]}`,
            {
                plan_event_category_id: pick(categories).id,
                text: 'Stage centre',
            },
            { label: 'PUT /plan-event-objects/{id}' },
        );
        await client.mutate(
            'PUT',
            `/plan-events/${event.id}/objects/order`,
            { objects: [...objectIds].reverse() },
            { label: 'PUT /plan-events/{id}/objects/order' },
        );
    }

    await client.mutate(
        'PUT',
        `/plan-events/${event.id}/assignments`,
        {
            operator_1: context.me.id,
            operator_2: null,
            operator_3: null,
            engineer_1: null,
            engineer_2: null,
            engineer_3: null,
        },
        { label: 'PUT /plan-events/{id}/assignments' },
    );
    await client.mutate(
        'PUT',
        `/plan-events/${event.id}`,
        { show_original_text: false },
        { label: 'PUT /plan-events/{id}' },
    );
    await client.mutate(
        'PUT',
        '/plan-calendar-edit/staff-visibility',
        { month: context.nextMonth, visible: true },
        { label: 'PUT /plan-calendar-edit/staff-visibility' },
    );

    await think();

    if (objectIds.length > 0) {
        await client.mutate(
            'DELETE',
            `/plan-event-objects/${objectIds[0]}`,
            undefined,
            { label: 'DELETE /plan-event-objects/{id}' },
        );
    }

    await client.mutate('DELETE', `/plan-events/${event.id}`, undefined, {
        label: 'DELETE /plan-events/{id}',
    });

    if (roleOf(number) !== 'planner') {
        return;
    }

    for (const path of [
        '/accounts',
        '/plan-categories',
        '/email-notifications',
        '/plan-import',
    ]) {
        const result = await client.get(path, {
            label: 'security: planner → forbidden endpoint',
        });

        if (result.status !== 403) {
            problem(
                'authorization',
                `GET ${path}`,
                `${client.name}: expected 403, got ${result.status}`,
            );
        }
    }
}

async function administratorJourney(client, context, number, iteration) {
    const suffix = `${number}-${iteration}-${Date.now()}`;

    await client.get('/plan-categories', { label: 'GET /plan-categories' });
    const label = `LT ${suffix}`;
    const createdCategory = await client.mutate(
        'POST',
        '/plan-categories',
        { label, background_color: '#123456', font_color: '#ffffff' },
        { label: 'POST /plan-categories' },
    );
    const category = (createdCategory.page?.props?.categories ?? []).find(
        (candidate) => candidate.label === label,
    );

    if (category) {
        await client.mutate(
            'PUT',
            `/plan-categories/${category.id}`,
            {
                label: `${label} edited`,
                background_color: '#654321',
                font_color: '#000000',
            },
            { label: 'PUT /plan-categories/{id}' },
        );
        await client.mutate(
            'DELETE',
            `/plan-categories/${category.id}`,
            undefined,
            { label: 'DELETE /plan-categories/{id}' },
        );
    }

    await think();
    const accounts = await client.get('/accounts', { label: 'GET /accounts' });
    const viewers = (accounts.page?.props?.permissionGroups ?? []).find(
        (group) => group.name === 'Viewers',
    );
    const accountEmail = `lt-account-${suffix}@example.test`;
    const createdAccount = await client.mutate(
        'POST',
        '/accounts',
        {
            name: 'Load',
            surname: `Test ${suffix}`,
            email: accountEmail,
            phone: null,
            permission_group_id: viewers?.id ?? null,
            permissions: [],
            password: 'LoadTest-2026-pass',
            password_confirmation: 'LoadTest-2026-pass',
        },
        { label: 'POST /accounts' },
    );
    const account = (createdAccount.page?.props?.accounts ?? []).find(
        (candidate) => candidate.email === accountEmail,
    );

    if (account) {
        await client.mutate(
            'PUT',
            `/accounts/${account.id}`,
            {
                name: 'Load',
                surname: `Edited ${suffix}`,
                email: accountEmail,
                phone: '+420 111 222 333',
                permission_group_id: viewers?.id ?? null,
                permissions: [],
            },
            { label: 'PUT /accounts/{id}' },
        );
        await client.mutate(
            'PUT',
            `/accounts/${account.id}/password`,
            {
                password: 'LoadTest-2027-pass',
                password_confirmation: 'LoadTest-2027-pass',
            },
            { label: 'PUT /accounts/{id}/password' },
        );
        await client.mutate(
            'PUT',
            `/accounts/${account.id}/status`,
            { is_enabled: false },
            { label: 'PUT /accounts/{id}/status' },
        );
        await client.mutate('DELETE', `/accounts/${account.id}`, undefined, {
            label: 'DELETE /accounts/{id}',
        });
    } else {
        problem(
            'journey',
            'POST /accounts',
            `${client.name}: created account not found`,
        );
    }

    if (viewers) {
        await client.mutate(
            'PUT',
            `/permission-groups/${viewers.id}/notification-permissions`,
            { permissions: viewers.notification_permissions },
            { label: 'PUT /permission-groups/{id}/notification-permissions' },
        );
    }

    await think();
    const notifications = await client.get('/email-notifications', {
        label: 'GET /email-notifications',
    });
    await client.get('/email-notifications?state=failed', {
        label: 'GET /email-notifications',
    });
    const pending = await client.get('/email-notifications?state=pending', {
        label: 'GET /email-notifications',
    });
    const setting = pick(notifications.page?.props?.actionSettings ?? [null]);

    if (setting) {
        const {
            id,
            action: _action,
            last_batch_sent_at: _lastBatchSentAt,
            ...fields
        } = setting;
        await client.mutate(
            'PUT',
            `/email-notifications/actions/${id}`,
            fields,
            { label: 'PUT /email-notifications/actions/{id}' },
        );
    }

    const pendingRow = pick(pending.page?.props?.notifications ?? [null]);

    if (pendingRow) {
        await client.mutate(
            'POST',
            `/email-notifications/${pendingRow.id}/send`,
            undefined,
            {
                label: 'POST /email-notifications/{id}/send',
                allowStatus: [404],
            },
        );
    }

    await think();
    await client.get('/plan-import', { label: 'GET /plan-import' });
    const reports = await client.get('/reports', { label: 'GET /reports' });
    const reportIds = (reports.page?.props?.reports ?? []).map(
        (report) => report.id,
    );

    if (reportIds.length > 1 && Math.random() < 0.5) {
        await client.mutate(
            'PUT',
            '/reports/order',
            { reports: reportIds },
            { label: 'PUT /reports/order' },
        );
    }

    await plannerJourney(client, context, number, iteration).catch((error) =>
        problem('journey', 'planner part of administrator', error.message),
    );
}

async function virtualUser(number) {
    const role = roleOf(number);
    const startedAt = performance.now();
    const client = new Client(`${role}#${number}`);

    for (let iteration = 1; iteration <= ITERATIONS; iteration++) {
        const login = await client.login(email(number));

        if (login.page?.component !== 'welcome') {
            problem(
                'login',
                'POST /login',
                `${client.name}: did not reach home (${login.status}) ${JSON.stringify(login.page?.props?.errors ?? {})}`,
            );

            continue;
        }

        try {
            const context = await commonJourney(client, number, iteration);

            if (context !== null) {
                if (role === 'viewer') {
                    await viewerJourney(client, context);
                } else if (role === 'planner') {
                    // Planners never reach the administrator endpoints, the check lives in plannerJourney.
                    await plannerJourney(client, context, number, iteration);
                } else {
                    await administratorJourney(
                        client,
                        context,
                        number,
                        iteration,
                    );
                }
            }
        } catch (error) {
            problem('journey', role, `${client.name}: ${error.stack}`);
        }

        await client.mutate('POST', '/logout', undefined, {
            label: 'POST /logout',
        });
    }

    return { number, role, durationMs: performance.now() - startedAt };
}

/* ------------------------------------------------------------------------------------------------------------------ */
/* Security probes (run before the load, with dedicated sessions)                                                     */
/* ------------------------------------------------------------------------------------------------------------------ */

async function securityProbes() {
    const guest = new Client('guest');

    // Unauthenticated access is redirected to the login form.
    for (const path of [
        '/',
        '/plan-calendar-view',
        '/accounts',
        '/reports',
        '/plan-calendar-view/export/pdf',
    ]) {
        const result = await guest.request('GET', path, {
            inertia: false,
            follow: false,
            label: 'security: guest access',
        });
        check(
            `Guest is redirected from ${path}`,
            result.firstStatus === 302,
            `HTTP ${result.firstStatus}`,
        );
    }

    // Security headers and cookie flags of the application itself (nginx adds some in the Docker image).
    const loginPage = await guest.get('/login', {
        inertia: false,
        label: 'security: headers',
    });
    const headers = loginPage.headers;

    for (const header of [
        'x-frame-options',
        'x-content-type-options',
        'content-security-policy',
        'referrer-policy',
        'strict-transport-security',
    ]) {
        check(
            `Application sends ${header}`,
            headers.has(header),
            headers.get(header) ?? 'missing (only nginx in Docker can add it)',
            header === 'content-security-policy' ? 'medium' : 'low',
        );
    }

    const sessionCookie =
        guest.lastSetCookies.find((cookie) => /session=/i.test(cookie)) ?? '';
    check(
        'Session cookie is HttpOnly',
        /httponly/i.test(sessionCookie),
        sessionCookie.split(';').slice(1).join(';'),
    );
    check(
        'Session cookie has SameSite',
        /samesite=(lax|strict)/i.test(sessionCookie),
        sessionCookie.split(';').slice(1).join(';'),
        'medium',
    );
    check(
        'Session cookie is Secure (expected only over HTTPS)',
        /secure/i.test(sessionCookie),
        'plain HTTP test, set SESSION_SECURE_COOKIE=true behind TLS',
        'info',
    );
    check(
        'Login page payload is small',
        loginPage.text.length < 15000,
        `${loginPage.text.length} bytes of HTML (translations of the whole app are inlined)`,
        'low',
    );

    // CSRF protection.
    const noToken = await guest.request('POST', '/login', {
        body: { email: email(100), password: PASSWORD },
        csrf: false,
        follow: false,
        label: 'security: csrf',
    });
    check(
        'POST /login without XSRF token is rejected (419)',
        noToken.firstStatus === 419,
        `HTTP ${noToken.firstStatus}`,
    );

    // Login: same message for unknown accounts, throttling after 5 failures per email, no per-IP limit.
    const probe = new Client('brute-force');
    await probe.get('/login', {
        inertia: false,
        label: 'security: brute force',
    });
    const messages = [];

    for (let attempt = 1; attempt <= 7; attempt++) {
        const result = await probe.request('POST', '/login', {
            body: {
                email: 'nobody-bruteforce@example.test',
                password: `wrong-${attempt}`,
            },
            label: 'security: brute force',
        });
        messages.push(result.page?.props?.errors?.email ?? '');
    }

    check(
        'Login is throttled after 5 failed attempts per email',
        messages[6] !== messages[0] && messages[6] !== '',
        `1st: "${messages[0]}", 7th: "${messages[6]}"`,
    );

    const sprayMessages = [];

    for (let attempt = 1; attempt <= 15; attempt++) {
        const result = await probe.request('POST', '/login', {
            body: {
                email: `spray-${attempt}@example.test`,
                password: 'Winter2026!',
            },
            label: 'security: password spraying',
        });
        sprayMessages.push(result.page?.props?.errors?.email ?? '');
    }

    check(
        'Password spraying (15 emails from one IP) is throttled',
        new Set(sprayMessages).size > 1,
        `${sprayMessages.length} attempts, distinct messages: ${new Set(sprayMessages).size}`,
        'medium',
    );

    const timing = async (userEmail) => {
        const samples = [];

        for (let attempt = 0; attempt < 4; attempt++) {
            const client = new Client('timing');
            await client.get('/login', {
                inertia: false,
                label: 'security: timing',
            });
            const result = await client.request('POST', '/login', {
                body: { email: userEmail, password: `nope-${attempt}` },
                label: 'security: timing',
            });
            samples.push(result.durationMs);
        }

        return samples.sort((a, b) => a - b)[1];
    };
    const existing = await timing(email(99));
    const unknown = await timing('unknown-timing@example.test');
    check(
        'Login timing does not reveal existing accounts',
        Math.abs(existing - unknown) < 40,
        `existing account ≈ ${existing.toFixed(0)} ms, unknown ≈ ${unknown.toFixed(0)} ms`,
        'low',
    );

    // Signed-in probes.
    const viewer = new Client('security-viewer');
    await viewer.login(email(98), PASSWORD, 'security: login');
    const viewerHome = await viewer.get('/', { label: 'security: viewer' });
    const viewerUser = viewerHome.page?.props?.auth?.user;

    const admin = new Client('security-admin');
    await admin.login(email(1), PASSWORD, 'security: login');
    const adminAccounts = await admin.get('/accounts', {
        label: 'security: admin',
    });
    const groups = adminAccounts.page?.props?.permissionGroups ?? [];
    const adminGroup = groups.find((group) => group.name === 'Administrators');

    // Privilege escalation through the profile form (mass assignment).
    await viewer.request('PUT', '/profile', {
        body: {
            name: viewerUser.name,
            surname: viewerUser.surname,
            email: viewerUser.email,
            phone: null,
            color_scheme: 'light',
            locale: viewerUser.locale,
            permission_group_id: adminGroup?.id,
            permissions: ['accounts.manage'],
            is_enabled: true,
        },
        label: 'security: mass assignment',
    });
    const afterEscalation = await viewer.get('/accounts', {
        label: 'security: mass assignment',
    });
    check(
        'Profile update cannot change the permission group or permissions',
        afterEscalation.status === 403,
        `GET /accounts after the attempt: HTTP ${afterEscalation.status}`,
        'critical',
    );

    // Mass assignment and stored XSS through a report.
    const xssTitle =
        '</script><script>window.__xss=1</script><img src=x onerror=alert(1)>';
    await viewer.get('/reports', { label: 'security: report' });
    const created = await viewer.request('POST', '/reports', {
        body: {
            kind: 'bug',
            title: xssTitle,
            description: '<b>bold</b>',
            status: 'done',
            position: -100,
            admin_notes: 'injected',
            user_id: adminGroup?.id,
        },
        label: 'security: report',
    });
    const injected = (created.page?.props?.reports ?? []).find(
        (report) => report.title === xssTitle,
    );
    check(
        'A viewer cannot set status, position or notes of a new report',
        injected?.status === 'todo' &&
            injected?.admin_notes === undefined &&
            injected?.position >= 0,
        JSON.stringify(injected ?? {}),
        'high',
    );

    const fullHtml = await admin.get('/reports', {
        inertia: false,
        label: 'security: xss',
    });
    check(
        'Stored XSS payload is escaped in the HTML page (cannot close the JSON <script>)',
        !fullHtml.text.includes('<script>window.__xss=1</script>') &&
            !fullHtml.text.includes('</script><script>window.__xss'),
        fullHtml.text.includes('\\u003C') || fullHtml.text.includes('\\/script')
            ? 'payload is JSON-escaped'
            : 'check manually',
        'critical',
    );

    // Horizontal access to reports and events of other users.
    const someoneElsesReport = (created.page?.props?.reports ?? []).find(
        (report) => !report.isOwn,
    );

    if (someoneElsesReport) {
        const update = await viewer.request(
            'PUT',
            `/reports/${someoneElsesReport.id}`,
            {
                body: {
                    kind: 'bug',
                    title: 'hijacked',
                    description: 'hijacked',
                },
                label: 'security: idor',
            },
        );
        const remove = await viewer.request(
            'DELETE',
            `/reports/${someoneElsesReport.id}`,
            { label: 'security: idor' },
        );
        check(
            'A viewer cannot edit or delete the report of another user',
            update.status === 403 && remove.status === 403,
            `PUT ${update.status}, DELETE ${remove.status}`,
            'high',
        );
    }

    await viewer.request('PUT', '/plan-calendar-view/events-filter', {
        body: { events_filter: 'all' },
        label: 'security: viewer',
    });
    const view = await viewer.get('/plan-calendar-view', {
        label: 'security: viewer',
    });
    const notMine = allEvents(view.page).find(
        (event) =>
            !Object.values(event.assignments ?? {}).includes(viewerUser.id),
    );

    if (notMine) {
        const ack = await viewer.request(
            'POST',
            `/plan-events/${notMine.id}/change-acknowledgement`,
            { label: 'security: idor' },
        );
        check(
            'A user cannot acknowledge a change of an event they are not assigned to',
            ack.status === 403,
            `HTTP ${ack.status}`,
            'medium',
        );
    }

    check(
        'The plan view does not expose e-mails or phones of the staff',
        !JSON.stringify(view.page?.props?.staff ?? []).includes('@'),
        `${(view.page?.props?.staff ?? []).length} staff entries with keys ${Object.keys(view.page?.props?.staff?.[0] ?? {}).join(', ')}`,
        'medium',
    );

    // Vertical access: a viewer calls administrator and planner endpoints.
    const sampleUserId = (adminAccounts.page?.props?.accounts ?? []).find(
        (account) => account.email === email(97),
    )?.id;
    const forbidden = [
        { method: 'GET', path: '/accounts' },
        { method: 'GET', path: '/plan-categories' },
        { method: 'GET', path: '/plan-import' },
        { method: 'GET', path: '/email-notifications' },
        { method: 'GET', path: '/plan-calendar-edit' },
        { method: 'POST', path: '/plan-events', body: { date: '2030-01-01' } },
        {
            method: 'PUT',
            path: `/accounts/${sampleUserId}/status`,
            body: { is_enabled: false },
        },
        {
            method: 'PUT',
            path: `/accounts/${sampleUserId}/password`,
            body: {
                password: 'Hacked-12345',
                password_confirmation: 'Hacked-12345',
            },
        },
        { method: 'POST', path: '/email-notifications/send-pending' },
        { method: 'PUT', path: '/reports/order', body: { reports: [] } },
        {
            method: 'POST',
            path: '/plan-import/tabs',
            body: { spreadsheet_id: 'x' },
        },
    ];
    const notForbidden = [];

    for (const { method, path, body } of forbidden) {
        const result = await viewer.request(method, path, {
            body,
            label: 'security: vertical',
        });

        if (result.status !== 403) {
            notForbidden.push(`${method} ${path} → ${result.status}`);
        }
    }

    check(
        'Viewer gets 403 on every administrator and planner endpoint',
        notForbidden.length === 0,
        notForbidden.join(', ') || `${forbidden.length} endpoints checked`,
        'critical',
    );

    // Malformed input never causes a server error.
    const malformed = [
        {
            method: 'GET',
            path: "/plan-calendar-view?month=2026-12' OR 1=1--",
        },
        { method: 'GET', path: '/plan-calendar-view?month[]=2026-12' },
        { method: 'GET', path: '/calendar?month=9999-99' },
        {
            method: 'GET',
            path: '/plan-calendar-view/export/pdf?month=../../etc/passwd',
        },
        {
            method: 'PUT',
            path: '/reports/not-a-uuid',
            body: { kind: 'bug', title: 'x', description: 'x' },
        },
        {
            method: 'PUT',
            path: '/plan-calendar-view/availability',
            body: { date: '2000-01-01', available: true },
        },
        {
            method: 'PUT',
            path: '/plan-calendar-view/availability',
            body: { date: { $gt: '' }, available: 'yes' },
        },
        {
            method: 'POST',
            path: '/reports',
            body: {
                kind: 'virus',
                title: 'x'.repeat(300),
                description: ['array'],
            },
        },
        { method: 'GET', path: '/email-notifications?state=<script>&page=-1' },
    ];
    const serverErrors = [];

    for (const { method, path, body } of malformed) {
        const client = path.startsWith('/email') ? admin : viewer;
        const result = await client.request(method, path, {
            body,
            label: 'security: malformed input',
        });

        if (result.status >= 500 || result.status === 0) {
            serverErrors.push(`${method} ${path} → ${result.status}`);
        }
    }

    check(
        'Malformed and injection-like input never returns 5xx',
        serverErrors.length === 0,
        serverErrors.join(', ') || `${malformed.length} requests checked`,
        'high',
    );

    // Error pages do not leak a stack trace.
    const missing = await viewer.get('/does-not-exist', {
        inertia: false,
        label: 'security: error page',
    });
    check(
        '404 page does not leak debug information',
        !/stack trace|vendor\/laravel|whoops/i.test(missing.text),
        `HTTP ${missing.status}`,
        'high',
    );

    // Development endpoints are not reachable.
    for (const path of [
        '/_inertia/devtools/entries',
        '/_boost/browser-logs',
        '/telescope',
        '/.env',
        '/storage/logs/laravel.log',
    ]) {
        const result = await guest.request(
            path === '/_boost/browser-logs' ? 'POST' : 'GET',
            path,
            { inertia: false, follow: false, label: 'security: dev endpoints' },
        );
        check(
            `Development endpoint ${path} is not reachable for guests`,
            ![200].includes(result.firstStatus),
            `HTTP ${result.firstStatus}`,
            path === '/.env' ? 'critical' : 'medium',
        );
    }

    // Exports are not rate limited (an expensive PDF can be requested in a loop).
    const exportTimes = await Promise.all(
        Array.from({ length: 15 }, () =>
            viewer.get('/plan-calendar-view/export/pdf', {
                inertia: false,
                label: 'security: export flood',
            }),
        ),
    );
    const throttled = exportTimes.filter(
        (result) => result.status === 429,
    ).length;
    check(
        'Expensive PDF export is rate limited',
        throttled > 0,
        `15 parallel PDF exports by one user: ${throttled} throttled, slowest ${Math.max(...exportTimes.map((result) => result.durationMs)).toFixed(0)} ms`,
        'medium',
    );

    // A disabled account loses its session immediately; logout invalidates the session.
    const victim = new Client('security-victim');
    await victim.login(email(96), PASSWORD, 'security: login');
    const victimId = (adminAccounts.page?.props?.accounts ?? []).find(
        (account) => account.email === email(96),
    )?.id;
    await admin.request('PUT', `/accounts/${victimId}/status`, {
        body: { is_enabled: false },
        label: 'security: disable account',
    });
    const afterDisable = await victim.request('GET', '/', {
        inertia: false,
        follow: false,
        label: 'security: disable account',
    });
    check(
        'A disabled account is signed out on its next request',
        afterDisable.firstStatus === 302,
        `HTTP ${afterDisable.firstStatus}`,
        'high',
    );
    await admin.request('PUT', `/accounts/${victimId}/status`, {
        body: { is_enabled: true },
        label: 'security: disable account',
    });

    const loggedOut = new Client('security-logout');
    await loggedOut.login(email(95), PASSWORD, 'security: login');
    const savedCookies = new Map(loggedOut.cookies);
    await loggedOut.request('POST', '/logout', { label: 'security: logout' });
    loggedOut.cookies = savedCookies;
    const replay = await loggedOut.request('GET', '/', {
        inertia: false,
        follow: false,
        label: 'security: logout',
    });
    check(
        'A session cookie is useless after logout',
        replay.firstStatus === 302,
        `HTTP ${replay.firstStatus}`,
        'high',
    );

    // Weak password accepted for a new account (depends on APP_ENV, production requires 8 characters with mixed case and numbers).
    const weakEmail = `weak-${Date.now()}@example.test`;
    await admin.get('/accounts', { label: 'security: password policy' });
    const weak = await admin.request('POST', '/accounts', {
        body: {
            name: 'Weak',
            surname: 'Password',
            email: weakEmail,
            phone: null,
            permission_group_id: null,
            permissions: [],
            password: 'password',
            password_confirmation: 'password',
        },
        label: 'security: password policy',
    });
    const weakAccount = (weak.page?.props?.accounts ?? []).find(
        (account) => account.email === weakEmail,
    );
    check(
        'The password "password" is rejected for a new account',
        weakAccount === undefined,
        weakAccount
            ? 'accepted in this environment'
            : `rejected: ${JSON.stringify(weak.page?.props?.errors ?? {})}`,
        'medium',
    );

    if (weakAccount) {
        await admin.request('PUT', `/accounts/${weakAccount.id}/status`, {
            body: { is_enabled: false },
            label: 'security: password policy',
        });
        await admin.request('DELETE', `/accounts/${weakAccount.id}`, {
            label: 'security: password policy',
        });
    }

    if (injected) {
        await viewer.request('DELETE', `/reports/${injected.id}`, {
            label: 'security: report',
        });
    }
}

/* ------------------------------------------------------------------------------------------------------------------ */
/* Main                                                                                                               */
/* ------------------------------------------------------------------------------------------------------------------ */

async function main() {
    const ping = await fetch(`${BASE}/up`).catch(() => null);

    if (ping === null || ping.status !== 200) {
        console.error(`The application is not reachable at ${BASE}/up`);
        process.exit(1);
    }

    if (args['skip-security'] !== 'true') {
        console.log('Running security probes…');
        await securityProbes();
        metrics.clear();
        problems.splice(
            0,
            problems.length,
            ...problems.filter((entry) => entry.kind !== 'validation-error'),
        );
        requestCount = 0;
        transferredBytes = 0;
    }

    console.log(
        `Starting ${USERS} users (${ITERATIONS} iterations each, ramp-up ${RAMP_SECONDS} s) against ${BASE}…`,
    );
    const started = performance.now();
    const users = await Promise.all(
        Array.from({ length: USERS }, (_, index) =>
            sleep((index * RAMP_SECONDS * 1000) / USERS).then(() =>
                virtualUser(index + 1),
            ),
        ),
    );
    const wallMs = performance.now() - started;

    const endpoints = [...metrics]
        .map(([label, metric]) => {
            const sorted = [...metric.durations].sort((a, b) => a - b);
            const errors = Object.entries(metric.statuses)
                .filter(
                    ([status]) =>
                        status === 'network-error' || Number(status) >= 400,
                )
                .reduce((sum, [, count]) => sum + count, 0);

            return {
                label,
                count: sorted.length,
                errors,
                statuses: metric.statuses,
                avgMs: Math.round(
                    sorted.reduce((sum, value) => sum + value, 0) /
                        sorted.length,
                ),
                p50Ms: Math.round(percentile(sorted, 50)),
                p90Ms: Math.round(percentile(sorted, 90)),
                p95Ms: Math.round(percentile(sorted, 95)),
                p99Ms: Math.round(percentile(sorted, 99)),
                maxMs: Math.round(sorted.at(-1)),
                avgKb: Math.round(metric.bytes / sorted.length / 102.4) / 10,
            };
        })
        .sort((a, b) => b.p95Ms - a.p95Ms);

    const allDurations = [...metrics.values()]
        .flatMap((metric) => metric.durations)
        .sort((a, b) => a - b);
    const problemSummary = Object.values(
        problems.reduce((groups, entry) => {
            const key = `${entry.kind}|${entry.label}`;
            groups[key] ??= {
                kind: entry.kind,
                label: entry.label,
                count: 0,
                examples: [],
            };
            groups[key].count++;

            if (groups[key].examples.length < 3) {
                groups[key].examples.push(entry.detail);
            }

            return groups;
        }, {}),
    ).sort((a, b) => b.count - a.count);

    const result = {
        base: BASE,
        startedAt: new Date(Date.now() - wallMs).toISOString(),
        users: USERS,
        iterations: ITERATIONS,
        rampSeconds: RAMP_SECONDS,
        wallSeconds: Math.round(wallMs / 100) / 10,
        httpRequests: requestCount,
        requestsPerSecond: Math.round((requestCount / wallMs) * 10000) / 10,
        transferredMb: Math.round(transferredBytes / 1048576),
        overall: {
            p50Ms: Math.round(percentile(allDurations, 50)),
            p90Ms: Math.round(percentile(allDurations, 90)),
            p95Ms: Math.round(percentile(allDurations, 95)),
            p99Ms: Math.round(percentile(allDurations, 99)),
            maxMs: Math.round(allDurations.at(-1) ?? 0),
        },
        journeys: {
            avgSeconds:
                Math.round(
                    users.reduce((sum, user) => sum + user.durationMs, 0) /
                        users.length /
                        100,
                ) / 10,
            slowestSeconds:
                Math.round(
                    Math.max(...users.map((user) => user.durationMs)) / 100,
                ) / 10,
        },
        endpoints,
        problems: problemSummary,
        securityChecks,
    };

    await mkdir(dirname(OUT), { recursive: true });
    await writeFile(OUT, JSON.stringify(result, null, 2));

    console.table(endpoints.map(({ statuses: _statuses, ...row }) => row));
    console.log(
        JSON.stringify(
            {
                ...result,
                endpoints: undefined,
                problems: problemSummary.map(
                    ({ examples: _examples, ...row }) => row,
                ),
                securityChecks: undefined,
            },
            null,
            2,
        ),
    );
    console.table(securityChecks.map(({ detail: _detail, ...row }) => row));
    console.log(`Full result: ${OUT}`);
}

await main();
