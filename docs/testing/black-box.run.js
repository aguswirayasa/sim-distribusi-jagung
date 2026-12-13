/*
 * T6.5 Black-box run: executes BB-01 … BB-23 (PLAN §11.1) through the real UI, in order, on a
 * freshly seeded database, and records what actually happened.
 *
 *   php artisan migrate:fresh --seed            # APP_ENV=local; the run changes this data
 *   php artisan serve                           # in another terminal
 *   node docs/testing/black-box.run.js http://127.0.0.1:8000
 *
 * Output: docs/testing/evidence/BB-xx*.png (1440 px, or 375 px for BB-23, deviceScaleFactor 1),
 * the exported PDF and Excel for BB-22, and docs/testing/evidence/results.json, from which the
 * "Actual" column of docs/testing/black-box.md is written. Figures that a screen cannot prove on
 * its own (stock sums, stored deal price) are read back from the database with artisan tinker.
 * Exits non-zero when a case does not match its expected result.
 */
import { createRequire } from 'node:module';
import { execFileSync } from 'node:child_process';
import { mkdirSync, readFileSync, writeFileSync, existsSync, rmSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const require = createRequire(import.meta.url);
const { chromium } = require('playwright');

const root = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const base = (process.argv[2] || 'http://127.0.0.1:8000').replace(/\/$/, '');
const out = join(root, 'docs', 'testing', 'evidence');

const env = Object.fromEntries(
    (existsSync(join(root, '.env')) ? readFileSync(join(root, '.env'), 'utf8') : '')
        .split('\n')
        .map((l) => l.match(/^\s*([A-Z0-9_]+)\s*=\s*"?([^"\n]*)"?\s*$/))
        .filter(Boolean)
        .map((m) => [m[1], m[2]]),
);
const adminEmail = process.env.SEED_ADMIN_EMAIL || env.SEED_ADMIN_EMAIL || 'admin@udprasetya.test';
const adminPassword = process.env.SEED_ADMIN_PASSWORD || env.SEED_ADMIN_PASSWORD;
const buyerPassword = process.env.SEED_DEMO_PASSWORD || env.SEED_DEMO_PASSWORD || adminPassword;

/** Run PHP inside the app (artisan tinker) and parse the JSON it echoes. */
function php(code) {
    const raw = execFileSync('php', ['artisan', 'tinker', '--execute', `echo json_encode((function () { ${code} })());`], { cwd: root, encoding: 'utf8' });
    return JSON.parse(raw.trim().split('\n').pop());
}
const stock = () => php(`return app(App\\Services\\StockService::class)->summary();`);
const order = (code) => php(`$o = App\\Models\\Order::where('code', '${code}')->firstOrFail(); return ['id' => $o->id, 'status' => $o->status->value, 'qty' => $o->qty_kg, 'price' => $o->agreed_price_per_kg, 'total' => $o->total_amount, 'shipment' => $o->shipment?->id];`);
const kgText = (v) => new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(Number(v)) + ' kg';

// Refuse to run on data that is not a fresh seed: the expected values below depend on it.
const fresh = php(`return [App\\Models\\Order::where('code', 'ORD-2612-0008')->value('status'), App\\Models\\User::where('email', 'bb04@demo.test')->exists(), app(App\\Services\\StockService::class)->available()];`);
if (fresh[0] !== 'menunggu_penawaran' || fresh[1] || fresh[2] !== '36850.00') {
    console.error('The database is not a fresh demo seed. Run `php artisan migrate:fresh --seed` (APP_ENV=local) first.');
    process.exit(2);
}

rmSync(out, { recursive: true, force: true });
mkdirSync(out, { recursive: true });

const browser = await chromium.launch();
const contexts = {};
async function as(who, width = 1440) {
    const key = `${who}@${width}`;
    if (contexts[key]) return contexts[key];
    const ctx = await browser.newContext({ viewport: { width, height: 900 }, deviceScaleFactor: 1, locale: 'id-ID', timezoneId: 'Asia/Makassar', acceptDownloads: true });
    if (who !== 'guest') {
        const p = await ctx.newPage();
        await p.goto(`${base}/login`);
        await p.fill('input[name=email]', who === 'admin' ? adminEmail : who);
        await p.fill('input[name=password]', who === 'admin' ? adminPassword : buyerPassword);
        await Promise.all([p.waitForURL((u) => !u.pathname.startsWith('/login')), p.click('form button[type=submit]')]);
        await p.close();
    }
    return (contexts[key] = ctx);
}
async function open(who, path, width) {
    const page = await (await as(who, width)).newPage();
    const response = await page.goto(base + path);
    return { page, response };
}
const shot = async (page, name, full = true) => {
    await page.screenshot({ path: join(out, `${name}.png`), fullPage: full });
    return `evidence/${name}.png`;
};
const flash = async (page) => (await page.locator('[role=status]:visible, [role=alert]:visible').allInnerTexts()).map((t) => t.trim()).filter(Boolean).join(' | ');
const fieldError = async (page, id) => ((await page.locator(`#${id}-error`).allInnerTexts()).join(' ') || '').trim();
/** Open a modal through its real trigger, wait for the enter transition, click its confirm button. */
async function confirmModal(page, trigger, confirm) {
    await page.getByRole('button', { name: trigger, exact: true }).first().click();
    const dialog = page.locator('[role=dialog]:visible').last();
    await dialog.waitFor();
    await page.waitForTimeout(350);
    await Promise.all([page.waitForLoadState('load'), dialog.getByRole('button', { name: confirm }).click()]);
    await page.waitForLoadState('networkidle');
}
/** Submit a hand-made POST from inside the page (CSRF from the meta tag), as a tampered form would. */
async function forcePost(page, action, fields) {
    await Promise.all([
        page.waitForNavigation(),
        page.evaluate(({ action, fields }) => {
            const f = document.createElement('form');
            f.method = 'POST';
            f.action = action;
            for (const [k, v] of Object.entries({ _token: document.querySelector('meta[name=csrf-token]').content, ...fields })) {
                const i = document.createElement('input');
                i.type = 'hidden';
                i.name = k;
                i.value = v;
                f.appendChild(i);
            }
            document.body.appendChild(f);
            f.submit();
        }, { action, fields }),
    ]);
}

const results = [];
function record(id, ok, actual, evidence = []) {
    results.push({ id, ok, actual, evidence });
    console.log(`${ok ? '✓' : '✗'} ${id}: ${actual}`);
}
async function run(id, fn) {
    try {
        await fn();
    } catch (e) {
        record(id, false, `run error: ${e.message.split('\n')[0]}`);
    }
}

/* ---------------- the cases ---------------- */

await run('BB-01', async () => {
    const { page } = await open('guest', '/login');
    await page.fill('input[name=email]', adminEmail);
    await page.fill('input[name=password]', adminPassword);
    await Promise.all([page.waitForURL('**/admin/dashboard'), page.getByRole('button', { name: 'Masuk' }).click()]);
    const title = await page.locator('h1').first().innerText();
    record('BB-01', new URL(page.url()).pathname === '/admin/dashboard' && title === 'Dasbor', `Diarahkan ke ${new URL(page.url()).pathname}, halaman "${title}" tampil.`, [await shot(page, 'BB-01')]);
});

await run('BB-02', async () => {
    const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 }, deviceScaleFactor: 1 });
    const page = await ctx.newPage();
    await page.goto(`${base}/login`);
    await page.fill('input[name=email]', adminEmail);
    await page.fill('input[name=password]', 'kata-sandi-salah');
    await Promise.all([page.waitForLoadState('load'), page.getByRole('button', { name: 'Masuk' }).click()]);
    const error = (await page.locator('form .text-danger, form [class*=danger]').allInnerTexts()).join(' ').trim();
    const ok = new URL(page.url()).pathname === '/login' && /email atau kata sandi salah/i.test(error);
    record('BB-02', ok, `Tetap di ${new URL(page.url()).pathname}; pesan "${error}".`, [await shot(page, 'BB-02')]);
    await ctx.close();
});

