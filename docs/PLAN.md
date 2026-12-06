# Development plan — Sistem Informasi Manajemen Distribusi Jagung (UD Prasetya)

Source: skripsi proposal *"Rancang Bangun Sistem Informasi Manajemen Distribusi Jagung Berbasis Web pada Usaha Dagang Prasetya"* (I Gede Dika Octa Prasetya, 230030270, ITB STIKOM Bali), BAB I–IV.
Visual reference: the **Cornlight** design system from `aguswirayasa/aplikasi-manajemen-pertanian`.

---

## 1. What the proposal asks for

### 1.1 The business

| | |
|---|---|
| Business | Usaha Dagang Prasetya — owner I Putu Renti Yasa |
| Location | Desa Menini, Kec. Rhee, Kab. Sumbawa, NTB |
| Activity | Buys corn (jagung pipilan kering) from farmers in Sumbawa, then sells and delivers it to buyers in Bali |
| Destinations | Kab. Bangli, Kab. Karangasem, Kab. Tabanan |
| Fleet | The business's own vehicles and drivers |

### 1.2 The problem today

- Orders arrive by **phone or WhatsApp**.
- **Price is negotiated per order**, because the corn price follows the market.
- Orders, payments and deliveries are written in **a paper book and notes on a phone**, kept apart from each other.
- So it is hard to: trace order history, see what each customer still owes, plan delivery schedules, and put together distribution reports. The three records (order, payment, delivery) can also disagree.

### 1.3 Goal (Tujuan, 1.3)

A web system that brings into one place: **taking orders → price offer and agreement → stock → delivery scheduling and tracking → payment records → distribution reports.**

### 1.4 Hard rules from Ruang Lingkup (1.5). The app must follow these.

| # | Rule | What it means in the app |
|---|---|---|
| 2 | Two roles only: **Admin** (owner/manager) and **Pembeli** (buyer) | `users.role` ∈ {`admin`, `pembeli`} |
| 4 | Buyers register and log in themselves | Public sign-up page that creates a buyer |
| 5 | The buyer enters **quantity + delivery destination**. **No fixed price is shown.** Admin offers a price for each order; the buyer accepts or rejects it. The accepted price is saved as the deal price | Order → PriceOffer → accept/reject workflow |
| 6 | Stock: **stock in**, **allocation once the price is agreed**, **stock out when it ships**. A newly submitted order does **not** take stock. Buying from farmers is out of scope | Stock ledger + allocation derived from orders |
| 7 | Admin picks the vehicle, driver, destination and date **by hand** | Shipment form |
| 8 | Delivery status has **exactly 3 values**: *Dijadwalkan → Dalam Pengiriman → Selesai*. Only admin changes it; the buyer can only watch | `ShipmentStatus` enum |
| 9 | Payment is a **bank transfer outside the website**. Admin records it: **full or in parts**, with the **remaining balance** | `payments` table, computed balance |
| 10 | Reports for a chosen period: orders, quantity shipped, customers, destinations, vehicles, delivery status, payments. **No full accounting** | Report page + PDF/Excel export |
| 11 | PHP **Laravel** + **MySQL**, **Blade** + **Tailwind CSS**, works on desktop and phone | Stack below |
| 12 | Designed with DFD, ERD and wireframes | §6, §7 |
| 13 | SDLC **Waterfall**. AI may help write code, but the student checks it | §10 |
| 14 | **Black Box Testing** plus task-based trials with real users | §11 |
| 15 | **Out of scope:** farmer accounts, live chat, payment gateway, GPS tracking, automatic pricing, route optimisation | Do not build these |

---

## 2. Users and roles

| Role | Who | How they get an account | Can do |
|---|---|---|---|
| **Admin** | Owner / manager of UD Prasetya | Created by the seeder (`php artisan db:seed --class=AdminSeeder`), using a password from `.env` | Everything in §3.2 |
| **Pembeli** | Corn buyers in Bali (traders, feed mills, livestock farmers) | Signs up on `/register` (this also creates a `customers` record), or admin adds them | Everything in §3.1, **only for their own data** |
| Guest | Anyone | — | Landing page, login, register |

