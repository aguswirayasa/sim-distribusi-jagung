# CLAUDE.md: SIM Distribusi Jagung (UD Prasetya)

Read this file first, then `docs/ROADMAP.md` (what to build, task by task), `docs/PLAN.md` (why and the business rules) and `docs/DESIGN.md` (how it looks).

## 1. Picking up work

1. Choose a task in `docs/ROADMAP.md` with status `todo` **whose dependencies are all `done`**. Prefer the lowest milestone.
2. Claim it. If GitHub issues exist, assign yourself or comment "claimed" on the task's issue. Otherwise set its status to `in-progress` in the roadmap's status table in your first commit.
3. Branch: `agent/<task-id>-<slug>`, for example `agent/T2.2-kendaraan`.
4. Change **only the files the task lists under "Owns"**, plus new files inside the folders it names. A task may *read* any file.
5. If you need to change a **shared contract**, stop and record it in the task's issue or PR description instead of changing it quietly. Shared contracts are: a migration that has already been merged, an enum, a Blade component in `resources/views/components`, a service's public method, `routes/web.php`, and the layout or nav config.
6. Finish with every check in §5 green. Open a PR titled `T2.2: Kendaraan CRUD`, and in it list the acceptance criteria with a ✅ next to each one.
7. Do not start the next task on the same branch.

## 2. Stack (fixed, do not swap)

PHP 8.3+ · Laravel 13 · MySQL 8 (SQLite in-memory for tests) · Blade + Tailwind CSS 4 + Alpine.js · Breeze (Blade) · Pest. Packages are listed in `docs/PLAN.md` §8.2; add others only if a task says so.

**Never build** (out of scope by the proposal): farmer accounts, live chat, payment gateway, GPS/maps, automatic pricing, route optimisation, Livewire/Inertia/React/Vue.

## 3. Conventions

| Topic | Rule |
|---|---|
| Language | Code, identifiers, comments and commits in **English**. Everything the user sees (labels, messages, validation) in **Indonesian**. |
| Routes | Admin routes go in `routes/admin/<feature>.php` (prefix `/admin`, name `admin.`, middleware `auth, role:admin`). Buyer routes go in `routes/buyer/<feature>.php` (prefix `/pembeli`, name `buyer.`, middleware `auth, role:pembeli`). `routes/web.php` loads these folders automatically, so **do not edit `web.php`**. |
| Navigation | `config/navigation.php` already lists every planned menu item. An item appears once its route name exists (`Route::has`). Do not edit it unless your task says so. |
| Controllers | Keep them thin: validate with a Form Request, call a service, redirect with a flash message. |
| Business rules | Live **only** in `app/Services/*` (`StockService`, `OrderWorkflow`, `ShipmentService`, `PaymentService`, `ReportService`). Each state change happens inside `DB::transaction`. Use `lockForUpdate()` wherever stock is checked. |
| Statuses | PHP backed enums in `app/Enums`, each with `label()` (Indonesian) and `chip()` (CSS class from DESIGN.md §2). Never compare against raw strings in views. |
| Authorisation | Use Policies. A buyer only ever sees their own customer's data, so scope every buyer query by `auth()->user()->customer`. |
| Units | Weight is `decimal(12,2)` in **kg**. Money is `decimal(15,2)` in **rupiah**. Format with the `kg()` / `rupiah()` helpers from T0.2. |
| Derived values | Available stock, payment status and remaining balance are **computed, never stored**. |
| UI | Use the Blade components (`<x-button>`, `<x-card>`, `<x-chip>`, …) and the tokens in `resources/css/app.css`. Do not use raw hex colours or new colour names. Allow at most one primary (lime) button per view. |
| Demo data | Seeders mark rows `DATA DEMO` and use made-up names, phone numbers and plates. |
| Secrets | Passwords come from `.env` (`SEED_ADMIN_PASSWORD`); never commit them. |

## 4. Tests

- Every service method that changes state gets a Pest test covering its success path **and** each rule that should refuse it.
- Every new page gets a feature test showing that a guest is redirected to login, that the wrong role gets 403, and that the right role gets 200.
- Name the black-box ID in the test when the case is listed in PLAN §11 (`it('BB-14 rejects qty above vehicle capacity')`).

## 5. Checks before a PR

```bash
composer test            # php artisan test (Pest), on SQLite in memory
vendor/bin/pint --test
npm run build
```

CI runs the suite twice: on SQLite (job `Pint, Pest and Vite build`) and on **MySQL 8** (job `Pest on MySQL 8`). **Both must pass**, and the MySQL job may not skip any test. Before you push, run the suite on MySQL too. Environment variables override `phpunit.xml`, so point it at an empty MySQL 8 database (the tests wipe it):

```bash
DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=testing \
DB_USERNAME=sim DB_PASSWORD=secret php artisan test
```

No MySQL here? `apt-get install -y mysql-server && service mysql start`, then create the `testing` database and a user with rights on it.

For a UI task, also attach a screenshot at 1440 px and at 390 px wide. There must be no horizontal scroll at 390 px.

In the screenshot pass, open each confirm modal you touched and click its confirm button; a feature test that posts to the route does not prove the button can be clicked.

**Screens sweep (`npm run screens`).** `tests/Browser/screens.spec.js` opens every GET route (read from `php artisan route:list`) as a guest, the admin and each demo buyer, at 1440 and 390 px, and saves the screenshots to `docs/screens/`. It fails on a horizontal scroll, a console or page error, a 4xx/5xx, a confirm button covered by its modal's backdrop (it opens every `<x-modal>` trigger but never confirms), an unlabelled form control, an unnamed button or link, a missing `aria-current`, or a chip below 4.5:1 contrast. Run it on demo data, against any running copy of the app:

```bash
php artisan migrate:fresh --seed          # APP_ENV=local, SEED_ADMIN_PASSWORD set in .env
php artisan serve                         # in another terminal
npm run screens -- http://127.0.0.1:8000  # SCREENS_ONLY=orders limits it to matching route names
```

It uses the preinstalled Playwright (do not `npm install` it) and compresses the PNGs with `pngquant` when that is installed. A UI task runs it before its PR; the sweep never submits a dialog, so still click the confirm button of each modal you touched yourself.