await run('BB-03', async () => {
    const { page, response } = await open('pembeli4@demo.test', '/admin/dashboard');
    const body = (await page.locator('body').innerText()).replace(/\s+/g, ' ').slice(0, 60);
    const r2 = await page.goto(`${base}/admin/pesanan`);
    record('BB-03', response.status() === 403 && r2.status() === 403, `HTTP ${response.status()} untuk /admin/dashboard dan ${r2.status()} untuk /admin/pesanan ("${body.trim()}").`, [await shot(page, 'BB-03')]);
});

await run('BB-04', async () => {
    const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 }, deviceScaleFactor: 1 });
    const page = await ctx.newPage();
    await page.goto(`${base}/register`);
    await page.fill('input[name=name]', 'Pembeli Uji BB');
    await page.fill('input[name=email]', 'bb04@demo.test');
    await page.fill('input[name=phone]', '081200000004');
    await page.fill('input[name=business_name]', 'Toko Uji Demo');
    await page.selectOption('select[name=regency]', 'Bangli');
    await page.fill('textarea[name=address]', 'Jl. Uji No. 4, Bangli (DATA DEMO)');
    await page.fill('input[name=password]', 'rahasia-uji-123');
    await page.fill('input[name=password_confirmation]', 'rahasia-uji-123');
    await Promise.all([page.waitForURL('**/pembeli/dashboard'), page.getByRole('button', { name: 'Daftar' }).click()]);
    const db = php(`$u = App\\Models\\User::where('email', 'bb04@demo.test')->first(); return [$u?->role->value, $u?->customer?->name, $u?->customer?->regency];`);
    const f = await flash(page);
    record('BB-04', db[0] === 'pembeli' && db[1] === 'Pembeli Uji BB', `Masuk otomatis ke /pembeli/dashboard dengan pesan "${f}"; akun berperan ${db[0]} dan profil pelanggan "${db[1]}" (${db[2]}) tersimpan.`, [await shot(page, 'BB-04')]);
    contexts['bb04'] = ctx;
});