Authorisation is a `role` column, a `role:admin` / `role:pembeli` route middleware, and **Policies** (for example `OrderPolicy@view`: a buyer may only see orders whose `customer_id` is their own). With only two roles, a permission package is not needed (see §8).

---

## 3. Feature list (MoSCoW)

**M** = Must (named in the proposal) · **S** = Should (makes the Musts work well) · **C** = Could (only if time allows)

### 3.1 Pembeli (buyer)

| ID | Feature | Priority |
|---|---|---|
| B-01 | Register, log in, log out, reset password, edit profile (name, phone, business name, default address) | M |
| B-02 | **Stok tersedia**: see available corn (available kg/ton, last updated). No price shown | M |
| B-03 | **Buat pesanan**: quantity (kg), destination regency (Bangli/Karangasem/Tabanan), full address, preferred delivery date, notes | M |
| B-04 | **Pesanan saya**: list with status tabs (Menunggu penawaran, Perlu respons, Diproses, Dikirim, Selesai, Ditolak/Batal) | M |
| B-05 | Order detail: **accept / reject the price offer** (reject reason is optional), see the deal price and total | M |
| B-06 | Track delivery status (Dijadwalkan / Dalam Pengiriman / Selesai) with a timeline, vehicle plate and driver | M |
| B-07 | See own payments and the remaining balance, plus the business's bank account for transfers | S |
| B-08 | In-app notifications: new offer, delivery status changed, payment recorded | S |
| B-09 | Cancel an order before accepting the offer | S |
| B-10 | Download an invoice (PDF) once the order has a deal price | C |

### 3.2 Admin

| ID | Feature | Priority |
|---|---|---|
| A-01 | **Dashboard**: available stock as the main figure, offers waiting for a reply, orders waiting for an offer, deliveries today and this week, total unpaid balance, a monthly "tons distributed" chart | M |
| A-02 | **Pelanggan** CRUD (with order history and balance per customer) | M |
| A-03 | **Persediaan**: record stock in (date, kg, source note such as "beli dari petani, Desa …"), record stock adjustments, view the stock ledger, see on-hand / allocated / available figures | M |
| A-04 | **Pesanan**: list and filters; detail page; reject an order (for example, not enough stock) | M |
| A-05 | **Penawaran harga**: send an offer (price/kg, auto total, valid until, note). Send a new offer after a rejection; every offer is kept as history | M |
| A-06 | **Kendaraan** CRUD (plate, type, capacity kg, active) | M |
| A-07 | **Pengemudi** CRUD (name, phone, licence no., active) | M |
| A-08 | **Pengiriman**: schedule an approved order (vehicle, driver, date, destination copied from the order). Change status Dijadwalkan → Dalam Pengiriman → Selesai, with the time of each step logged | M |
| A-09 | **Pembayaran**: record a payment (date, amount, bank, reference no., optional proof image). Shows paid / remaining; status Belum bayar / Sebagian / Lunas | M |
| A-10 | **Laporan** by period: orders, kg distributed, by customer, by destination, by vehicle, delivery status, payments. **PDF export** | M |
| A-11 | Excel export of reports | S |
| A-12 | **Surat jalan** (delivery note) PDF per shipment | S |
| A-13 | Settings: business profile, bank account(s) shown to buyers, list of destination regencies | S |
| A-14 | Activity log (who changed what, and when) | S |
| A-15 | Admin enters an order for a customer who still orders by phone/WhatsApp (helps the move away from paper) | C |
| A-16 | Calendar view of deliveries | C |

### 3.3 Business rules to enforce in code

