# Pengujian black box (BAB IV)

Tabel ini adalah PLAN §11.1 (BB-01 sampai BB-23, partisi ekuivalen) yang dijalankan pada aplikasi, beserta hasil sebenarnya. Setiap kasus dijalankan lewat antarmuka di peramban (Chromium, Playwright) dan berurutan pada satu basis data, sehingga kasus yang lebih belakang memakai keadaan dari kasus sebelumnya (misalnya BB-08 menawar pesanan dari BB-07).

- **Data:** `php artisan migrate:fresh --seed` dengan `APP_ENV=local` (data demo bertanda DATA DEMO), MySQL 8.0.46, tanggal sistem 8 Des 2026 (WITA).
- **Cara menjalankan ulang:** jalankan aplikasi (`php artisan serve`), lalu `node docs/testing/black-box.run.js http://127.0.0.1:8000`. Skrip menolak berjalan bila data bukan hasil seed yang baru. Hasil terakhir: `evidence/results.json` (2026-12-08).
- **Bukti:** tangkapan layar di [`evidence/`](evidence/) (lebar 1440 px, BB-23 375 px, skala 1), ditambah file PDF dan Excel hasil ekspor BB-22. Angka stok dan uang dibaca ulang dari basis data untuk memastikan yang tampil di layar benar.
- **Kasus yang menembus formulir (BB-14, BB-15, BB-17):** antarmuka sudah mencegahnya (pilihan kendaraan yang tidak muat dinonaktifkan, kendaraan yang sedang bertugas tidak ditampilkan, tombol status hanya maju satu langkah). Untuk menguji aturan di server, formulir diubah di peramban seperti yang bisa dilakukan pengguna iseng, lalu dikirim.

## Hasil