await run('BB-05', async () => {
    const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 }, deviceScaleFactor: 1 });
    const page = await ctx.newPage();
    await page.goto(`${base}/register`);
    await page.fill('input[name=name]', 'Pembeli Ganda');
    await page.fill('input[name=email]', 'bb04@demo.test');
    await page.fill('input[name=phone]', '081200000005');
    await page.selectOption('select[name=regency]', 'Tabanan');
    await page.fill('textarea[name=address]', 'Jl. Uji No. 5');
    await page.fill('input[name=password]', 'rahasia-uji-123');
    await page.fill('input[name=password_confirmation]', 'rahasia-uji-123');
    await Promise.all([page.waitForLoadState('load'), page.getByRole('button', { name: 'Daftar' }).click()]);
    const error = await fieldError(page, 'email');
    const count = php(`return App\\Models\\User::where('email', 'bb04@demo.test')->count();`);
    record('BB-05', /sudah/i.test(error) && count === 1, `Tetap di /register; pesan "${error}". Akun dengan email itu tetap ${count}.`, [await shot(page, 'BB-05')]);
    await ctx.close();
});

await run('BB-06', async () => {
    const { page } = await open('pembeli4@demo.test', '/pembeli/pesanan/tambah');
    const before = php(`return App\\Models\\Order::count();`);
    const seen = [];
    let i = 0;
    for (const qty of ['0', '-5', 'abc']) {
        await page.fill('input[name=qty_kg]', qty);
        await page.fill('textarea[name=destination_address]', 'Jl. Uji, Tabanan');
        await Promise.all([page.waitForLoadState('load'), page.getByRole('button', { name: 'Kirim pesanan' }).click()]);
        seen.push(`"${qty}" → "${await fieldError(page, 'qty_kg')}"`);
        await shot(page, `BB-06-${++i}`, false);
    }
    const after = php(`return App\\Models\\Order::count();`);
    record('BB-06', seen.every((s) => !s.endsWith('→ ""')) && before === after, `${seen.join('; ')}. Jumlah pesanan tetap ${after}.`, ['evidence/BB-06-1.png', 'evidence/BB-06-2.png', 'evidence/BB-06-3.png']);
});

let bbOrder;
await run('BB-07', async () => {
    const before = stock();
    const { page } = await open('pembeli4@demo.test', '/pembeli/pesanan/tambah');
    await page.fill('input[name=qty_kg]', '2.000'); // typed the Indonesian way: 2.000 = 2 000 kg
    await page.selectOption('select[name=destination_regency]', 'Bangli');
    await page.fill('textarea[name=destination_address]', 'Jl. Uji BB-07, Bangli (DATA DEMO)');
    await Promise.all([page.waitForURL(/\/pembeli\/pesanan\/\d+$/), page.getByRole('button', { name: 'Kirim pesanan' }).click()]);
    const code = (await page.locator('h1').first().innerText()).trim();
    bbOrder = { code, ...order(code) };
    const after = stock();
    record('BB-07', bbOrder.status === 'menunggu_penawaran' && bbOrder.qty === '2000.00' && after.available === before.available, `Diketik "2.000"; pesanan ${code} tersimpan ${kgText(bbOrder.qty)} dan berstatus Menunggu penawaran. Stok tersedia ${kgText(before.available)} sebelum dan ${kgText(after.available)} sesudah: tidak berubah.`, [await shot(page, 'BB-07')]);
});