1. **Available stock** = Σ stock in − Σ stock out − Σ qty of orders that are *Disetujui* or *Dijadwalkan* (allocated, not yet shipped).
2. An admin can send an offer only while the order is *Menunggu Penawaran*, or *Ditolak Pembeli* (new offer). At most **one open offer** per order at a time; a new offer replaces (`superseded`) the old one.
3. **Accepting an offer** runs in a DB transaction with `lockForUpdate()`. It re-checks available stock. If there is not enough, the accept fails with a clear message and the admin is notified.
4. A shipment can be created only for an order that is *Disetujui*. **Order qty ≤ vehicle capacity**, and the vehicle and the driver must not already be on a delivery that is not finished *(default: one shipment per order; see open question Q2)*.
5. Moving a shipment to **Dalam Pengiriman** writes the `stock_out` row **in the same transaction**. This is the same pattern Cornlight uses in its Distribution module.
6. Statuses only move forward. You cannot skip a status or go back, except that an admin can cancel before dispatch, which frees the allocation.
7. Payment total for an order cannot exceed the order total. The payment status is **computed**, never typed in.
8. All money is stored as `DECIMAL(15,2)` rupiah and all weights as `DECIMAL(12,2)` **kg**. Show kg, plus tons where the number is large.

---

## 4. Order life cycle (state machine)

```mermaid
stateDiagram-v2
    [*] --> MenungguPenawaran: Pembeli submit
    MenungguPenawaran --> Ditawarkan: Admin kirim penawaran
    MenungguPenawaran --> Dibatalkan: Pembeli batal / Admin tolak
    Ditawarkan --> Disetujui: Pembeli setuju (stok dialokasikan)
    Ditawarkan --> DitolakPembeli: Pembeli tolak
    Ditawarkan --> MenungguPenawaran: Penawaran kedaluwarsa
    Ditawarkan --> Dibatalkan: Pembeli batal sebelum setuju
    DitolakPembeli --> Ditawarkan: Admin kirim penawaran baru
    DitolakPembeli --> Dibatalkan: Admin tutup / Pembeli batal
    Disetujui --> Dijadwalkan: Admin jadwalkan pengiriman
    Dijadwalkan --> DalamPengiriman: Admin catat berangkat (stok keluar)
    DalamPengiriman --> Selesai: Admin catat diterima
    Disetujui --> Dibatalkan: Admin batal (alokasi dilepas)
    Dijadwalkan --> Dibatalkan: Admin batal (alokasi dilepas)
    Selesai --> [*]
    Dibatalkan --> [*]
```

Two edges come from other rules in this plan: an offer that expires returns the order to *Menunggu Penawaran* (Q4, T3.6), and the buyer may cancel any time before accepting (B-09). A new offer is never sent while one is still open (R2).

Payment runs **alongside** this (Belum bayar → Sebagian → Lunas) and does not block delivery, which matches the proposal: payment happens outside the app. Whether delivery should wait for a down payment is open question Q3.

---

## 5. Pages (sitemap and wireframe list)

| Area | Route | Page |
|---|---|---|
| Public | `/` | Landing: business intro, "Cara memesan" in 4 steps, Login/Daftar buttons |
| | `/login`, `/register`, `/forgot-password` | Auth (Breeze) |
| Buyer | `/pembeli/dashboard` | Offers waiting for my reply, active deliveries, my unpaid balance |
| | `/pembeli/stok` | Available stock |
| | `/pembeli/pesanan`, `/pembeli/pesanan/tambah`, `/pembeli/pesanan/{order}` | My orders, new order, detail (offer card with Setuju/Tolak, delivery timeline, payments) |
| | `/profile` | Profile |
| Admin | `/admin/dashboard` | Dashboard |
| | `/admin/pesanan`, `/admin/pesanan/{order}` | Orders, detail (offer form, history, schedule button) |
| | `/admin/persediaan` | Stock summary, ledger, stock in / adjustment |
| | `/admin/pengiriman`, `/admin/pengiriman/{shipment}` | Shipments, detail, status button, surat jalan |
| | `/admin/pembayaran` | Outstanding balances, payment list, record payment |
| | `/admin/pelanggan`, `/admin/kendaraan`, `/admin/pengemudi` | Master data CRUD |
| | `/admin/laporan` | Period filter, report tabs, PDF/Excel export |
| | `/admin/pengaturan` | Business profile, bank accounts, regencies |