| ID | Fitur | Skenario | Input | Hasil yang diharapkan | Hasil sebenarnya | Kesimpulan | Bukti |
|---|---|---|---|---|---|---|---|
| BB-01 | Login | Admin masuk dengan email dan kata sandi yang benar | `admin@udprasetya.test` + kata sandi dari `.env` | Masuk ke dasbor admin | Diarahkan ke /admin/dashboard, halaman "Dasbor" tampil. | Sesuai | [1](evidence/BB-01.png) |
| BB-02 | Login | Kata sandi salah | `admin@udprasetya.test` + `kata-sandi-salah` | Pesan "email atau kata sandi salah", tetap di halaman login | Tetap di /login; pesan "Email atau kata sandi salah.". | Sesuai | [1](evidence/BB-02.png) |
| BB-03 | Hak akses | Pembeli membuka halaman admin | Masuk sebagai `pembeli4@demo.test`, buka `/admin/dashboard` dan `/admin/pesanan` | 403 | HTTP 403 untuk /admin/dashboard dan 403 untuk /admin/pesanan ("403 Dilarang"). | Sesuai | [1](evidence/BB-03.png) |
| BB-04 | Daftar | Data pendaftaran valid | Nama, email `bb04@demo.test`, telepon, kabupaten Bangli, alamat, kata sandi 2× | Akun pembeli dan profil pelanggan dibuat, langsung masuk | Masuk otomatis ke /pembeli/dashboard dengan pesan "Akun pembeli Anda sudah dibuat. Buat pesanan pertama dari tombol Buat pesanan."; akun berperan pembeli dan profil pelanggan "Pembeli Uji BB" (Bangli) tersimpan. | Sesuai | [1](evidence/BB-04.png) |
| BB-05 | Daftar | Email sudah dipakai | Email `bb04@demo.test` lagi | Pesan validasi, akun tidak bertambah | Tetap di /register; pesan "Email sudah terdaftar. Masuk, atau pakai email lain.". Akun dengan email itu tetap 1. | Sesuai | [1](evidence/BB-05.png) |
| BB-06 | Buat pesanan | Jumlah 0, negatif, atau teks | Jumlah `0`, `-5`, `abc` | Pesan validasi, pesanan tidak dibuat | "0" → "Jumlah harus lebih dari 0 kg."; "-5" → "Jumlah harus lebih dari 0 kg."; "abc" → "Jumlah harus berupa angka dalam kg.". Jumlah pesanan tetap 14. | Sesuai | [1](evidence/BB-06-1.png) [2](evidence/BB-06-2.png) [3](evidence/BB-06-3.png) |
| BB-07 | Buat pesanan | Jumlah dan tujuan valid | Jumlah `2.000` kg, Bangli, alamat | Status *Menunggu penawaran*; stok tersedia **tidak berubah** | Diketik "2.000"; pesanan ORD-2612-0010 tersimpan 2.000 kg dan berstatus Menunggu penawaran. Stok tersedia 36.850 kg sebelum dan 36.850 kg sesudah: tidak berubah. | Sesuai | [1](evidence/BB-07.png) |
| BB-08 | Penawaran | Admin mengirim harga | Pesanan BB-07, harga `5000`/kg | Status *Ditawarkan*; pembeli mendapat notifikasi; total = jumlah × harga | Pesan "Penawaran Rp 5.000/kg (total Rp 10.000.000) dikirim ke pembeli. Berlaku hingga 10 Des 2026.". Status Ditawarkan; total Rp 10.000.000 = 2.000 kg × Rp 5.000 (pratinjau form: "Total untuk 2.000 kg Rp 10.000.000"). Pembeli menerima 1 notifikasi: "Penawaran harga untuk ORD-2612-0010 Baru Rp 5.000/kg, total Rp 10.000.000. Berlaku hingga 10 Des 2026. Setujui atau tola". | Sesuai | [1](evidence/BB-08-admin.png) [2](evidence/BB-08-pembeli.png) |
| BB-09 | Respons | Pembeli menyetujui, stok cukup | Setujui harga → Ya, setujui | Status *Disetujui*; harga sepakat tersimpan; stok tersedia turun sebesar jumlah | Pesan "Penawaran disetujui. Stok untuk pesanan ORD-2612-0010 sudah disiapkan; admin akan menjadwalkan pengiriman.". Status Disetujui; harga sepakat Rp 5.000/kg tersimpan. Stok tersedia turun dari 36.850 kg ke 34.850 kg (−2.000 kg). | Sesuai | [1](evidence/BB-09.png) |
| BB-10 | Respons | Pembeli menyetujui, stok tidak lagi cukup | Stok dikurangi 30.000 kg (penyesuaian), lalu `pembeli2` menyetujui ORD-2612-0006 (9.000 kg) | Ditolak dengan pesan; status tidak berubah | Stok tersedia dibuat 4.850 kg, lebih kecil dari pesanan ORD-2612-0006 (9.000 kg). Setujui ditolak dengan pesan "Maaf, penawaran belum dapat disetujui. Stok tersedia tidak mencukupi: dibutuhkan 9.000 kg, tersedia 4.850 kg. Admin sudah diberi tahu dan akan menghubungi Anda."; status tetap Ditawarkan. | Sesuai | [1](evidence/BB-10.png) |
| BB-11 | Respons | Pembeli menolak dengan alasan | `pembeli6`, ORD-2612-0001, alasan "Harga terlalu tinggi untuk bulan ini." | Status *Ditolak pembeli*; admin dapat mengirim penawaran baru | Pesan "Penawaran ditolak. Admin dapat mengirim penawaran baru. \| Anda menolak penawaran terakhir. Admin dapat mengirim penawaran baru, atau Anda dapat membatalkan pesanan.". Status Ditolak pembeli; admin melihat alasan pembeli dan formulir "Kirim penawaran baru". | Sesuai | [1](evidence/BB-11-pembeli.png) [2](evidence/BB-11-admin.png) |
| BB-12 | Stok masuk | Jumlah kg valid | Catat stok masuk `30000` kg | Di gudang dan stok tersedia naik | Pesan "Stok masuk 30.000 kg dicatat.". Di gudang 29.350 kg → 59.350 kg; stok tersedia 4.850 kg → 34.850 kg (keduanya +30.000 kg). | Sesuai | [1](evidence/BB-12.png) |
| BB-13 | Kendaraan | Plat nomor ganda | Plat `ea 9001 dm` (sudah ada EA 9001 DM) | Pesan validasi | Plat "ea 9001 dm" (sama dengan EA 9001 DM) ditolak: "Plat nomor sudah dipakai kendaraan lain.". | Sesuai | [1](evidence/BB-13.png) |
| BB-14 | Jadwal kirim | Jumlah pesanan > kapasitas kendaraan | ORD-2612-0005 (10.000 kg) dengan pikap EA 9100 BB (3.000 kg) | Pesan validasi | Di formulir, "EA 9100 BB · Pikap (DATA DEMO) · kapasitas 3.000 kg (tidak muat)" tampil tetapi tidak bisa dipilih. Dipaksa lewat formulir yang diubah: "Jumlah pesanan 10.000 kg melebihi kapasitas kendaraan EA 9100 BB (3.000 kg). Pilih kendaraan yang lebih besar.". Status pesanan tetap Disetujui. | Sesuai | [1](evidence/BB-14.png) |
| BB-15 | Jadwal kirim | Kendaraan atau pengemudi masih di pengiriman yang belum selesai | ORD-2612-0005 dengan kendaraan dan pengemudi KRM-2612-0001 | Pesan validasi | EA 9002 DM dan Nyoman Sopir Demo (sedang di KRM-2612-0001) tidak ada di pilihan. Dipaksa: "Kendaraan EA 9002 DM sedang dipakai pengiriman KRM-2612-0001 yang belum selesai.". Dengan kendaraan dan pengemudi yang bebas, penjadwalan berhasil: "Pesanan ORD-2612-0005 dijadwalkan sebagai KRM-2612-0003, kirim 13 Des 2026.". | Sesuai | [1](evidence/BB-15.png) [2](evidence/BB-15-berhasil.png) |
| BB-16 | Status kirim | Dijadwalkan → Dalam pengiriman | KRM-2612-0002 (ORD-2612-0003, 7.500 kg): Catat berangkat → Ya, catat berangkat | Baris stok keluar tertulis; di gudang turun; pembeli melihat status baru | Pesan "Pengiriman KRM-2612-0002 berangkat. Stok keluar 7.500 kg dicatat.". Baris stok keluar 7.500 kg tertulis; di gudang 59.350 kg → 51.850 kg. Pembeli melihat status Dalam pengiriman. | Sesuai | [1](evidence/BB-16-admin.png) [2](evidence/BB-16-pembeli.png) |
| BB-17 | Status kirim | Melompat atau mundur | KRM-2612-0003: Dijadwalkan → Selesai; KRM-2612-0002: Dalam pengiriman → Dijadwalkan (formulir diubah) | Tidak diizinkan | Dijadwalkan → Selesai: "Status pengiriman KRM-2612-0003 tidak dapat diubah dari "Dijadwalkan" ke "Selesai". Status hanya maju satu langkah: Dijadwalkan → Dalam pengiriman → Selesai.". Dalam pengiriman → Dijadwalkan: "Status pengiriman KRM-2612-0002 tidak dapat diubah dari "Dalam pengiriman" ke "Dijadwalkan". Status hanya maju satu langkah: Dijadwalkan → Dalam pengiriman → Selesai.". Kedua status tidak berubah (dalam_pengiriman, dijadwalkan). | Sesuai | [1](evidence/BB-17-lompat.png) [2](evidence/BB-17-mundur.png) |
| BB-18 | Pembayaran | Bayar sebagian | ORD-2612-0005 (Rp 51.800.000), bayar `20.000.000` | Status *Sebagian*; sisa benar | Pesan "Pembayaran Rp 20.000.000 untuk ORD-2612-0005 dicatat. Sisa tagihan Rp 31.800.000.". Total Rp 51.800.000, dibayar Rp 20.000.000, sisa Rp 31.800.000, status Sebagian. | Sesuai | [1](evidence/BB-18.png) |
| BB-19 | Pembayaran | Jumlah melebihi sisa | Bayar `40000000` (sisa Rp 31.800.000) | Pesan validasi | Formulir terbuka lagi dengan pesan "Jumlah Rp 40.000.000 melebihi sisa tagihan pesanan ORD-2612-0005 (Rp 31.800.000).". Sisa tetap Rp 31.800.000. | Sesuai | [1](evidence/BB-19.png) |
| BB-20 | Pembayaran | Melunasi sisa | "Isi sisa tagihan" → simpan | Status *Lunas* | "Isi sisa tagihan" mengisi Rp 31.800.000. Pesan "Pembayaran Rp 31.800.000 untuk ORD-2612-0005 dicatat. Pesanan sudah lunas.". Sisa Rp 0, status Lunas. | Sesuai | [1](evidence/BB-20.png) |
| BB-21 | Laporan | Filter periode | Periode kustom 1–30 Nov 2026, tab Distribusi | Hanya data periode itu; total = jumlah baris rincian | Periode 1–30 Nov 2026: 3 baris pengiriman, semuanya berangkat di November; tidak ada pesanan Desember. Jumlah baris 26.500 kg = total "26.500 kg". | Sesuai | [1](evidence/BB-21.png) |
| BB-22 | Laporan | Ekspor PDF / Excel | Unduh PDF dan Unduh Excel untuk periode BB-21 | File terunduh; angka sama dengan layar | Terunduh laporan-2026-11-01_2026-11-30.pdf dan laporan-2026-11-01_2026-11-30.xlsx. Total di layar "26.500 kg"; di PDF sama; di Excel (sel angka, lembar Distribusi) 26500. | Sesuai | [1](evidence/BB-22.png) [2](evidence/BB-22-pdf-1.png) [3](evidence/laporan-2026-11-01_2026-11-30.pdf) [4](evidence/laporan-2026-11-01_2026-11-30.xlsx) |
| BB-23 | Responsif | Lebar ponsel 375 px | Admin, `/admin/pesanan` lalu tombol menu | Sidebar menjadi laci; tabel bertumpuk atau bergulir; tanpa gulir mendatar halaman | Lebar 375 px: sidebar tersembunyi dan terbuka sebagai laci dari tombol menu; baris tabel pesanan bertumpuk menjadi kartu (display: block); scrollWidth 375 = clientWidth 375, tanpa gulir mendatar. Seluruh halaman juga lolos npm run screens (1440 dan 390 px). | Sesuai | [1](evidence/BB-23-tabel.png) [2](evidence/BB-23-laci.png) |