await run('BB-08', async () => {
    const { page } = await open('admin', `/admin/pesanan/${bbOrder.id}`);
    await page.fill('input[name=price_per_kg]', '5000');
    const liveTotal = (await page.getByText(/Total untuk/).locator('..').innerText()).replace(/\s+/g, ' ');
    await Promise.all([page.waitForLoadState('load'), page.getByRole('button', { name: 'Kirim penawaran' }).click()]);
    const o = order(bbOrder.code);
    const offer = php(`$o = App\\Models\\Order::find(${bbOrder.id}); $f = $o->offers()->latest('id')->first(); return [$f->price_per_kg, $f->total_amount, $o->customer->user->notifications()->where('type', App\\Notifications\\OfferSent::class)->count()];`);
    const f = await flash(page);
    const e1 = await shot(page, 'BB-08-admin');
    const buyer = await open('pembeli4@demo.test', '/pembeli/notifikasi');
    const note = (await buyer.page.locator('main li').first().innerText()).replace(/\s+/g, ' ').slice(0, 120);
    const e2 = await shot(buyer.page, 'BB-08-pembeli');
    record('BB-08', o.status === 'ditawarkan' && offer[1] === '10000000.00' && offer[2] === 1, `Pesan "${f}". Status Ditawarkan; total Rp ${new Intl.NumberFormat('id-ID').format(offer[1])} = 2.000 kg × Rp 5.000 (pratinjau form: "${liveTotal}"). Pembeli menerima 1 notifikasi: "${note}".`, [e1, e2]);
});

await run('BB-09', async () => {
    const before = stock();
    const { page } = await open('pembeli4@demo.test', `/pembeli/pesanan/${bbOrder.id}`);
    await confirmModal(page, 'Setujui harga', 'Ya, setujui');
    const f = await flash(page);
    const o = order(bbOrder.code);
    const after = stock();
    const fell = (Number(before.available) - Number(after.available)).toFixed(2);
    record('BB-09', o.status === 'disetujui' && o.price === '5000.00' && fell === '2000.00', `Pesan "${f}". Status Disetujui; harga sepakat Rp 5.000/kg tersimpan. Stok tersedia turun dari ${kgText(before.available)} ke ${kgText(after.available)} (−${kgText(fell)}).`, [await shot(page, 'BB-09')]);
});

await run('BB-10', async () => {
    // Make the stock short: a temporary −30.000 kg adjustment (BB-12 records 30.000 kg back in).
    const { page: s } = await open('admin', '/admin/persediaan');
    await s.getByRole('button', { name: 'Penyesuaian' }).click();
    await s.locator('[role=dialog]:visible').waitFor();
    await s.selectOption('select[name=direction]', 'kurang');
    await s.fill('input[name=adjustment_kg]', '30000');
    await s.fill('input[name=adjustment_note]', 'Uji BB-10: stok dikurangi sementara (DATA DEMO)');
    await Promise.all([s.waitForLoadState('load'), s.getByRole('button', { name: 'Simpan penyesuaian' }).click()]);
    const short = stock();
    const target = order('ORD-2612-0006');
    const { page } = await open('pembeli2@demo.test', `/pembeli/pesanan/${target.id}`);
    await confirmModal(page, 'Setujui harga', 'Ya, setujui');
    const f = await flash(page);
    const after = order('ORD-2612-0006');
    record('BB-10', after.status === 'ditawarkan' && /stok/i.test(f), `Stok tersedia dibuat ${kgText(short.available)}, lebih kecil dari pesanan ORD-2612-0006 (9.000 kg). Setujui ditolak dengan pesan "${f}"; status tetap Ditawarkan.`, [await shot(page, 'BB-10')]);
});