Wireframes for BAB III: draw these 8 first, as they carry the core flow: **Login, Admin Dashboard, Admin Order Detail (offer), Stock, Shipment, Payment, Report, Buyer Order Detail (accept/reject + tracking)**. Figma is fine; keep to the layout rules in `DESIGN.md`.

---

## 6. Data model (ERD)

```mermaid
erDiagram
    users ||--o| customers : "has profile (pembeli)"
    customers ||--o{ orders : places
    orders ||--o{ price_offers : "receives"
    orders ||--o| shipments : "delivered by"
    orders ||--o{ payments : "paid by"
    vehicles ||--o{ shipments : uses
    drivers ||--o{ shipments : drives
    shipments ||--o{ shipment_status_logs : "history"
    stock_movements }o--o| shipments : "stock out from"
    users ||--o{ stock_movements : records
    users ||--o{ payments : records

    users {
        bigint id PK
        string name
        string email UK
        string password
        enum role "admin|pembeli"
        timestamp email_verified_at
    }
    customers {
        bigint id PK
        bigint user_id FK "nullable (admin-created)"
        string name
        string business_name
        string phone
        string regency
        text address
        text notes
    }
    orders {
        bigint id PK
        string code UK "ORD-2612-0001"
        bigint customer_id FK
        decimal qty_kg
        string destination_regency
        text destination_address
        date requested_date
        enum status
        decimal agreed_price_per_kg "null until accepted"
        decimal total_amount "null until accepted"
        timestamp approved_at
        text notes
    }
    price_offers {
        bigint id PK
        bigint order_id FK
        decimal price_per_kg
        decimal total_amount
        date valid_until
        enum status "pending|accepted|rejected|superseded|expired"
        text admin_note
        text reject_reason
        timestamp responded_at
        bigint offered_by FK
    }
    stock_movements {
        bigint id PK
        enum type "in|out|adjustment"
        decimal qty_kg "signed for adjustment"
        date moved_at
        string source_note
        bigint shipment_id FK "nullable"
        bigint recorded_by FK
    }
    vehicles {
        bigint id PK
        string plate_number UK
        string type
        decimal capacity_kg
        boolean is_active
    }
    drivers {
        bigint id PK
        string name
        string phone
        string license_number
        boolean is_active
    }
    shipments {
        bigint id PK
        string code UK "KRM-2612-0001"
        bigint order_id FK
        bigint vehicle_id FK
        bigint driver_id FK
        date scheduled_date
        enum status "dijadwalkan|dalam_pengiriman|selesai"
        timestamp departed_at
        timestamp delivered_at
        text notes
    }
    shipment_status_logs {
        bigint id PK
        bigint shipment_id FK
        enum status
        bigint changed_by FK
        timestamp changed_at
        text note
    }
    payments {
        bigint id PK
        bigint order_id FK
        date paid_at
        decimal amount
        string bank_name
        string reference_no
        string proof_path "nullable"
        text notes
        bigint recorded_by FK
    }
```

Supporting tables: `settings` (key/value: business profile, bank accounts, list of regencies), plus Laravel's own `notifications`, `sessions`, `jobs`, `cache` and `password_reset_tokens`. Add `activity_log` if A-14 is built.

Things that are **not stored**, because they are computed: available stock, payment status, and remaining balance. This avoids the "records disagree" problem from the proposal.

---

## 7. DFD outline (for BAB III)

**Context diagram (level 0):** Admin ⇄ *SIM Distribusi Jagung* ⇄ Pembeli.
- Pembeli → system: registration data, orders, offer replies. System → Pembeli: stock information, offers, order status, delivery status, payment information.
- Admin → system: master data, stock, offers, schedules, status updates, payments, report filters. System → Admin: orders, offer replies, stock positions, reports.

**Level 1 processes and data stores:**

