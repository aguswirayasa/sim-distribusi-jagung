# Roadmap: milestones and agent tasks

How to work a task is in [`CLAUDE.md`](../CLAUDE.md). The feature IDs (A-xx, B-xx), the business rules (R1–R8 = PLAN §3.3 items 1–8) and the test IDs (BB-xx) refer to [`PLAN.md`](PLAN.md).

**Parallel work.** Inside each milestone, tasks in different **lanes** touch different files and can run at the same time. A task starts only when everything in its *Depends on* is `done`.

## Status

| Milestone | Tag | Target | Tasks |
|---|---|---|---|
| M0 Foundation | `v0.1.0` | Sat 5 – Sun 6 Dec | T0.1 `done` · T0.2 `done` · T0.3 `done` · T0.4 `done` · T0.5 `done` |
| M1 Domain model | — | Mon 7 Dec | T1.1 `done` · T1.2 `done` · T1.3 `done` · T1.4 `done` |
| M2 Master data & stock | `v0.2.0` | Tue 8 – Wed 9 Dec | T2.1 `done` · T2.2 `done` · T2.3 `done` · T2.4 `done` · T2.5 `done` · T2.6 `done` |
| M3 Orders & price offers | `v0.3.0` | Thu 10 – Sat 12 Dec | T3.1 `done` · T3.2 `done` · T3.3 `done` · T3.4 `done` · T3.5 `done` · T3.6 `done` |
| M4 Shipments & payments | `v0.4.0` | Mon 14 – Wed 16 Dec | T4.1 `done` · T4.2 `done` · T4.3 `done` · T4.4 `done` · T4.5 `done` · T4.6 `done` |
| M5 Reports & dashboards | `v0.5.0` | Thu 17 – Fri 18 Dec | T5.0 `done` · T5.1 `done` · T5.2 `done` · T5.3 `done` · T5.4 `done` · T5.5 `done` · T5.6 `done` |
| M6 Hardening | `v1.0.0-rc.1` | Sat 19 – Sun 20 Dec | T6.1 `done` · T6.2 `done` · T6.3 `done` · T6.4 `done` · T6.5 `done` · T6.6 `done` |
| M7 Testing & release | `v1.0.0` | 21 Dec – 14 Jan | T7.0 `todo` · T7.1 `in-progress` · T7.2 `in-progress` · T7.3 `todo` · H7.4 `human` · H7.5 `human` |

Status values: `todo` → `in-progress` → `review` (PR open) → `done` (merged). `human` = done by the student or the owner, not an agent.

```mermaid
flowchart LR
  T01[T0.1 Scaffold] --> T02[T0.2 Locale/helpers] & T03[T0.3 Roles/auth] & T04[T0.4 Layout+components] & T05[T0.5 CI]
  T01 --> T11[T1.1 Enums]
  T11 --> T12[T1.2 Schema+models]
  T03 --> T12
  T12 --> T13[T1.3 StockService] & T14[T1.4 Settings+DemoSeeder]
  T04 & T12 --> M2[M2 lanes: T2.1–T2.6]
  T13 --> T24[T2.4 Stock admin] & T25[T2.5 Stock buyer]
  T13 --> T31[T3.1 OrderWorkflow]
  T31 --> T32[T3.2 Buyer orders] & T33[T3.3 Admin orders/offer]
  T32 --> T34[T3.4 Accept/reject UI]
  T31 --> T41[T4.1 ShipmentService] & T45[T4.5 PaymentService]
  T41 --> T42[T4.2 Admin shipments] --> T43[T4.3 Buyer tracking] & T44[T4.4 Surat jalan]
  T45 --> T46[T4.6 Payment pages]
  T42 & T46 --> T51[T5.1 ReportService] --> T52[T5.2 Report page+PDF] --> T53[T5.3 Excel]
  T51 --> T54[T5.4 Admin dashboard]
  T34 & T43 --> T55[T5.5 Buyer dashboard]
  T52 & T54 & T55 --> M6[M6 Hardening] --> M7[M7 Release]
```

---

## M0 Foundation (`v0.1.0`)