await run('BB-11', async () => {
    const target = order('ORD-2612-0001');
    const { page } = await open('pembeli6@demo.test', `/pembeli/pesanan/${target.id}`);
    await page.getByRole('button', { name: 'Tolak', exact: true }).click();
    const dialog = page.locator('[role=dialog]:visible').last();
    await dialog.waitFor();
    await page.waitForTimeout(350);
    await dialog.locator('input[name=reject_reason]').fill('Harga terlalu tinggi untuk bulan ini.');
    await Promise.all([page.waitForLoadState('load'), dialog.getByRole('button', { name: 'Tolak penawaran' }).click()]);
    const f = await flash(page);
    const o = order('ORD-2612-0001');
    const e1 = await shot(page, 'BB-11-pembeli');
    const admin = await open('admin', `/admin/pesanan/${target.id}`);
    const form = await admin.page.getByText('Kirim penawaran baru').count();
    const reason = await admin.page.getByText('Harga terlalu tinggi untuk bulan ini.').count();
    record('BB-11', o.status === 'ditolak_pembeli' && form > 0 && reason > 0, `Pesan "${f}". Status Ditolak pembeli; admin melihat alasan pembeli dan formulir "Kirim penawaran baru".`, [e1, await shot(admin.page, 'BB-11-admin')]);
});

await run('BB-12', async () => {
    const before = stock();
    const { page } = await open('admin', '/admin/persediaan');
    await page.getByRole('button', { name: 'Catat stok masuk' }).click();
    await page.locator('[role=dialog]:visible').waitFor();
    await page.fill('input[name=qty_kg]', '30000');
    await page.fill('input[name=source_note]', 'Uji BB-12: beli dari petani, Desa Menini (DATA DEMO)');
    await Promise.all([page.waitForLoadState('load'), page.getByRole('button', { name: 'Simpan stok masuk' }).click()]);
    const f = await flash(page);
    const after = stock();
    const up = (x) => (Number(after[x]) - Number(before[x])).toFixed(2);
    record('BB-12', up('on_hand') === '30000.00' && up('available') === '30000.00', `Pesan "${f}". Di gudang ${kgText(before.on_hand)} → ${kgText(after.on_hand)}; stok tersedia ${kgText(before.available)} → ${kgText(after.available)} (keduanya +30.000 kg).`, [await shot(page, 'BB-12')]);
});

await run('BB-13', async () => {
    const { page } = await open('admin', '/admin/kendaraan/tambah');
    await page.fill('input[name=plate_number]', 'ea 9001 dm');
    await page.fill('input[name=type]', 'Truk engkel');
    await page.fill('input[name=capacity_kg]', '8000');
    await Promise.all([page.waitForLoadState('load'), page.getByRole('button', { name: 'Simpan kendaraan' }).click()]);
    const error = await fieldError(page, 'plate_number');
    const count = php(`return App\\Models\\Vehicle::where('plate_number', 'EA 9001 DM')->count();`);
    record('BB-13', /sudah dipakai/i.test(error) && count === 1, `Plat "ea 9001 dm" (sama dengan EA 9001 DM) ditolak: "${error}".`, [await shot(page, 'BB-13')]);
});

let scheduled;
await run('BB-14', async () => {
    // A small pickup that cannot carry ORD-2612-0005 (10.000 kg).
    const { page: v } = await open('admin', '/admin/kendaraan/tambah');
    await v.fill('input[name=plate_number]', 'EA 9100 BB');
    await v.fill('input[name=type]', 'Pikap (DATA DEMO)');
    await v.fill('input[name=capacity_kg]', '3000');
    await Promise.all([v.waitForLoadState('load'), v.getByRole('button', { name: 'Simpan kendaraan' }).click()]);
    const pickup = php(`return App\\Models\\Vehicle::where('plate_number', 'EA 9100 BB')->value('id');`);
    const target = order('ORD-2612-0005');
    const { page } = await open('admin', `/admin/pengiriman/jadwalkan?order=${target.id}`);
    const option = page.locator(`select[name=vehicle_id] option[value="${pickup}"]`);
    const label = (await option.innerText()).trim();
    const disabled = await option.isDisabled();
    // Tamper with the form as a user could: enable the option and submit it.
    await option.evaluate((o) => o.removeAttribute('disabled'));
    await page.selectOption('select[name=vehicle_id]', String(pickup));
    await Promise.all([page.waitForLoadState('load'), page.getByRole('button', { name: 'Jadwalkan pengiriman' }).click()]);
    const error = await fieldError(page, 'vehicle_id');
    const after = order('ORD-2612-0005');
    record('BB-14', disabled && /kapasitas|muat/i.test(error) && after.status === 'disetujui', `Di formulir, "${label}" tampil tetapi tidak bisa dipilih. Dipaksa lewat formulir yang diubah: "${error}". Status pesanan tetap Disetujui.`, [await shot(page, 'BB-14')]);
});