| Process | Data stores |
|---|---|
| 1.0 Kelola Akun & Pelanggan | D1 users, D2 customers |
| 2.0 Kelola Pemesanan | D3 orders |
| 3.0 Kelola Penawaran Harga | D3 orders, D4 price_offers |
| 4.0 Kelola Persediaan | D5 stock_movements, D3 orders |
| 5.0 Kelola Kendaraan & Pengemudi | D6 vehicles, D7 drivers |
| 6.0 Kelola Pengiriman | D8 shipments, D6, D7, D5 |
| 7.0 Kelola Pembayaran | D9 payments, D3 |
| 8.0 Laporan Distribusi | D2, D3, D5, D8, D9 |

---

## 8. Tech stack, libraries and repo "tags"

### 8.1 Core (fixed by the proposal)

| Layer | Choice | Version (checked 5 Dec 2026) |
|---|---|---|
| Language | PHP | ≥ 8.3 (8.4 recommended) |
| Framework | Laravel | 13.x (`laravel/framework` v13.45) |
| Database | MySQL | 8.0+ (MariaDB 10.11+ also works) |
| Views | Blade components (`<x-…>`) | — |
| CSS | Tailwind CSS v4, via `@tailwindcss/vite` | 4.3 |
| JS sprinkles | Alpine.js (dropdowns, modals, mobile sidebar, confirm dialogs) | 3.x |
| Build | Vite (comes with Laravel) | — |

### 8.2 Packages

| Package | Why | Need |
|---|---|---|
| `laravel/breeze` (Blade stack) | Login, register, password reset, profile; Blade + Alpine; easy to explain in a skripsi | **Must**. Note: Breeze's Blade stack still installs **Tailwind 3**. Run `npx @tailwindcss/upgrade` right after install, then paste `docs/design-tokens.css` |
| `barryvdh/laravel-dompdf` ^3.1 | Report PDF, surat jalan, invoice | **Must** (reports) |
| `maatwebsite/excel` ^4.0 | Excel export of reports | Should |
| `mallardduck/blade-lucide-icons` | **Lucide** icons as Blade components, the same icon set as Cornlight | Should |
| `@fontsource-variable/dm-sans` (npm) | DM Sans font served by the app itself, the same font as Cornlight, works offline | Should |
| `@tailwindcss/forms` | Clean default form controls | Should |
| `chart.js` ^4 | One or two charts on the dashboard (tons per month, per destination) | Should |
| `spatie/laravel-activitylog` ^5 | Audit trail (A-14) | Could |
| `laravel-lang/common` | Indonesian validation and auth messages (`APP_LOCALE=id`) | Should |
| `tom-select` | Searchable selects (customer, vehicle) once the lists grow | Could |
| `pestphp/pest` + `pest-plugin-laravel` | Automated feature tests for the business rules in §3.3, alongside manual Black Box testing | Should |
| `laravel/pint`, `larastan/larastan` | Code style and static analysis (useful for checking AI-written code, proposal §2.14) | Could |

**Deliberately not used:** Livewire/Inertia/React (the proposal says Blade, and plain Blade is simpler to defend), `spatie/laravel-permission` (more than two roles need), and any payment gateway, maps or chat package (out of scope by rule 15).

Laravel features used without extra packages: Enums for statuses, Form Requests, Policies/Gates, database Notifications, `DB::transaction` + `lockForUpdate`, Eloquent scopes for reports, `Number::currency($x, 'IDR', 'id')`, `Storage` for payment proofs, and factories and seeders for demo data.

### 8.3 GitHub topics ("tags") for the repository

`laravel` `php` `mysql` `tailwindcss` `blade` `alpinejs` `sistem-informasi` `distribution-management` `inventory-management` `order-management` `agriculture` `corn` `skripsi` `waterfall`

### 8.4 Git tags / releases, one per Waterfall phase

| Tag | Milestone |
|---|---|
| `v0.1.0` | Laravel skeleton + Breeze + design tokens + roles |
| `v0.2.0` | Master data (customers, vehicles, drivers) + stock |
| `v0.3.0` | Orders + price offers (core flow working end to end) |
| `v0.4.0` | Shipments + payments |
| `v0.5.0` | Reports + PDF/Excel + dashboard |
| `v1.0.0-rc.1` | Ready for Black Box testing |
| `v1.0.0` | Deployed for UD Prasetya |

---