**Goal:** an empty, styled Laravel app where an admin and a buyer can log in and see their own (empty) sidebar.

### T0.1 Scaffold Laravel + Breeze + Tailwind 4 + design tokens
- **Depends on:** none · **Lane:** single (everything else waits on this)
- **Owns:** the whole repo root (first code commit). Keep `docs/`, `README.md` and `CLAUDE.md`.
- **Do:**
  1. Install Laravel 13 into the repo. The folder is not empty, so scaffold elsewhere and copy in.
  2. `breeze:install blade` (with Pest), then `npx @tailwindcss/upgrade` to Tailwind 4 using `@tailwindcss/vite`.
  3. `npm i -D @tailwindcss/forms @fontsource-variable/dm-sans`. Replace `resources/css/app.css` with `docs/design-tokens.css`, fixing the `@source` paths.
  4. Remove `tailwind.config.js` and `postcss.config.js` if the upgrade left them unused.
  5. `.env.example`: `DB_CONNECTION=mysql`, `APP_LOCALE=id`, `APP_TIMEZONE=Asia/Makassar`, `SEED_ADMIN_PASSWORD=`.
  6. `phpunit.xml`: SQLite `:memory:`.
  7. `composer.json` scripts: `test` → `php artisan test`.
  8. Install `laravel/pint`.
- **Acceptance:** `composer test`, `vendor/bin/pint --test` and `npm run build` all pass; Breeze login and register pages render in DM Sans on the `canvas` background; there are no Tailwind 3 artefacts.

### T0.2 Locale, timezone and formatting helpers
- **Depends on:** T0.1 · **Lane:** A
- **Owns:** `app/Support/helpers.php` (autoloaded via composer `files`), `lang/`, `config/app.php`, `tests/Unit/HelpersTest.php`
- **Do:**
  - `composer require laravel-lang/common --dev` and publish `id`.
  - Helpers: `kg($v)` → `12.500 kg`; `ton($v)` → `12,5 ton`; `rupiah($v)` → `Rp 87.500.000`; `tanggal($d)` → `5 Des 2026`; `waktu($d)` → `5 Des 2026, 06.30 WITA`.
- **Acceptance:** validation and auth messages appear in Indonesian; unit tests for every helper, including 0, decimals and null.

### T0.3 Roles, auth redirects and admin seeder
- **Depends on:** T0.1 · **Lane:** B
- **Owns:** the `role` migration on `users`, `app/Enums/Role.php`, `app/Http/Middleware/EnsureRole.php`, `bootstrap/app.php` (middleware alias), `database/seeders/AdminSeeder.php`, the Breeze auth controllers (redirect only), `routes/web.php`, `routes/admin/`, `routes/buyer/`, `tests/Feature/AccessControlTest.php`
- **Do:**
  - Add `role` enum `admin|pembeli` (default `pembeli`) and `role:admin` / `role:pembeli` middleware.
  - Set up `routes/web.php` to auto-require `routes/admin/*.php` (prefix `admin`, name `admin.`, `auth` + `role:admin`) and `routes/buyer/*.php` (prefix `pembeli`, name `buyer.`, `auth` + `role:pembeli`).
  - After login, send admins to `admin.dashboard` and buyers to `buyer.dashboard`. Both are placeholder pages for now.
  - `AdminSeeder` reads `SEED_ADMIN_PASSWORD` and fails loudly if it is empty.
- **Acceptance:** BB-01, BB-02 and BB-03 pass as tests; a registered user gets `pembeli`.

### T0.4 App shell and Blade component kit
- **Depends on:** T0.1 · **Lane:** C
- **Owns:** `resources/views/layouts/`, `resources/views/components/`, `config/navigation.php`, `resources/js/app.js`, `composer require mallardduck/blade-lucide-icons`
- **Do:**
  - Build the layout from DESIGN.md §4: a 232 px sidebar on desktop and an Alpine drawer on mobile, with the brand mark and the user menu.
  - `config/navigation.php`: put **every** admin and buyer menu item from PLAN §5 here, each with route name, label and Lucide icon. An item renders only if `Route::has()`.
  - Components: `button` (primary/secondary/ghost/danger), `input`, `select`, `textarea` (with label and error), `card`, `chip` (takes an enum **or** a label + class), `stat`, `page-head` (title, help, actions slot), `data-table` (mobile-stacking wrapper), `modal` (Alpine confirm), `empty-state`, `flash`, `timeline`.
  - Add a `/_components` gallery page, local env only.