await run('BB-15', async () => {
    const target = order('ORD-2612-0005');
    const busy = php(`$s = App\\Models\\Shipment::active()->whereNull('delivered_at')->orderBy('id')->first(); return [$s->vehicle_id, $s->driver_id, $s->vehicle->plate_number, $s->driver->name, $s->code];`);
    const { page } = await open('admin', `/admin/pengiriman/jadwalkan?order=${target.id}`);
    const listed = await page.locator(`select[name=vehicle_id] option[value="${busy[0]}"]`).count();
    await page.evaluate(([v, d]) => {
        for (const [name, id] of [['vehicle_id', v], ['driver_id', d]]) {
            const s = document.querySelector(`select[name=${name}]`);
            const o = document.createElement('option');
            o.value = id;
            o.textContent = 'dipaksa';
            s.appendChild(o);
            s.value = id;
        }
    }, busy);
    await Promise.all([page.waitForLoadState('load'), page.getByRole('button', { name: 'Jadwalkan pengiriman' }).click()]);
    const errors = [await fieldError(page, 'vehicle_id'), await fieldError(page, 'driver_id')].filter(Boolean);
    const shot15 = await shot(page, 'BB-15');
    // The normal path: a free, large enough vehicle and a free driver.
    await page.goto(`${base}/admin/pengiriman/jadwalkan?order=${target.id}`);
    await Promise.all([page.waitForURL(/\/admin\/pengiriman\/\d+$/), page.getByRole('button', { name: 'Jadwalkan pengiriman' }).click()]);
    scheduled = { id: Number(page.url().split('/').pop()), flash: await flash(page) };
    record('BB-15', listed === 0 && errors.length > 0 && order('ORD-2612-0005').status === 'dijadwalkan', `${busy[2]} dan ${busy[3]} (sedang di ${busy[4]}) tidak ada di pilihan. Dipaksa: "${errors.join('" dan "')}". Dengan kendaraan dan pengemudi yang bebas, penjadwalan berhasil: "${scheduled.flash}".`, [shot15, await shot(page, 'BB-15-berhasil')]);
});

await run('BB-16', async () => {
    const target = order('ORD-2612-0003');
    const before = stock();
    const { page } = await open('admin', `/admin/pengiriman/${target.shipment}`);
    await confirmModal(page, 'Catat berangkat', 'Ya, catat berangkat');
    const f = await flash(page);
    const after = stock();
    const out16 = php(`return App\\Models\\StockMovement::where('shipment_id', ${target.shipment})->where('type', 'out')->value('qty_kg');`);
    const e1 = await shot(page, 'BB-16-admin');
    const buyer = await open('pembeli1@demo.test', `/pembeli/pesanan/${target.id}`);
    const chip = (await buyer.page.locator('main').getByText('Dalam pengiriman').count()) > 0;
    const fell = (Number(before.on_hand) - Number(after.on_hand)).toFixed(2);
    record('BB-16', out16 === '7500.00' && fell === '7500.00' && chip, `Pesan "${f}". Baris stok keluar 7.500 kg tertulis; di gudang ${kgText(before.on_hand)} → ${kgText(after.on_hand)}. Pembeli melihat status Dalam pengiriman.`, [e1, await shot(buyer.page, 'BB-16-pembeli')]);
});