## 9. Application structure

```
app/
  Enums/            Role, OrderStatus, OfferStatus, ShipmentStatus, StockMovementType, PaymentStatus
  Http/
    Controllers/
      Admin/        DashboardController, OrderController, PriceOfferController, StockController,
                    ShipmentController, ShipmentStatusController, PaymentController,
                    CustomerController, VehicleController, DriverController, ReportController, SettingController
      Buyer/        DashboardController, StockController, OrderController, OfferResponseController
    Middleware/     EnsureRole
    Requests/       one Form Request per write action
  Models/           User, Customer, Order, PriceOffer, StockMovement, Vehicle, Driver, Shipment,
                    ShipmentStatusLog, Payment, Setting
  Policies/         OrderPolicy, ShipmentPolicy, PaymentPolicy
  Services/         StockService (onHand, allocated, available, recordIn, recordOutForShipment)
                    OrderWorkflow (offer, accept, reject, cancel, all state changes in one place)
                    ShipmentService (schedule, dispatch, complete)
                    ReportService (period queries shared by screen, PDF and Excel)
  Notifications/    OfferSent, OfferAccepted, OfferRejected, ShipmentStatusChanged, PaymentRecorded
resources/views/
  components/       app-layout, sidebar, page-head, card, stat, chip, button, input, select, table, modal, empty-state
  admin/…  buyer/…  pdf/ (report, surat-jalan, invoice)
database/
  migrations/  factories/  seeders/ (AdminSeeder, DemoSeeder with fake data clearly marked "DATA DEMO")
tests/Feature/   OfferFlowTest, StockAllocationTest, ShipmentDispatchTest, PaymentBalanceTest, AccessControlTest
```

All status changes go through `OrderWorkflow` / `ShipmentService`; controllers stay thin. This keeps the rules in §3.3 in one place you can test.

---

## 10. Schedule

The proposal's Gantt chart puts **Implementation at Nov wk2 to Dec wk3 2026**, Testing at Dec wk3 to Jan wk1, and Deployment at Jan wk1–2 2027. **Today is 5 Dec 2026, so about 2 weeks of build time are left.** Build the Musts first, in this order:

| Days | Dates | Work | Tag |
|---|---|---|---|
| 1 | Sat 5 – Sun 6 Dec | `laravel new`, Breeze Blade, Tailwind 4 upgrade, design tokens, layout/sidebar, roles + middleware, admin seeder | v0.1.0 |
| 2–3 | Mon 7 – Tue 8 Dec | Migrations + models + enums + factories; customers, vehicles, drivers CRUD | |
| 4 | Wed 9 Dec | Stock ledger + `StockService` + stock pages (admin and buyer) | v0.2.0 |
| 5–7 | Thu 10 – Sat 12 Dec | Buyer order form + list; admin offer; buyer accept/reject with allocation; notifications | v0.3.0 |
| 8–9 | Mon 14 – Tue 15 Dec | Shipments: schedule, dispatch (stock out), complete; buyer tracking timeline; surat jalan PDF | |
| 10 | Wed 16 Dec | Payments + balances | v0.4.0 |
| 11–12 | Thu 17 – Fri 18 Dec | Reports + PDF/Excel; dashboards + chart | v0.5.0 |
| 13 | Sat 19 – Sun 20 Dec | Responsive pass, empty states, Indonesian copy, demo seed, fixes | v1.0.0-rc.1 |
| — | 21 Dec – 3 Jan | Black Box testing (§11), task-based trial with the owner and 1–2 buyers, fixes | |
| — | 4 – 14 Jan | Deploy, create real accounts, hand-over session, maintenance | v1.0.0 |

If time runs short, drop the Could items first, then B-10, A-11, A-14 and A-16.

---

## 11. Testing

### 11.1 Black Box test cases (equivalence partitioning). Copy into BAB IV.