- **Acceptance:** the gallery shows every component; screenshots at 1440 and 390 px; no horizontal scroll at 390 px; keyboard focus ring visible.

### T0.5 CI
- **Depends on:** T0.1 · **Lane:** D
- **Owns:** `.github/workflows/ci.yml`
- **Do:** on push and PR, run PHP 8.3, `composer install`, `pint --test`, `php artisan test`, `npm ci && npm run build`.
- **Acceptance:** the workflow is green on `main`.

---

## M1 Domain model (shared contract)

**Goal:** every table, model, enum and the stock rules exist, so the M2–M5 lanes can run in parallel without adding migrations.

### T1.1 Enums
- **Depends on:** T0.1 · **Lane:** A
- **Owns:** `app/Enums/*` (except `Role`), `tests/Unit/EnumsTest.php`
- **Do:**
  - Create `OrderStatus` (menunggu_penawaran, ditawarkan, ditolak_pembeli, disetujui, dijadwalkan, dalam_pengiriman, selesai, dibatalkan), `OfferStatus`, `ShipmentStatus`, `StockMovementType` and `PaymentStatus`.
  - Each has `label()`, `chip()` (DESIGN §2; `OrderStatus::chipFor(Role)`, because *Ditawarkan* is `chip-attention` for buyers), and `OrderStatus::canTransitionTo()` following PLAN §4.
  - Add a `ShipmentStatus::next()` helper.
- **Acceptance:** a unit test covers every allowed and every forbidden transition.

### T1.2 Migrations, models, factories
- **Depends on:** T1.1, T0.3 · **Lane:** A
- **Owns:** `database/migrations/*`, `app/Models/*`, `database/factories/*`
- **Do:**
  - Build every table in the ERD in PLAN §6, plus `settings` and `notifications`. Use the exact column types; foreign keys use `restrict` on delete. Index status and date columns that reports filter on.
  - Codes `ORD-YYMM-0001` / `KRM-YYMM-0001` come from a `HasCode` trait (unique, per month).
  - Models get relations, casts (enums, decimals as `string`) and these scopes: `Order::forCustomer()`, `Order::allocated()`, `Shipment::active()`.
  - `User::customer()` (hasOne).
  - Factories cover every model, with states per status.
- **Acceptance:** `migrate:fresh` works on MySQL 8 and SQLite; factories build a full order → offer → shipment → payment chain in a test.

### T1.3 StockService
- **Depends on:** T1.2 · **Lane:** A
- **Owns:** `app/Services/StockService.php`, `tests/Feature/StockServiceTest.php`
- **Do:**
  - `onHand()`, `allocated()` and `available()` per R1.
  - `recordIn(qty, date, note, user)` and `recordAdjustment(signedQty, note, user)`; an adjustment may not push on-hand below allocated.
  - `recordOutForShipment(Shipment)`, which is idempotent.
  - `assertAvailable(qty)`, which locks the rows it reads.