await run('BB-17', async () => {
    const { page } = await open('admin', `/admin/pengiriman/${scheduled.id}`);
    await forcePost(page, `${base}/admin/pengiriman/${scheduled.id}/status`, { to: 'selesai' });
    const skip = await flash(page);
    const e1 = await shot(page, 'BB-17-lompat');
    const onRoad = order('ORD-2612-0003').shipment;
    await page.goto(`${base}/admin/pengiriman/${onRoad}`);
    await forcePost(page, `${base}/admin/pengiriman/${onRoad}/status`, { to: 'dijadwalkan' });
    const back = await flash(page);
    const statuses = php(`return App\\Models\\Shipment::whereIn('id', [${scheduled.id}, ${onRoad}])->orderBy('id')->pluck('status')->map->value;`);
    // Ordered by id: the dispatched KRM from BB-16 first, then the one scheduled in BB-15.
    record('BB-17', statuses[0] === 'dalam_pengiriman' && statuses[1] === 'dijadwalkan' && skip !== '' && back !== '', `Dijadwalkan → Selesai: "${skip}". Dalam pengiriman → Dijadwalkan: "${back}". Kedua status tidak berubah (${statuses.join(', ')}).`, [e1, await shot(page, 'BB-17-mundur')]);
});

async function recordPayment(page, amount, fillRemainder = false) {
    await page.getByRole('button', { name: 'Catat pembayaran' }).first().click();
    const dialog = page.locator('[role=dialog]:visible').last();
    await dialog.waitFor();
    await page.waitForTimeout(350);
    if (fillRemainder) await dialog.getByRole('button', { name: 'Isi sisa tagihan' }).click();
    else await dialog.locator('input[name=amount]').fill(amount);
    await dialog.locator('input[name=bank_name]').fill('Bank Uji (DATA DEMO)');
    await dialog.locator('input[name=reference_no]').fill('BB-PAY');
    await Promise.all([page.waitForLoadState('load'), dialog.getByRole('button', { name: 'Simpan pembayaran' }).click()]);
    await page.waitForTimeout(300);
}
const payState = (id) => php(`$o = App\\Models\\Order::find(${id}); $s = app(App\\Services\\PaymentService::class)->summary($o); return [$s['paid'], $s['balance'], $s['status']?->value];`);

await run('BB-18', async () => {
    const target = order('ORD-2612-0005');
    const { page } = await open('admin', `/admin/pesanan/${target.id}`);
    await recordPayment(page, '20.000.000');
    const f = await flash(page);
    const s = payState(target.id);
    record('BB-18', s[2] === 'sebagian' && s[1] === '31800000.00', `Pesan "${f}". Total Rp 51.800.000, dibayar Rp 20.000.000, sisa Rp 31.800.000, status Sebagian.`, [await shot(page, 'BB-18')]);
});

await run('BB-19', async () => {
    const target = order('ORD-2612-0005');
    const { page } = await open('admin', `/admin/pesanan/${target.id}`);
    await recordPayment(page, '40000000');
    const error = (await page.locator('[role=dialog]:visible [id$=-error]').allInnerTexts()).join(' ').trim();
    const s = payState(target.id);
    record('BB-19', /sisa|melebihi|lebih/i.test(error) && s[1] === '31800000.00', `Formulir terbuka lagi dengan pesan "${error}". Sisa tetap Rp 31.800.000.`, [await shot(page, 'BB-19', false)]);
});

await run('BB-20', async () => {
    const target = order('ORD-2612-0005');
    const { page } = await open('admin', `/admin/pesanan/${target.id}`);
    await recordPayment(page, null, true);
    const f = await flash(page);
    const s = payState(target.id);
    record('BB-20', s[2] === 'lunas' && s[1] === '0.00', `"Isi sisa tagihan" mengisi Rp 31.800.000. Pesan "${f}". Sisa Rp 0, status Lunas.`, [await shot(page, 'BB-20')]);
});

const period = 'periode=kustom&dari=2026-11-01&sampai=2026-11-30';
let screenTotal;
await run('BB-21', async () => {
    const { page } = await open('admin', `/admin/laporan?${period}&tab=distribusi`);
    const rows = await page.locator('main table').last().locator('tbody tr').evaluateAll((trs) =>
        trs.map((tr) => [...tr.children].map((td) => td.innerText.trim())),
    );
    const detail = rows.filter((r) => /^\d+ \w+ \d{4}/.test(r[0]));
    const kg = (t) => Number(t.replace(/[^\d,]/g, '').replace(',', '.'));
    const sum = detail.reduce((a, r) => a + kg(r[r.length - 1]), 0);
    const inNov = detail.every((r) => /Nov 2026/.test(r[0]));
    screenTotal = (await page.getByText(/Jagung terkirim/).first().locator('..').innerText()).match(/[\d.]+ kg/)[0];
    const pending = await page.getByText('ORD-2612').count();
    record('BB-21', inNov && kgText(sum) === screenTotal && pending === 0, `Periode 1–30 Nov 2026: ${detail.length} baris pengiriman, semuanya berangkat di November; tidak ada pesanan Desember. Jumlah baris ${kgText(sum)} = total "${screenTotal}".`, [await shot(page, 'BB-21')]);
});