| ID | Feature | Input / scenario | Expected result |
|---|---|---|---|
| BB-01 | Login | Correct email + password (admin) | Goes to admin dashboard |
| BB-02 | Login | Wrong password | Error "email atau kata sandi salah", stays on page |
| BB-03 | Access | Buyer opens `/admin/*` | 403 |
| BB-04 | Register | Valid data | Buyer account + customer profile created, logged in |
| BB-05 | Register | Email already used | Validation error |
| BB-06 | Buat pesanan | qty = 0, negative, or text | Validation error |
| BB-07 | Buat pesanan | Valid qty + destination | Status *Menunggu Penawaran*; available stock **unchanged** |
| BB-08 | Penawaran | Admin sends price | Status *Ditawarkan*; buyer is notified; total = qty × price |
| BB-09 | Respons | Buyer accepts and stock is enough | Status *Disetujui*; deal price saved; available stock falls by qty |
| BB-10 | Respons | Buyer accepts but stock is no longer enough | Rejected with a message; status unchanged |
| BB-11 | Respons | Buyer rejects with a reason | Status *Ditolak Pembeli*; admin can send a new offer |
| BB-12 | Stok masuk | Valid kg | On-hand and available go up |
| BB-13 | Kendaraan / Pengemudi | Duplicate plate number | Validation error |
| BB-14 | Jadwal kirim | Order qty > vehicle capacity | Validation error |
| BB-15 | Jadwal kirim | Vehicle or driver already on an unfinished delivery | Validation error |
| BB-16 | Status kirim | Dijadwalkan → Dalam Pengiriman | Stock-out row written; on-hand goes down; buyer sees the new status |
| BB-17 | Status kirim | Try to skip or go back | Not allowed |
| BB-18 | Pembayaran | Partial amount | Status *Sebagian*; balance correct |
| BB-19 | Pembayaran | Amount larger than the balance | Validation error |
| BB-20 | Pembayaran | Remaining amount paid | Status *Lunas* |
| BB-21 | Laporan | Filter a period | Only data in that period; totals match the detail rows |
| BB-22 | Laporan | Export PDF / Excel | File downloads; numbers match the screen |
| BB-23 | Responsif | 375 px phone width | Sidebar collapses to a drawer; tables scroll or stack; no horizontal page scroll |

### 11.2 Automated

Use Pest feature tests for BB-03, 07, 09, 10, 14–20. These are the cases where a bug would put wrong stock or wrong money figures in front of the owner.

### 11.3 User evaluation

Give the owner tasks such as "record 10 tons of incoming stock", "send an offer for order X", "schedule it on truck Y", and "record a partial payment". Give a buyer: "place an order", "accept the offer", "check delivery status". Note time taken, errors and comments (proposal §3.2.4).

---

## 12. Deployment

- Any host with **PHP 8.3+, MySQL 8, Composer and SSH** (a small VPS, or an Indonesian cPanel host that lets you pick the PHP version).
- `composer install --no-dev -o`, `npm ci && npm run build`, `php artisan migrate --force`, `db:seed --class=AdminSeeder`, `php artisan storage:link`, `config:cache route:cache view:cache`.
- Set `APP_ENV=production`, `APP_DEBUG=false`, `APP_LOCALE=id`, `APP_TIMEZONE=Asia/Makassar` (WITA: both Sumbawa and Bali are UTC+8), and HTTPS.
- Run a daily `mysqldump` backup (cron). This is the owner's only copy of the records once the paper book is retired.

---

## 13. Open questions for the owner (ask before or while coding)

| # | Question | Default if there is no answer |
|---|---|---|
| Q1 | Is there only one product (jagung pipilan kering), or several grades / moisture levels with different prices? | One product; moisture % as an optional note on stock in |
| Q2 | Can one order need more than one truck? What is the biggest truck's capacity? | One shipment per order; qty ≤ capacity |
| Q3 | Must the buyer pay a down payment before the truck leaves? | No, payment does not block delivery |
| Q4 | How long is a price offer valid? | 2 days (`valid_until`), then it expires and the admin can offer again |
| Q5 | Does the owner want to add regencies beyond Bangli, Karangasem and Tabanan later? | Editable list in Settings |
| Q6 | Should the buyer see the bank account inside the app? | Yes, from Settings |
