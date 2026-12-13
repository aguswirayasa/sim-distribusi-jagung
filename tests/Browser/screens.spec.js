/*
 * T6.1 Screens sweep (BB-23). Plain Node + the preinstalled Playwright; not a @playwright/test suite.
 *
 *   php artisan migrate:fresh --seed        # APP_ENV=local, so the demo data exists
 *   php artisan serve                       # or any running copy of the app
 *   npm run screens -- http://127.0.0.1:8000
 *
 * What it does
 *   - Reads every GET route from `php artisan route:list --json`, so a new page is swept without
 *     editing this file. Route parameters ({order}, {shipment}, …) are filled from the seeded
 *     database; {order} and {shipment} are visited once per status that exists.
 *   - Visits each page as a guest, as the admin and as each demo buyer, at 1440 and 390 px, and
 *     saves a full-page screenshot to docs/screens/<role>/<route>[-<variant>]-<width>.png
 *     (deviceScaleFactor 1). Each demo buyer also gets their dashboard and every one of their orders.
 *   - Files (PDF, Excel, proofs) are fetched with the same session and only their status is checked.
 *   - Opens every <x-modal> trigger on each page, waits for the transition to end, and checks with
 *     elementFromPoint that the dialog's confirm button (its last footer button) is on top.
 *     It never submits: destructive dialogs stay unconfirmed.
 *
 * It exits non-zero on: a horizontal page scroll, a console error, a page error, a failed
 * same-origin request (4xx/5xx), a page or file that is not 2xx/3xx, a covered confirm button,
 * a form control without a label, a button or link without a name, a nav without aria-current,
 * or a status chip whose text contrast is below 4.5:1.
 *
 * Screenshots are compressed with pngquant when it is on the PATH (apt-get install pngquant).
 *
 * Options (environment): SCREENS_ADMIN_EMAIL, SCREENS_PASSWORD (default: SEED_DEMO_PASSWORD, then
 * SEED_ADMIN_PASSWORD, read from the environment or .env), SCREENS_ONLY (substring filter on the
 * route name), SCREENS_NO_SHOTS=1 (checks only).
 */