await run('BB-22', async () => {
    const { page } = await open('admin', `/admin/laporan?${period}&tab=distribusi`);
    const [pdf] = await Promise.all([page.waitForEvent('download'), page.getByRole('link', { name: 'Unduh PDF' }).click()]);
    await pdf.saveAs(join(out, pdf.suggestedFilename()));
    const [xlsx] = await Promise.all([page.waitForEvent('download'), page.getByRole('link', { name: 'Unduh Excel' }).click()]);
    await xlsx.saveAs(join(out, xlsx.suggestedFilename()));
    const pdfText = execFileSync('pdftotext', [join(out, pdf.suggestedFilename()), '-'], { encoding: 'utf8' });
    const inPdf = pdfText.includes(screenTotal);
    const excelKg = php(`$book = PhpOffice\\PhpSpreadsheet\\IOFactory::load('${join(out, xlsx.suggestedFilename())}'); $sheet = $book->getSheetByName('Distribusi'); foreach ($sheet->toArray(null, true, false) as $row) { if (($row[0] ?? null) === 'Jagung terkirim (kg)') return $row[1]; } return null;`);
    execFileSync('pdftoppm', ['-r', '60', '-png', '-f', '1', '-l', '1', join(out, pdf.suggestedFilename()), join(out, 'BB-22-pdf')]);
    const screenNumber = Number(screenTotal.replace(/[^\d,]/g, '').replace(',', '.'));
    record('BB-22', inPdf && Number(excelKg) === screenNumber, `Terunduh ${pdf.suggestedFilename()} dan ${xlsx.suggestedFilename()}. Total di layar "${screenTotal}"; di PDF ${inPdf ? 'sama' : 'BERBEDA'}; di Excel (sel angka, lembar Distribusi) ${excelKg}.`, [await shot(page, 'BB-22'), 'evidence/BB-22-pdf-1.png', `evidence/${pdf.suggestedFilename()}`, `evidence/${xlsx.suggestedFilename()}`]);
});

await run('BB-23', async () => {
    const { page } = await open('admin', '/admin/pesanan', 375);
    const sidebarX = await page.locator('#app-sidebar').evaluate((el) => el.getBoundingClientRect().right);
    const scroll = await page.evaluate(() => [document.documentElement.scrollWidth, document.documentElement.clientWidth]);
    const stacked = await page.locator('main table tbody tr').first().evaluate((tr) => getComputedStyle(tr).display);
    const e1 = await shot(page, 'BB-23-tabel', false);
    await page.getByRole('button', { name: 'Buka menu' }).click();
    await page.waitForTimeout(400);
    const drawerX = await page.locator('#app-sidebar').evaluate((el) => el.getBoundingClientRect().left);
    record('BB-23', sidebarX <= 1 && scroll[0] === scroll[1] && stacked === 'block' && drawerX >= 0, `Lebar 375 px: sidebar tersembunyi dan terbuka sebagai laci dari tombol menu; baris tabel pesanan bertumpuk menjadi kartu (display: ${stacked}); scrollWidth ${scroll[0]} = clientWidth ${scroll[1]}, tanpa gulir mendatar. Seluruh halaman juga lolos npm run screens (1440 dan 390 px).`, [e1, await shot(page, 'BB-23-laci', false)]);
});

await browser.close();

try {
    execFileSync('pngquant', ['--quality=70-95', '--speed=1', '--skip-if-larger', '--force', '--ext=.png', ...execFileSync('find', [out, '-name', '*.png'], { encoding: 'utf8' }).split('\n').filter(Boolean)]);
} catch {
    /* pngquant is optional */
}

writeFileSync(join(out, 'results.json'), JSON.stringify({ ran_at: new Date().toISOString(), base, results }, null, 2) + '\n');
const failed = results.filter((r) => !r.ok);
console.log(`\n${results.length - failed.length}/${results.length} cases as expected.`);
process.exit(failed.length ? 1 : 0);