**Ringkasan:** 23 dari 23 kasus *Sesuai*.

### Temuan selama pengujian

| Kasus | Temuan | Tindakan |
|---|---|---|
| BB-06, BB-07 | Kolom *Jumlah* di formulir pesanan bertipe `number`: peramban menolak `0` dan `-5` dengan pesan bawaannya sendiri (bukan bahasa aplikasi), membuang huruf, dan tidak bisa menampung `1.250,5`, padahal server sudah menerima titik ribuan dan koma desimal (keputusan PR #5). | Diperbaiki (commit *T6.5 fix*): kolom menjadi teks dengan `inputmode="decimal"`, seperti kolom harga admin. Pesan validasi kini dari server, dalam bahasa Indonesia, satu pesan per kesalahan. Uji regresi di `BuyerOrderTest`. |
| BB-05 | Pesan email ganda adalah teks bawaan laravel-lang, "Email sudah ada sebelumnya.", yang terasa janggal (catatan review PR #8). | `RegisterRequest` kini memakai pesan sendiri: "Email sudah terdaftar. Masuk, atau pakai email lain." (commit *T6.4 fix*). Diuji di `CustomerTest`; BB-05 dijalankan ulang. |

Sebelum perbaikan, BB-06 tetap menghasilkan kesalahan validasi (dari peramban), tetapi pesan untuk `abc` dari server berisi tiga kalimat sekaligus; aturan kini berhenti di kesalahan pertama (`bail`).

## Pengujian otomatis (white box)

Rangkaian Pest dijalankan dua kali, pada SQLite (di memori, seperti job CI *Pint, Pest and Vite build*) dan pada MySQL 8.0.46 (seperti job *Pest on MySQL 8*). Satu-satunya uji yang dilewati di SQLite adalah uji kunci stok di `StockServiceTest`, yang hanya bermakna pada MySQL (SQLite tidak punya kunci baris); di MySQL uji itu berjalan dan lulus.

Kasus black box yang juga diuji otomatis (nama uji memuat ID-nya):

| Kasus | File uji |
|---|---|
| BB-01, BB-02, BB-03 | `AccessControlTest` (BB-03 untuk setiap rute admin dan pembeli) |
| BB-04, BB-05 | `CustomerTest` |
| BB-06 | `BuyerOrderTest` |
| BB-07 | `OrderWorkflowTest`, `StockServiceTest`, `BuyerOrderTest` |
| BB-08 | `OrderWorkflowTest`, `AdminOrderTest`, `NotificationTest` |
| BB-09, BB-11 | `OrderWorkflowTest`, `BuyerOfferResponseTest` |
| BB-10 | `OrderWorkflowTest`, `StockServiceTest`, `BuyerOfferResponseTest` |
| BB-12 | `StockServiceTest`, `StockPageTest` |
| BB-13 | `VehicleTest` |
| BB-14, BB-15 | `ShipmentServiceTest`, `AdminShipmentTest` |
| BB-16 | `ShipmentServiceTest`, `BuyerShipmentTrackingTest` |
| BB-17 | `ShipmentServiceTest`, `AdminShipmentTest`, `EnumsTest` |
| BB-18, BB-19, BB-20 | `PaymentServiceTest`, `PaymentPagesTest` |
| BB-21 | `ReportServiceTest`, `ReportPageTest` |
| BB-22 | `ReportPageTest` |
| BB-23 | `tests/Browser/screens.spec.js` (`npm run screens`: setiap halaman, 1440 dan 390 px) |

| File | Tests | Assertions | SQLite (in memory) | MySQL 8.0.46 |
|---|--:|--:|---|---|
| `tests/Feature/AccessControlTest.php` | 240 | 642 | ✅ | ✅ |
| `tests/Feature/AccessibilityTest.php` | 7 | 14 | ✅ | ✅ |
| `tests/Feature/ActivityLogTest.php` | 11 | 49 | ✅ | ✅ |
| `tests/Feature/AdminDashboardTest.php` | 7 | 55 | ✅ | ✅ |
| `tests/Feature/AdminOrderTest.php` | 28 | 119 | ✅ | ✅ |
| `tests/Feature/AdminShipmentTest.php` | 22 | 130 | ✅ | ✅ |
| `tests/Feature/Auth/AuthenticationTest.php` | 4 | 8 | ✅ | ✅ |
| `tests/Feature/Auth/EmailVerificationTest.php` | 3 | 6 | ✅ | ✅ |
| `tests/Feature/Auth/PasswordConfirmationTest.php` | 3 | 4 | ✅ | ✅ |
| `tests/Feature/Auth/PasswordResetTest.php` | 4 | 8 | ✅ | ✅ |
| `tests/Feature/Auth/PasswordUpdateTest.php` | 2 | 8 | ✅ | ✅ |
| `tests/Feature/Auth/RegistrationTest.php` | 2 | 5 | ✅ | ✅ |
| `tests/Feature/BuyerDashboardTest.php` | 5 | 30 | ✅ | ✅ |
| `tests/Feature/BuyerOfferResponseTest.php` | 12 | 44 | ✅ | ✅ |
| `tests/Feature/BuyerOrderTest.php` | 32 | 147 | ✅ | ✅ |
| `tests/Feature/BuyerShipmentTrackingTest.php` | 12 | 40 | ✅ | ✅ |
| `tests/Feature/BuyerStockPageTest.php` | 7 | 21 | ✅ | ✅ |
| `tests/Feature/CheckboxComponentTest.php` | 5 | 23 | ✅ | ✅ |
| `tests/Feature/ComponentsTest.php` | 9 | 66 | ✅ | ✅ |
| `tests/Feature/CustomerTest.php` | 27 | 133 | ✅ | ✅ |
| `tests/Feature/DemoSeederTest.php` | 7 | 124 | ✅ | ✅ |
| `tests/Feature/DomainModelTest.php` | 25 | 105 | ✅ | ✅ |
| `tests/Feature/DriverTest.php` | 15 | 50 | ✅ | ✅ |
| `tests/Feature/ExampleTest.php` | 1 | 1 | ✅ | ✅ |
| `tests/Feature/ExpireOffersCommandTest.php` | 2 | 11 | ✅ | ✅ |
| `tests/Feature/LandingPageTest.php` | 6 | 23 | ✅ | ✅ |
| `tests/Feature/NotificationTest.php` | 18 | 79 | ✅ | ✅ |
| `tests/Feature/OrderWorkflowTest.php` | 63 | 209 | ✅ | ✅ |
| `tests/Feature/PaymentPagesTest.php` | 33 | 128 | ✅ | ✅ |
| `tests/Feature/PaymentServiceTest.php` | 29 | 88 | ✅ | ✅ |
| `tests/Feature/ProfileTest.php` | 7 | 29 | ✅ | ✅ |
| `tests/Feature/ReportPageTest.php` | 23 | 107 | ✅ | ✅ |
| `tests/Feature/ReportServiceTest.php` | 16 | 107 | ✅ | ✅ |
| `tests/Feature/SettingsPageTest.php` | 19 | 71 | ✅ | ✅ |
| `tests/Feature/SettingsTest.php` | 5 | 27 | ✅ | ✅ |
| `tests/Feature/ShipmentServiceTest.php` | 35 | 126 | ✅ | ✅ |
| `tests/Feature/StockPageTest.php` | 18 | 72 | ✅ | ✅ |
| `tests/Feature/StockServiceTest.php` | 29 | 58 | ✅ (1 skipped) | ✅ |
| `tests/Feature/SuratJalanTest.php` | 6 | 27 | ✅ | ✅ |
| `tests/Feature/VehicleTest.php` | 24 | 90 | ✅ | ✅ |
| `tests/Unit/EnumsTest.php` | 90 | 192 | ✅ | ✅ |
| `tests/Unit/ExampleTest.php` | 1 | 1 | ✅ | ✅ |
| `tests/Unit/HelpersTest.php` | 19 | 25 | ✅ | ✅ |
| **Total (43 files)** | **933** | **3302** | ✅ 932 passed, 1 skipped | ✅ 933 passed, 0 skipped |