import { createRequire } from 'node:module';
import { execFileSync } from 'node:child_process';
import { mkdirSync, readFileSync, existsSync, rmSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const require = createRequire(import.meta.url);
const { chromium } = require('playwright');

const root = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const base = (process.argv[2] || process.env.SCREENS_BASE_URL || 'http://127.0.0.1:8000').replace(/\/$/, '');
const shotsDir = join(root, 'docs', 'screens');
const widths = [1440, 390];
const only = process.env.SCREENS_ONLY || '';
const takeShots = process.env.SCREENS_NO_SHOTS !== '1';

/* ---------- configuration from .env ---------- */

function dotenv() {
    const file = join(root, '.env');
    if (!existsSync(file)) return {};
    return Object.fromEntries(
        readFileSync(file, 'utf8')
            .split('\n')
            .map((l) => l.match(/^\s*([A-Z0-9_]+)\s*=\s*"?([^"\n]*)"?\s*$/))
            .filter(Boolean)
            .map((m) => [m[1], m[2]]),
    );
}
const env = { ...dotenv(), ...process.env };
const adminEmail = env.SCREENS_ADMIN_EMAIL || env.SEED_ADMIN_EMAIL || 'admin@udprasetya.test';
const adminPassword = env.SCREENS_PASSWORD || env.SEED_ADMIN_PASSWORD;
const buyerPassword = env.SCREENS_PASSWORD || env.SEED_DEMO_PASSWORD || env.SEED_ADMIN_PASSWORD;
if (!adminPassword) {
    console.error('No password: set SCREENS_PASSWORD or SEED_ADMIN_PASSWORD in .env.');
    process.exit(2);
}

/* ---------- routes and seeded ids ---------- */

const artisan = (...args) => execFileSync('php', ['artisan', ...args], { cwd: root, encoding: 'utf8', maxBuffer: 1 << 26 });

const routes = JSON.parse(artisan('route:list', '--json', '--method=GET'))
    .filter((r) => r.name && r.method.includes('GET'))
    .map((r) => ({ name: r.name, uri: r.uri, auth: r.middleware.some((m) => /Authenticate$|^auth$/.test(m)) || r.middleware.includes('auth') }));

/** Routes the sweep does not open, and why. */
const skipped = {
    'password.reset': 'needs a one-time token from a reset mail',
    'password.confirm': 'Breeze scaffolding; nothing links to it',
    'verification.notice': 'User does not implement MustVerifyEmail',
    'verification.verify': 'needs a signed link from a verification mail',
    'storage.local': 'framework file route; answers signed URLs only',
};

const seed = JSON.parse(
    artisan(
        'tinker',
        '--execute',
        `
        $orders = App\\Models\\Order::with('customer.user')->orderBy('id')->get();
        $byStatus = fn ($rows) => $rows->groupBy(fn ($r) => $r->status->value)->map(fn ($g) => $g->first()->id);
        echo json_encode([
            'orders' => $byStatus($orders),
            'shipments' => $byStatus(App\\Models\\Shipment::whereNull('cancelled_at')->orderBy('id')->get()),
            'customer' => App\\Models\\Customer::whereNotNull('user_id')->orderBy('id')->value('id'),
            'vehicle' => App\\Models\\Vehicle::orderBy('id')->value('id'),
            'driver' => App\\Models\\Driver::orderBy('id')->value('id'),
            'proofPayment' => App\\Models\\Payment::whereNotNull('proof_path')->orderBy('id')->first()?->only('id', 'order_id'),
            'buyers' => App\\Models\\Customer::with('user')->whereNotNull('user_id')->orderBy('id')->get()
                ->filter(fn ($c) => str_ends_with($c->user->email, '@demo.test'))
                ->map(fn ($c) => ['email' => $c->user->email, 'orders' => $orders->where('customer_id', $c->id)->map(fn ($o) => ['id' => $o->id, 'status' => $o->status->value])->values()])
                ->values(),
            'proofOwner' => ($p = App\\Models\\Payment::whereNotNull('proof_path')->orderBy('id')->first()) ? $p->order->customer->user?->email : null,
        ]);
        `,
    ),
);

if (!seed.buyers.length) {
    console.error('No demo buyers: run `php artisan migrate:fresh --seed` with APP_ENV=local first.');
    process.exit(2);
}

/** The URLs (with a variant label) to open for one route, as one role. */
function urlsFor(route, role, buyer) {
    if (skipped[route.name]) return [];
    const params = [...route.uri.matchAll(/\{(\w+)\??\}/g)].map((m) => m[1]);
    const fill = (values) => '/' + route.uri.replace(/\{(\w+)\??\}/g, (_, p) => values[p]).replace(/^\//, '');
    if (params.length === 0) {
        // The schedule form opens for one approved order.
        if (route.name === 'admin.shipments.create') return seed.orders.disetujui ? [{ variant: '', url: `/${route.uri}?order=${seed.orders.disetujui}` }] : [];
        return [{ variant: '', url: route.uri === '/' ? '/' : '/' + route.uri }];
    }
    if (params.length > 1) return null;
    const p = params[0];
    if (p === 'order') {
        const ids = role === 'admin' ? Object.entries(seed.orders) : buyer.orders.map((o) => [o.status, o.id]);
        return ids.map(([status, id]) => ({ variant: status, url: fill({ order: id }) }));
    }
    if (p === 'shipment') {
        return Object.entries(seed.shipments)
            .filter(([status]) => !route.name.endsWith('.edit') || status === 'dijadwalkan') // only a scheduled shipment can be rescheduled
            .map(([status, id]) => ({ variant: status, url: fill({ shipment: id }) }));
    }
    if (p === 'payment') {
        if (!seed.proofPayment || (role !== 'admin' && seed.proofOwner !== buyer.email)) return 'no seeded payment with a proof for this user';
        return [{ variant: '', url: fill({ payment: seed.proofPayment.id }) }];
    }
    if (['customer', 'vehicle', 'driver'].includes(p)) return [{ variant: '', url: fill({ [p]: seed[p] }) }];
    return null; // an unknown parameter: reported as a failure
}

/* ---------- checks that run inside the page ---------- */

/** Accessibility and layout checks; returns a list of problems. */
function pageChecks() {
    const problems = [];
    const doc = document.documentElement;
    if (doc.scrollWidth > doc.clientWidth) problems.push(`horizontal scroll: scrollWidth ${doc.scrollWidth} > clientWidth ${doc.clientWidth}`);

    const visible = (el) => !!(el.offsetWidth || el.offsetHeight || el.getClientRects().length) && getComputedStyle(el).visibility !== 'hidden';
    const describe = (el) => `<${el.tagName.toLowerCase()}${el.id ? '#' + el.id : ''}${el.name ? ' name=' + el.name : ''}${el.className && typeof el.className === 'string' ? ' .' + el.className.trim().split(/\s+/).slice(0, 2).join('.') : ''}>`;
    const accessibleName = (el) =>
        (el.getAttribute('aria-label') || '').trim() ||
        (el.getAttribute('aria-labelledby') || '').split(/\s+/).map((id) => document.getElementById(id)?.textContent || '').join(' ').trim() ||
        (el.getAttribute('title') || '').trim() ||
        el.textContent.trim() ||
        [...el.querySelectorAll('img[alt]')].map((i) => i.alt).join(' ').trim();

    // Every visible form control has a label.
    for (const el of document.querySelectorAll('input:not([type=hidden]):not([type=submit]):not([type=button]), select, textarea')) {
        if (!visible(el) && el.type !== 'file') continue;
        const labelled =
            (el.id && document.querySelector(`label[for="${CSS.escape(el.id)}"]`)) ||
            el.closest('label') ||
            (el.getAttribute('aria-label') || '').trim() ||
            (el.getAttribute('aria-labelledby') || '').trim();
        if (!labelled) problems.push(`form control without a label: ${describe(el)}`);
    }

    // Every visible button and link has a name (icon-only ones need aria-label).
    for (const el of document.querySelectorAll('button, a[href], [role=button]')) {
        if (!visible(el)) continue;
        if (!accessibleName(el)) problems.push(`button or link without a name: ${describe(el)}`);
    }

    // The signed-in shell marks where you are: a sidebar or top-bar link to this very page carries
    // aria-current="page", and the main nav has exactly one current item when one of its links matches.
    // (The brand mark, the link holding the lime bars, goes home from anywhere and is left out.)
    for (const a of document.querySelectorAll('#app-sidebar a[href]:not(:has(.bg-accent)), header a[href]:not(:has(.bg-accent))')) {
        const target = new URL(a.href, location.href);
        if (target.origin === location.origin && target.pathname === location.pathname && target.pathname !== '/' && a.getAttribute('aria-current') !== 'page') {
            problems.push(`link to the current page without aria-current: ${describe(a)} "${accessibleName(a)}"`);
        }
    }
    const nav = document.querySelector('nav[aria-label="Navigasi utama"]');
    if (nav && nav.querySelectorAll('[aria-current="page"]').length > 1) problems.push('nav: more than one item has aria-current="page"');

    // Status chips: text contrast at least 4.5:1 against their own background (DESIGN §2, WCAG AA).
    const rgb = (s) => (s.match(/[\d.]+/g) || []).map(Number);
    const lum = ([r, g, b]) => {
        const c = [r, g, b].map((v) => {
            v /= 255;
            return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4;
        });
        return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2];
    };
    const bgOf = (el) => {
        for (let e = el; e; e = e.parentElement) {
            const c = rgb(getComputedStyle(e).backgroundColor);
            if (c.length >= 3 && (c.length < 4 || c[3] > 0.5)) return c;
        }
        return [255, 255, 255];
    };
    const seen = new Set();
    for (const el of document.querySelectorAll('[class*="chip-"]')) {
        if (!visible(el) || !el.textContent.trim()) continue;
        const cls = [...el.classList].find((c) => c.startsWith('chip-'));
        const fg = rgb(getComputedStyle(el).color);
        const bg = bgOf(el);
        const [hi, lo] = [lum(fg), lum(bg)].sort((a, b) => b - a);
        const ratio = (hi + 0.05) / (lo + 0.05);
        const key = `${cls}:${fg}:${bg}`;
        if (ratio < 4.5 && !seen.has(key)) {
            seen.add(key);
            problems.push(`chip contrast ${ratio.toFixed(2)}:1 < 4.5 for .${cls} "${el.textContent.trim()}"`);
        }
    }
    return problems;
}

/** Marks every visible element whose click opens an <x-modal>; returns [{index, modal}]. */
function markModalTriggers() {
    const found = [];
    let i = 0;
    for (const el of document.querySelectorAll('*')) {
        for (const attr of el.attributes) {
            if ((attr.name.startsWith('x-on:click') || attr.name.startsWith('@click')) && attr.value.includes('open-modal')) {
                const m = attr.value.match(/open-modal['"]?\s*,\s*['"]([^'"]+)['"]/);
                if (!m) continue;
                if (!(el.offsetWidth || el.offsetHeight)) continue;
                el.setAttribute('data-screens-trigger', String(i));
                found.push({ index: i++, modal: m[1], label: el.textContent.trim().replace(/\s+/g, ' ').slice(0, 40) });
            }
        }
    }
    return found;
}

/* ---------- the sweep ---------- */

const failures = [];
const notes = [];
let pagesVisited = 0;
let modalsChecked = 0;
const fail = (where, what) => failures.push(`${where}: ${what}`);

async function login(context, email, password) {
    const page = await context.newPage();
    await page.goto(`${base}/login`);
    await page.fill('input[name=email]', email);
    await page.fill('input[name=password]', password);
    await Promise.all([page.waitForURL((u) => !u.pathname.startsWith('/login')), page.click('form button[type=submit]')]);
    await page.close();
}

async function checkModals(page, where) {
    const triggers = await page.evaluate(markModalTriggers);
    for (const t of triggers) {
        const label = `${where} modal "${t.modal}" (${t.label})`;
        const trigger = page.locator(`[data-screens-trigger="${t.index}"]`);
        try {
            await trigger.scrollIntoViewIfNeeded();
            await trigger.click();
            const dialog = page.locator('[role=dialog]:visible').last();
            await dialog.waitFor({ state: 'visible', timeout: 3000 });
            // Wait for the enter transition to end: a transform during it can lift the panel above
            // a backdrop that covers it afterwards (the PR #5 bug), so an early check passes falsely.
            // (Alpine may cancel and restart a transition, which rejects `finished`: ignore that and wait for the end state.)
            await dialog.evaluate((el) => Promise.all(el.getAnimations({ subtree: true }).map((a) => a.finished.catch(() => null))));
            await page.waitForFunction(
                (el) => getComputedStyle(el).opacity === '1' && ['none', 'matrix(1, 0, 0, 1, 0, 0)'].includes(getComputedStyle(el).transform) && !el.getAnimations({ subtree: true }).length,
                await dialog.elementHandle(),
                { timeout: 3000 },
            );
            await page.waitForTimeout(50);
            const confirm = dialog.locator('button:visible').last();
            await confirm.scrollIntoViewIfNeeded();
            const onTop = await confirm.evaluate((btn) => {
                const r = btn.getBoundingClientRect();
                const hit = document.elementFromPoint(r.left + r.width / 2, r.top + r.height / 2);
                return { ok: !!hit && (hit === btn || btn.contains(hit)), hit: hit ? hit.outerHTML.slice(0, 80) : null, text: btn.textContent.trim() };
            });
            if (!onTop.ok) fail(label, `confirm button "${onTop.text}" is covered by ${onTop.hit}`);
            modalsChecked++;
            await page.keyboard.press('Escape');
            await dialog.waitFor({ state: 'hidden', timeout: 3000 });
        } catch (e) {
            fail(label, `could not open and check: ${e.message.split('\n')[0]}`);
            await page.keyboard.press('Escape').catch(() => {});
        }
    }
}

async function visit(context, role, name, variant, url, width) {
    const where = `[${role} ${width}px] ${name}${variant ? ' (' + variant + ')' : ''} ${url}`;
    const page = await context.newPage();
    const errors = [];
    page.on('console', (m) => m.type() === 'error' && errors.push(`console error: ${m.text()}`));
    page.on('pageerror', (e) => errors.push(`page error: ${e.message}`));
    page.on('response', (r) => r.url().startsWith(base) && r.status() >= 400 && errors.push(`${r.status()} for ${r.url()}`));

    // A file route (PDF, Excel, proof) is fetched with the session; only its status matters.
    const head = await context.request.get(base + url, { maxRedirects: 0 });
    const type = head.headers()['content-type'] || '';
    if (head.status() >= 400) {
        fail(where, `status ${head.status()}`);
        await page.close();
        return;
    }
    if (head.status() < 300 && !type.includes('text/html')) {
        notes.push(`${where}: file ${type.split(';')[0]}, ${head.status()}`);
        await page.close();
        return;
    }

    const response = await page.goto(base + url, { waitUntil: 'networkidle' });
    pagesVisited++;
    if (!response || response.status() >= 400) fail(where, `status ${response?.status()}`);
    await page.evaluate(() => document.fonts.ready);

    for (const problem of await page.evaluate(pageChecks)) fail(where, problem);

    // A route that only redirects (e.g. /dashboard) is checked but not photographed twice.
    const redirected = new URL(page.url()).pathname !== new URL(base + url).pathname;
    if (redirected) notes.push(`${where}: redirects to ${new URL(page.url()).pathname}, no screenshot`);

    if (takeShots && !redirected) {
        const file = join(shotsDir, role.replace(/@.*/, ''), `${name}${variant ? '-' + variant : ''}-${width}.png`);
        mkdirSync(dirname(file), { recursive: true });
        await page.screenshot({ path: file, fullPage: true });
    }

    // At phone width the sidebar must be a drawer (BB-23): hidden until the menu button opens it.
    if (width === 390 && (await page.locator('button[aria-label="Buka menu"]').count())) {
        const sidebar = page.locator('#app-sidebar');
        const box = await sidebar.boundingBox();
        if (box && box.x + box.width > 1) fail(where, 'the sidebar is on screen at 390 px instead of in a drawer');
        if (name.endsWith('dashboard') && takeShots && !redirected) {
            await page.click('button[aria-label="Buka menu"]');
            await page.waitForTimeout(400);
            await page.screenshot({ path: join(shotsDir, role.replace(/@.*/, ''), `${name}-drawer-390.png`) });
            await page.keyboard.press('Escape');
            await page.waitForTimeout(400);
        }
    }

    await checkModals(page, where);
    for (const e of errors) fail(where, e);
    await page.close();
}

const browser = await chromium.launch();
if (takeShots && !only) rmSync(shotsDir, { recursive: true, force: true });

const plan = [];
const guestRoutes = routes.filter((r) => !r.auth && !r.uri.startsWith('storage') && r.uri !== 'up');
for (const r of guestRoutes) for (const u of urlsFor(r, 'guest') || []) plan.push({ role: 'guest', route: r, ...u });

const buyer = seed.buyers.find((b) => b.orders.some((o) => o.status === 'ditawarkan')) || seed.buyers[0];
for (const r of routes.filter((r) => r.auth)) {
    const roles = r.name.startsWith('admin.') || r.name === 'dev.components' ? ['admin'] : r.name.startsWith('buyer.') ? [buyer.email] : ['admin', buyer.email];
    for (const role of roles) {
        const urls = urlsFor(r, role === 'admin' ? 'admin' : 'buyer', buyer);
        if (urls === null) fail(r.name, `no value for its route parameters (${r.uri}); teach urlsFor() about it`);
        else if (typeof urls === 'string') notes.push(`${r.name} as ${role}: skipped, ${urls}`);
        else for (const u of urls) plan.push({ role, route: r, ...u });
    }
}
// Every other demo buyer: their dashboard and each of their orders, so every buyer-side state is seen.
for (const b of seed.buyers.filter((b) => b !== buyer)) {
    plan.push({ role: b.email, route: { name: 'buyer.dashboard' }, variant: '', url: '/pembeli/dashboard' });
    for (const o of b.orders) plan.push({ role: b.email, route: { name: 'buyer.orders.show' }, variant: o.status, url: `/pembeli/pesanan/${o.id}` });
}
for (const [name, why] of Object.entries(skipped)) notes.push(`${name}: not opened, ${why}`);

const contexts = {};
for (const width of widths) {
    for (const item of plan.filter((p) => !only || p.route.name.includes(only))) {
        const key = `${item.role}@${width}`;
        if (!contexts[key]) {
            contexts[key] = await browser.newContext({ viewport: { width, height: 900 }, deviceScaleFactor: 1, locale: 'id-ID', timezoneId: 'Asia/Makassar' });
            if (item.role === 'admin') await login(contexts[key], adminEmail, adminPassword);
            else if (item.role !== 'guest') await login(contexts[key], item.role, buyerPassword);
        }
        // Different buyers would overwrite each other's shots: name them after the buyer.
        const role = item.role.includes('@') ? item.role.split('@')[0] : item.role;
        try {
            await visit(contexts[key], role, item.route.name, item.variant, item.url, width);
        } catch (e) {
            fail(`[${role} ${width}px] ${item.route.name} ${item.url}`, e.message.split('\n')[0]);
        }
    }
}
await browser.close();

// Shrink the screenshots (~70 %) with pngquant when it is installed; skipped otherwise.
if (takeShots) {
    const pngs = execFileSync('find', [shotsDir, '-name', '*.png'], { encoding: 'utf8' }).split('\n').filter(Boolean);
    try {
        execFileSync('pngquant', ['--quality=70-95', '--speed=1', '--skip-if-larger', '--force', '--ext=.png', ...pngs]);
        notes.push(`pngquant: compressed ${pngs.length} screenshots`);
    } catch (e) {
        notes.push(e.code === 'ENOENT' ? 'pngquant not installed: screenshots left uncompressed' : `pngquant: ${e.message.split('\n')[0]}`);
    }
}

for (const n of notes) console.log('note  ' + n);
console.log(`\n${pagesVisited} page views, ${modalsChecked} modal checks, ${plan.length} URLs × ${widths.length} widths.`);
if (failures.length) {
    console.error(`\n${failures.length} problem(s):`);
    for (const f of failures) console.error('  ✗ ' + f);
    process.exit(1);
}
console.log('✓ no horizontal scroll, console or page errors, bad statuses, covered confirm buttons, unlabelled controls, unnamed buttons or low-contrast chips.');