- **Acceptance:** tests for BB-07 (submitting doesn't change stock), BB-12, the adjustment guard, and double-dispatch idempotency.

### T1.4 Settings and demo seeder
- **Depends on:** T1.2 · **Lane:** B
- **Owns:** `app/Support/Settings.php`, `database/seeders/DatabaseSeeder.php`, `DemoSeeder.php`
- **Do:**
  - `Settings::get/set` with typed defaults: business profile, `bank_accounts[]`, `regencies` (Bangli, Karangasem, Tabanan), `low_stock_kg`, `offer_valid_days` (2).
  - `DemoSeeder`, local only and safe to re-run: about 6 buyers, 2 vehicles, 2 drivers, stock-in rows, and orders in **every** status, all marked `DATA DEMO`.
- **Acceptance:** `migrate:fresh --seed` gives a database where every screen in later milestones has data to show.

---

## M2 Master data and stock (`v0.2.0`)

All tasks depend on **T0.4 + T1.2** in addition to anything listed. Lanes A–F can run in parallel.

### T2.1 Customers (A-02) and buyer registration
- **Lane:** A · **Owns:** `routes/admin/customers.php`, `Admin/CustomerController`, `resources/views/admin/customers/`, Breeze `RegisteredUserController` + register view, profile view (customer fields), `tests/Feature/CustomerTest.php`
- **Do:**
  - Admin can list (search, paging), create, edit and view customers, and delete only those with no orders. The detail page shows the customer's orders and balance; the balance stays a placeholder until T4.5.
  - Registration also collects phone, business name, regency and address, and creates a `customers` row linked to the user.
  - The buyer edits the same fields on the profile page.
- **Review note (PR #1, #2):** `customers.user_id` and `orders.created_by` are `restrictOnDelete`, so a buyer deleting their account on `/profile` would hit a foreign-key error once registration creates a customer row. Block the delete with a clear Indonesian message when the customer has orders; otherwise delete the customer row and the user in one transaction. Test both cases. (Admins already cannot delete their account, since M0.)
- **Acceptance:** BB-04, BB-05; the delete guard; a buyer cannot reach `/admin/pelanggan`.

### T2.2 Vehicles (A-06)
- **Lane:** B · **Owns:** `routes/admin/vehicles.php`, `Admin/VehicleController`, `resources/views/admin/vehicles/`, `tests/Feature/VehicleTest.php`
- **Do:** CRUD with plate, type, capacity (kg) and an active toggle. Deactivate instead of deleting when the vehicle has shipments.
- **Acceptance:** BB-13; plate stored upper-case and unique.

### T2.3 Drivers (A-07)
- **Lane:** C · **Owns:** `routes/admin/drivers.php`, `Admin/DriverController`, `resources/views/admin/drivers/`, `tests/Feature/DriverTest.php`
- **Do:** the same pattern as T2.2: name, phone, licence no., active.
- **Acceptance:** validation tests; deactivate-instead-of-delete.

### T2.4 Admin stock pages (A-03)
- **Depends on also:** T1.3 · **Lane:** D · **Owns:** `routes/admin/stock.php`, `Admin/StockController`, `resources/views/admin/stock/`, `tests/Feature/StockPageTest.php`
- **Do:**
  - A summary with three stats (on hand / allocated / available) and a low-stock chip.
  - The ledger, filterable by type and date.
  - "Catat stok masuk" and "Penyesuaian" forms in modals.
- **Acceptance:** the numbers match `StockService`; an adjustment below allocated shows a validation error.

### T2.5 Buyer stock page (B-02)
- **Depends on also:** T1.3 · **Lane:** E · **Owns:** `routes/buyer/stock.php`, `Buyer/StockController`, `resources/views/buyer/stock/`
- **Do:** show available kg/ton and "last updated"; **no price anywhere**; a "Buat pesanan" button (the link appears once T3.2 exists).
- **Acceptance:** a test proves the page contains no "Rp"; admin gets 403.

### T2.6 Settings page (A-13)
- **Depends on also:** T1.4 · **Lane:** F · **Owns:** `routes/admin/settings.php`, `Admin/SettingController`, `resources/views/admin/settings/`
- **Do:** edit the business profile, bank accounts (repeatable rows via Alpine), regencies, low-stock threshold and offer validity in days.
- **Acceptance:** values survive a save and reload; the regency list feeds the order form's select.

---

## M3 Orders and price offers (`v0.3.0`): the core flow

### T3.1 OrderWorkflow service
- **Depends on:** T1.3 · **Lane:** A (do this first; the others build on it) · **Owns:** `app/Services/OrderWorkflow.php`, `app/Events/*` for orders, `tests/Feature/OrderWorkflowTest.php`
- **Do:** implement `submit`, `sendOffer` (supersedes any open offer, R2), `accept` (R3: transaction + lock + re-check stock; saves `agreed_price_per_kg`, `total_amount`, `approved_at`), `reject(reason)`, `cancelByBuyer` (before acceptance only), `cancelByAdmin` (before dispatch; frees the allocation) and `expireOffers()`. Fire domain events for T3.5.
- **Review note (PR #2):** `HasCode` can collide on the first order code of a month when two orders are submitted at the same moment (there is no row to lock yet). `submit()` should retry once when it hits a unique violation on `orders.code`.
- **Acceptance:** BB-07, BB-08, BB-09, BB-10, BB-11; every forbidden transition throws a domain exception, which is shown to the user as a flash message.

### T3.2 Buyer orders (B-03, B-04, B-09)
- **Depends on:** T3.1 · **Lane:** B · **Owns:** `routes/buyer/orders.php`, `Buyer/OrderController`, `resources/views/buyer/orders/` (index, create, show **without** the offer card), `OrderPolicy`
- **Do:**
  - Create form: qty kg, regency select, address (pre-filled from the profile), requested date, notes.
  - List with status tabs (PLAN B-04).
  - Detail page: an order summary with slots for the offer card, timeline and payments.
  - A cancel button while cancelling is still allowed.
- **Acceptance:** BB-06; a buyer gets 404 or 403 on another customer's order.

### T3.3 Admin orders and offers (A-04, A-05)
- **Depends on:** T3.1 · **Lane:** C · **Owns:** `routes/admin/orders.php`, `Admin/OrderController`, `Admin/PriceOfferController`, `resources/views/admin/orders/`
- **Do:**
  - List: filters (status, regency, customer, date), with the "Perlu penawaran" count shown first.
  - Detail: order info, available stock beside the order qty, an offer form (price/kg with a live Alpine total, valid-until defaulting from settings, note), offer history, and reject/cancel with a confirm modal.
  - A "Jadwalkan" button that appears once T4.2 exists.
- **Acceptance:** the admin side of BB-08; an offer can't be sent in a status that doesn't allow it.

### T3.4 Buyer offer response (B-05)
- **Depends on:** T3.2 · **Lane:** B (after T3.2) · **Owns:** `Buyer/OfferResponseController`, `routes/buyer/offers.php`, `resources/views/buyer/orders/partials/offer-card.blade.php`
- **Do:** build the offer card exactly as in `docs/preview` (chip "Perlu respons Anda", qty, price/kg, total, valid until), with Setujui (confirm modal) and Tolak (optional reason).
- **Acceptance:** the UI side of BB-09, BB-10 and BB-11; an expired offer shows no buttons.

### T3.5 In-app notifications (B-08)
- **Depends on:** T3.1 · **Lane:** D · **Owns:** `app/Notifications/*`, `app/Listeners/*`, the bell component, `routes/{admin,buyer}/notifications.php`
- **Do:**
  - Database notifications: OfferSent → buyer; OfferAccepted/OfferRejected → admins. Shipment and payment notifications hook in during M4, through the same listeners file pattern.
  - A bell with an unread count in the top bar; a list page; mark as read.
- **Acceptance:** tests that each event notifies the right user and nobody else.

### T3.6 Offer expiry
- **Depends on:** T3.1 · **Lane:** E · **Owns:** `app/Console/Commands/ExpireOffers.php`, `routes/console.php`
- **Do:** an hourly scheduled command calls `OrderWorkflow::expireOffers()`.
- **Acceptance:** a test with `travelTo()`; the order goes back to a state where the admin can offer again.

---

## M4 Shipments and payments (`v0.4.0`)

### T4.1 ShipmentService
- **Depends on:** T3.1, T1.3 · **Lane:** A · **Owns:** `app/Services/ShipmentService.php`, `tests/Feature/ShipmentServiceTest.php`
- **Do:**
  - `schedule(order, vehicle, driver, date)` per R4: qty ≤ capacity; the vehicle and driver are active and not on an unfinished shipment.
  - `dispatch()` per R5: stock out + `departed_at` + order status in one transaction.
  - `complete()`.
  - Every change writes `shipment_status_logs` and fires an event.
- **Acceptance:** BB-14, BB-15, BB-16, BB-17.

### T4.2 Admin shipment pages (A-08)
- **Depends on:** T4.1, T2.2, T2.3 · **Lane:** A · **Owns:** `routes/admin/shipments.php`, `Admin/ShipmentController`, `Admin/ShipmentStatusController`, `resources/views/admin/shipments/`
- **Do:**
  - Schedule form, opened from the order detail page. Its selects list only vehicles and drivers that are available, and show each vehicle's capacity.
  - List with tabs by status and date.
  - Detail page with the timeline and a "next status" button behind a confirm modal.
- **Review note (PR #2):** a cancelled shipment keeps `status = dijadwalkan` and has `cancelled_at` set. Start every list and count from `Shipment::active()`; show cancelled shipments only on the order's history.
- **Acceptance:** the UI flow from scheduling to *Selesai* passes on a 390 px screenshot.

### T4.3 Buyer delivery tracking (B-06)
- **Depends on:** T4.2 · **Lane:** B · **Owns:** `resources/views/buyer/orders/partials/shipment.blade.php`, shipment notification listeners
- **Do:** a timeline on the buyer's order detail (step times, plate, driver name and phone); notify the buyer when the status changes.
- **Acceptance:** the buyer side of BB-16.

### T4.4 Surat jalan PDF (A-12)
- **Depends on:** T4.2 · **Lane:** C · **Owns:** `composer require barryvdh/laravel-dompdf`, `resources/views/pdf/surat-jalan.blade.php`, a download route in `routes/admin/shipments-pdf.php`
- **Do:** an A4 delivery note with the brand mark, shipment and order codes, customer, destination, qty, vehicle, driver, and signature boxes.
- **Acceptance:** a test that the PDF downloads; a screenshot attached.

### T4.5 PaymentService
- **Depends on:** T3.1 · **Lane:** D · **Owns:** `app/Services/PaymentService.php`, `tests/Feature/PaymentServiceTest.php`
- **Do:**
  - `record(order, amount, date, bank, ref, proof?)`: only for orders with a deal price; total paid ≤ the order total (R7).
  - `paid()`, `balance()`, `status()`; `delete()` allowed only for the latest payment.
- **Acceptance:** BB-18, BB-19, BB-20.

### T4.6 Payment pages (A-09, B-07)
- **Depends on:** T4.5 · **Lane:** D · **Owns:** `routes/admin/payments.php`, `Admin/PaymentController`, `resources/views/admin/payments/`, `resources/views/buyer/orders/partials/payments.blade.php`, the payment notification listener
- **Do:**
  - Admin: an "outstanding balances" list (by customer and order); a record-payment modal with the proof image stored on the `local` disk and served through an authorised route; payment history.
  - Buyer: payments and balance on the order detail, plus the bank accounts from settings.
  - Fill in the T2.1 customer balance placeholder.
- **Acceptance:** a buyer can't open another buyer's proof image.

---

## M5 Reports and dashboards (`v0.5.0`)

### T5.0 MySQL CI job
- **Depends on:** T0.5 · **Lane:** single (do it before T5.1) · **Owns:** `.github/workflows/ci.yml`, `CLAUDE.md` §5, `phpunit.xml` (only if needed), `tests/Feature/SettingsPageTest.php`
- **Why:** production runs MySQL 8, but CI only ran SQLite. The PR #6 review found a test that passes on SQLite and fails on MySQL, and the M1 stock-lock test is skipped on SQLite, so it never ran in CI.
- **Do:**
  - Add a second job, `Pest on MySQL 8`, on the same triggers: a `mysql:8.0` service container with a health check, PHP 8.3 with `pdo_mysql` and `bcmath`, and `php artisan test` with `DB_CONNECTION=mysql`, host `127.0.0.1`, port 3306. The test database and user come from the service env. No Vite build.
  - Job-level env vars override `phpunit.xml`, whose `<env>` entries are not `force`d. Check that the job really runs on MySQL, and that the MySQL-only lock test runs there instead of being skipped.
  - Keep the SQLite job unchanged.
  - Fix `SettingsPageTest` "saves every value…": MySQL JSON columns reorder object keys, so compare without depending on key order. Check that nothing in the app depends on that order either.
  - `CLAUDE.md` §5: both jobs must pass; give the local command for the MySQL run.
- **Acceptance:** both CI jobs are green; the lock test runs (not skipped) in the MySQL job.

### T5.1 ReportService
- **Depends on:** T4.2, T4.6 · **Lane:** A · **Owns:** `app/Services/ReportService.php`, `tests/Feature/ReportServiceTest.php`
- **Do:** for a period `from..to` (by `departed_at` for distribution and by `paid_at` for payments) produce:
  - order summary by status
  - kg distributed (total, by month, by regency, by customer, by vehicle)
  - delivery status counts
  - payments received and the outstanding balance
- **Review note (PR #2):** exclude cancelled shipments (`cancelled_at` not null) from every delivery count and every kg total; use `Shipment::active()`.
- **Acceptance:** BB-21; the totals equal the sum of the detail rows in the test fixtures.

### T5.2 Report page and PDF (A-10)
- **Depends on:** T5.1, T4.4 · **Lane:** A · **Owns:** `routes/admin/reports.php`, `Admin/ReportController`, `resources/views/admin/reports/`, `resources/views/pdf/report.blade.php`
- **Do:** a period filter (presets: this month, last month, custom); tabs for Pesanan / Distribusi / Pembayaran; Export PDF.
- **Acceptance:** the PDF part of BB-22; numbers on screen and in the PDF match.

### T5.3 Excel export (A-11)
- **Depends on:** T5.2 · **Lane:** A · **Owns:** `composer require maatwebsite/excel`, `app/Exports/*`
- **Do:** one sheet per tab, built from the same `ReportService` data.
- **Acceptance:** the Excel part of BB-22.

### T5.4 Admin dashboard (A-01)
- **Depends on:** T5.1 · **Lane:** B · **Owns:** `Admin/DashboardController`, `resources/views/admin/dashboard.blade.php`, `npm i chart.js`, `resources/js/charts.js`
- **Do:** match the layout in `docs/preview/index.html`: available stock as the focal figure, "Perlu tindakan" counts linking to filtered lists, total outstanding, a Chart.js bar chart of kg per month (the last 6 months), and the latest orders.
- **Review note (PR #2):** the "deliveries today" count and any shipment list on the dashboard must ignore cancelled shipments (`Shipment::active()`).
- **Acceptance:** with empty data it shows empty states, not broken charts; the 390 px screenshot passes.

### T5.5 Buyer dashboard
- **Depends on:** T3.4, T4.3, T4.6 · **Lane:** C · **Owns:** `Buyer/DashboardController`, `resources/views/buyer/dashboard.blade.php`
- **Do:** follow DESIGN §4: offers waiting for the buyer, active deliveries, balance + bank account, and the "Buat pesanan" CTA.
- **Acceptance:** the focus is on offers that need a response; screenshots.

### T5.6 Activity log (A-14, Could)
- **Depends on:** M4 done · **Lane:** D · **Owns:** `composer require spatie/laravel-activitylog`, `routes/admin/activity.php`, `resources/views/admin/activity/`
- **Do:** log the service-layer actions (offer, accept, schedule, dispatch, payment); add a filterable list page.
- **Acceptance:** an entry appears for each action in a test. **Skip this task if M5 runs late.**

---

## M6 Hardening (`v1.0.0-rc.1`)

### T6.1 Responsive and accessibility pass
- **Depends on:** M5 · **Owns:** fixes in `resources/views/**` only (including a new `resources/views/components/checkbox.blade.php`), plus `tests/Browser/screens.spec.js` (Playwright)
- **Do:** a script that logs in as each role, visits every page at 1440 and 390 px, saves screenshots to `docs/screens/`, and fails on horizontal scroll or console errors. Fix whatever it finds.
- **Also (review of PR #4):** add an `<x-checkbox name label help>` component that matches the other form components (label, `old()` value, error text, focus ring), with a usage comment and a gallery entry. Replace the hand-written "Aktif" checkboxes on the vehicle and driver forms with it.
- **Acceptance:** BB-23; the script passes.

### T6.2 Landing page
- **Depends on:** T0.4 · **Can run any time after M0** · **Owns:** `resources/views/welcome.blade.php`, the `/` route
- **Do:** follow PLAN §5: business intro, the 4-step "Cara memesan", Login/Daftar. No prices, no fake testimonials.

### T6.3 Access-control sweep
- **Depends on:** M5 · **Owns:** `tests/Feature/AccessControlTest.php`
- **Do:** a data-driven test over **every** named route: a guest is redirected, the wrong role gets 403, and the right role gets 200 or 302. Add a check for buyer-to-buyer data leakage on every `{order}` / `{shipment}` / `{payment}` route.

### T6.4 Copy and empty-state review
- **Depends on:** M5 · **Owns:** view text only
- **Do:** Indonesian spelling and wording consistency (Pesanan, Penawaran, Pengiriman…), sentence case, an empty state with one action on every list, and flash messages after every action.

### T6.5 Black-box test document
- **Depends on:** M5 · **Owns:** `docs/testing/black-box.md`
- **Do:** turn PLAN §11.1 into the BAB IV table (ID, scenario, input, expected, **actual**, result). Fill in "actual" by running each case against `migrate:fresh --seed`, and link the screenshot evidence.

### T6.6 Follow-ups from the PR #7 review
- **Depends on:** M5 · **Owns:** `config/dompdf.php` (published) or the PDF controllers' `setOption` calls, `app/Events/StockRecorded.php`, `app/Events/StockAdjusted.php`, the event dispatch lines in `StockService::recordIn()` / `recordAdjustment()` (no rule changes), `app/Listeners/LogActivity.php`, `tests/Feature/ActivityLogTest.php`
- **Do:**
  - **(a)** Turn on DomPDF font subsetting (`enable_font_subsetting`). Record the report PDF and surat jalan sizes before and after; render page 1 of each to PNG and check both still look right.
  - **(b)** Log stock in and stock adjustments in the activity log: `StockRecorded` / `StockAdjusted` events (`ShouldDispatchAfterCommit`) fired from `StockService::recordIn()` / `recordAdjustment()`, and listener entries in the existing `LogActivity` pattern (`log_name` `persediaan`, a category filter option).
- **Acceptance:** both PDFs are smaller and render correctly; a test shows one activity entry per stock-in and per adjustment, and none when the service refuses the write.

---

## M7 Testing and release (`v1.0.0`)

### T7.0 User-trial kit
- **Depends on:** M6 · **Owns:** `docs/testing/user-trial.md`, `.github/ISSUE_TEMPLATE/temuan-uji-pengguna.md`
- **Do:** turn PLAN §11.3 into a task sheet for the owner and 1–2 buyers (tasks with a success criterion and a time box), an observation table, a short satisfaction questionnaire, and a findings log whose rows become T7.3 issues through the issue template. Prepares H7.4.

### T7.1 Deployment guide and production config
- **Depends on:** M6 · **Owns:** `docs/DEPLOY.md`, `.env.example`, `config/*` production defaults
- **Do:** cover PLAN §12 step by step for a VPS and for cPanel. Include `php artisan schedule:run` in cron for T3.6, `storage:link`, the queue (sync is fine) and HTTPS.

### T7.2 Backup script
- **Depends on:** M6 · **Owns:** `scripts/backup.sh`, a section in `docs/DEPLOY.md`
- **Do:** a daily `mysqldump` with gzip, keeping 14 days, plus a restore how-to.

### T7.3 Fixes from the user trial
- **Depends on:** H7.4 · **Do:** one issue per finding, each with the BB case or the user's comment; fix and re-test.

### H7.4 User evaluation (human)
Task-based trial with the owner and 1–2 buyers (PLAN §11.3); record the findings as issues.

### H7.5 Deploy and hand-over (human)
Deploy, create the real admin, enter opening stock, walk the owner through the app, tag `v1.0.0`.
