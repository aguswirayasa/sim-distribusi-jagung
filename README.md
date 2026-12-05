# SIM Distribusi Jagung — UD Prasetya

A web-based information system for managing corn distribution at **Usaha Dagang Prasetya** (Desa Menini, Rhee, Sumbawa, NTB), which ships corn to buyers in Bangli, Karangasem and Tabanan (Bali).

It is built for the skripsi *"Rancang Bangun Sistem Informasi Manajemen Distribusi Jagung Berbasis Web pada Usaha Dagang Prasetya"* (ITB STIKOM Bali).

![Style preview](docs/preview/desktop.png)

## What it does

Order → price offer per order (accept/reject) → stock allocation → delivery scheduling (vehicle, driver) and status → payment records (full or in parts) → distribution reports.

Two roles: **Admin** (owner) and **Pembeli** (buyer).

## Stack

PHP 8.3+ · Laravel 13 · MySQL 8 · Blade + Tailwind CSS 4 + Alpine.js · Breeze (auth) · DomPDF · Laravel Excel · Chart.js · Pest

## Documents

| File | Contents |
|---|---|
| [`CLAUDE.md`](CLAUDE.md) | Rules for Claude/agents working in this repo: how to pick up a task, conventions, tests, checks |
| [`docs/ROADMAP.md`](docs/ROADMAP.md) | Milestones M0–M7 split into agent-sized tasks with dependencies, owned files and acceptance criteria |
| [`docs/PLAN.md`](docs/PLAN.md) | Proposal analysis, users, feature list (MoSCoW), business rules, order state machine, ERD, DFD outline, pages, libraries, app structure, schedule, Black Box test cases, deployment, open questions |
| [`docs/DESIGN.md`](docs/DESIGN.md) | Design system (Cornlight palette): colours, status chips, type, layout, components |
| [`docs/design-tokens.css`](docs/design-tokens.css) | Tailwind v4 theme, ready to paste into `resources/css/app.css` |
| [`docs/preview/index.html`](docs/preview/index.html) | Static style preview (open it in a browser) |

## Getting started (after scaffolding)

```bash
composer create-project laravel/laravel /tmp/app && cp -rn /tmp/app/. .   # repo isn't empty, so scaffold elsewhere and copy in
composer require laravel/breeze --dev
php artisan breeze:install blade
npx @tailwindcss/upgrade              # Breeze's Blade stack ships Tailwind 3
npm i -D @tailwindcss/forms @fontsource-variable/dm-sans
cp docs/design-tokens.css resources/css/app.css   # then check the @source paths
php artisan migrate --seed
composer run dev
```

## Status

Plan and design are done. Implementation follows `docs/ROADMAP.md`.
