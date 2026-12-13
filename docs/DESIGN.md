# Design: Cornlight palette for SIM Distribusi Jagung

The look is taken from **Cornlight** (`aguswirayasa/aplikasi-manajemen-pertanian`, `docs/design.md` + `app/globals.css`). It is calm, light, agricultural and task-first: a working tool, not a marketing site. The ready-to-paste Tailwind v4 version is in [`design-tokens.css`](design-tokens.css). A static preview is in [`preview/index.html`](preview/index.html).

## 1. Colour

| Token (Tailwind) | Hex | Use it for | Never use it for |
|---|---|---|---|
| `primary` | `#2F6B3D` | Brand mark, sidebar active icon, links, success text | Large filled blocks |
| `primary-soft` | `#EAF4EC` | Active nav item background, "Selesai" / "Lunas" chips | — |
| `accent` (lime) | `#ABF600` | **The one** primary button per screen, focal highlight, "Dalam pengiriman" chip | Body text, backgrounds of large areas |
| `accent-soft` | `#F2FFD2` | Soft highlight surfaces | — |
| `maize` | `#D9A514` | Attention: offers waiting for a reply, low stock, unpaid | Decoration |
| `maize-soft` / `warning` | `#FBF2D2` / `#8A6210` | Chip background / chip text for attention states | — |
| `canvas` | `#F7F8F2` | Page background | — |
| `surface` | `#FFFFFF` | Cards, tables, forms, dialogs | Page background |
| `surface-muted` | `#F1F4EE` | Table headers, neutral badges, hover | — |
| `ink` / `ink-muted` | `#111111` / `#55615A` | Main text / secondary text | — |
| `line` | `#DCE2DA` | Borders and dividers | — |
| `danger` | `#C23A2B` | Rejected, cancelled, destructive actions | — |
| `focus` | `#1E6FB8` | Focus ring only | — |

Meaning: **lime = action / moving forward**, **forest green = structure / done**, **maize = needs attention**. Keep most of each screen neutral. No gradients, glow or glass.

## 2. Status chips

Every status shows its **text label**, never colour alone.

| Domain | Status (label in UI) | Chip class |
|---|---|---|
| Order | Menunggu Penawaran | `chip-neutral` |
| | Ditawarkan: admin's view | `chip-neutral` |
| | Ditawarkan: buyer's view (**"Perlu respons Anda"**) | `chip-attention` |
| | Ditolak Pembeli | `chip-danger` |
| | Disetujui | `chip-success` |
| | Dijadwalkan | `chip-neutral` |
| | Dalam Pengiriman | `chip-active` |
| | Selesai | `chip-success` |
| | Dibatalkan | `chip-danger` |
| Shipment | Dijadwalkan / Dalam Pengiriman / Selesai | `chip-neutral` / `chip-active` / `chip-success` |
| Payment | Belum Bayar / Sebagian / Lunas | `chip-attention` / `chip-neutral` / `chip-success` |
| Stock | Stok menipis (below the threshold in Settings) | `chip-attention` |

Put the label and its chip class on the PHP enum (`OrderStatus::label()`, `OrderStatus::chip()`), so every view draws a status the same way.

## 3. Type

- **DM Sans Variable**, self-hosted with `@fontsource-variable/dm-sans`. Use weights 400 and 700 only.
- Page title 32/700, section 24/700, card title 18/700, body 14/400, meta 13, labels 12–13/700.
- Sentence case everywhere. No all-caps headings.
- Numbers (kg, Rp) use `tabular` (tabular numerals) and are right-aligned in tables.
- Format: `12.500 kg (12,5 ton)` and `Rp 87.500.000` (Indonesian separators, via `Number::format` / `Number::currency(..., 'IDR', 'id')`).

## 4. Layout

- **Desktop:** fixed white sidebar, 232 px wide, with the brand mark at the top. The content area is on the canvas background with 32 px padding and a maximum width of 1440 px.
- **Tablet:** 24 px padding. **Mobile:** 16 px padding; the sidebar becomes an Alpine.js drawer opened from a top bar.
- Page head = title + one sentence of help + the primary action button on the right.
- **Admin dashboard order:** 1) Available stock, as the big number with on-hand and allocated below it; 2) Perlu tindakan (orders needing an offer, accepted orders needing a schedule, deliveries today); 3) Piutang (total unpaid); 4) Tons distributed per month (one Chart.js bar chart); 5) Latest orders.
- **Buyer dashboard order:** 1) "Penawaran menunggu respons Anda" cards with Setuju/Tolak buttons; 2) Active deliveries with a timeline; 3) Remaining balance + bank account; 4) "Buat pesanan" button.
- Tables: muted header, horizontal dividers only, the columns that drive decisions first. On mobile they become stacked cards (`md:table` / `max-md:block`).

## 5. Components (Blade, in `resources/views/components`)

| Component | Spec |
|---|---|
| `<x-button variant="primary|secondary|ghost|danger">` | Pill shape, 42 px high, label 14/700. Primary = lime. At most one primary per view |
| `<x-input>`, `<x-select>`, `<x-textarea>` | White, `line` border, 10 px radius, 42 px high, blue focus ring, label above, error text below in `danger` |
| `<x-card>` | White, 1 px `line` border, 14 px radius, 24 px padding, flat. Use `shadow-card` only for things that float |
| `<x-chip :status="$order->status">` | Draws the label and class from the enum |
| `<x-stat label value hint>` | Dashboard figure. Only the first stat (available stock) uses the 48 px display size |
| `<x-timeline :steps>` | Delivery progress: Dijadwalkan → Dalam Pengiriman → Selesai, with a time under each step |
| `<x-empty-state>` | Short sentence + one action. Never a fake chart |
| `<x-modal>` | Alpine.js. Used to confirm rejecting an offer, cancelling an order, and changing a shipment's status |
| `<x-sidebar>` | Lucide icons 16 px. Active item = `bg-primary-soft text-ink` |

## 6. Brand mark

The mark is a 40×40 rounded `primary` square holding an ear of corn: `maize` kernels in staggered columns, standing in two `accent` husk leaves. `public/images/logo-mark.svg` (also `public/favicon.svg`) is the same drawing for the favicon and PDFs. Next to it: **"UD Prasetya"**, with *"Distribusi jagung"* in `ink-muted` below. Use the same mark on the landing page, login and PDFs.

## 7. Rules carried over from Cornlight

- Light theme only. Off-white canvas, white surfaces.
- No heavy black outlines, brutalist blocks, big shadows, gradients or glow.
- Pill buttons and chips; softly rounded inputs and cards.
- Demo data from the seeder is labelled **DATA DEMO** and uses made-up names, phone numbers and plate numbers.
- Do not invent trends or decorative analytics. A chart appears only when it answers a question the owner actually asks.
