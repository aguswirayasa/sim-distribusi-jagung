# Perangkat uji pengguna (H7.4)

Lembar kerja untuk evaluasi pengguna SIM Distribusi Jagung bersama pemilik UD Prasetya dan 1–2 pembeli, sesuai PLAN §11.3 (proposal §3.2.4): peserta mengerjakan tugas nyata, lalu dicatat **waktu**, **kesalahan** dan **komentar** mereka. Setelah itu peserta mengisi kuesioner kepuasan singkat. Setiap temuan dicatat di [log temuan](#7-log-temuan-untuk-t73) dan menjadi satu issue GitHub untuk T7.3.

Isi dokumen:

1. [Persiapan](#1-persiapan)
2. [Aturan sesi](#2-aturan-sesi-dibacakan-fasilitator)
3. [Tugas pemilik (admin)](#3-tugas-pemilik-admin)
4. [Tugas pembeli](#4-tugas-pembeli)
5. [Tabel pengamatan](#5-tabel-pengamatan)
6. [Kuesioner kepuasan (SUS)](#6-kuesioner-kepuasan-sus)
7. [Log temuan untuk T7.3](#7-log-temuan-untuk-t73)
8. [Ringkasan hasil](#8-ringkasan-hasil-untuk-bab-iv)

---

## 1. Persiapan

**Siapa saja**

| Peran | Orang | Tugas |
|---|---|---|
| Fasilitator | Mahasiswa | Membacakan tugas, menjalankan stopwatch, tidak membantu kecuali peserta macet melewati batas waktu |
| Pencatat (boleh orang yang sama) | | Mengisi tabel pengamatan dan log temuan |
| Peserta 1 | Pemilik UD Prasetya (admin) | Tugas A1–A7 |
| Peserta 2 dan 3 | 1–2 pembeli langganan | Tugas P1–P5 |

**Lingkungan uji.** Pakai salinan aplikasi terpisah yang berisi data demo, **bukan** situs produksi, karena uji ini membuat pesanan dan pembayaran:

```bash
# APP_ENV=local, SEED_ADMIN_PASSWORD dan SEED_DEMO_PASSWORD diisi di .env
php artisan migrate:fresh --seed
```

Jalankan seeding ulang **sebelum setiap peserta pemilik**, agar semua peserta mendapat data awal yang sama.

**Alat:** laptop untuk pemilik (atau perangkat yang biasa ia pakai), ponsel pembeli sendiri untuk peserta pembeli (aplikasi harus berjalan di ponsel), stopwatch, lembar ini (cetak), dan perekam layar atau suara jika peserta setuju.

**Lembar persiapan.** Kode pesanan bergantung pada bulan seeding (misalnya `ORD-2612-…` di Desember, `ORD-2701-…` di Januari). Setelah seeding, buka *Pesanan* sebagai admin dan isi kodenya di sini:

| Dipakai di | Pesanan demo | Status awal | Kode hari ini |
|---|---|---|---|
| A3, P4 | Nyoman Sari Demo, 4.000 kg, Tabanan | Menunggu penawaran | |
| A4 | Ketut Rai Demo, 10.000 kg, Bangli | Disetujui | |
| A5 | Komang Ayu Demo, 7.500 kg, Bangli (pengiriman dengan truk EA 9001 DM) | Dijadwalkan | |
| A6 | Made Arsana Demo, 6.500 kg, Karangasem | Selesai, belum dibayar | |
| P4 | Wayan Sudira Demo, 9.000 kg, Tabanan | Ditawarkan | |
| P5 | Nyoman Sari Demo, 14.000 kg, Tabanan | Dalam pengiriman | |

**Akun peserta**

| Peserta | Email | Kata sandi |
|---|---|---|
| Pemilik | nilai `SEED_ADMIN_EMAIL` | nilai `SEED_ADMIN_PASSWORD` |
| Pembeli A | `pembeli2@demo.test` (Wayan Sudira Demo) | nilai `SEED_DEMO_PASSWORD` |
| Pembeli B | `pembeli4@demo.test` (Nyoman Sari Demo) | nilai `SEED_DEMO_PASSWORD` |

**Urutan sesi:** pemilik dulu (tugas A3 mengirim penawaran yang nanti disetujui Pembeli B di P4), lalu pembeli. Satu sesi sekitar 30–40 menit per peserta, termasuk kuesioner.

**Persetujuan.** Sebelum mulai, jelaskan tujuan uji, minta izin mencatat dan merekam, dan sampaikan bahwa nama peserta tidak dicantumkan di skripsi (pakai kode P1, P2, P3).

## 2. Aturan sesi (dibacakan fasilitator)

> "Yang diuji adalah aplikasinya, bukan Bapak/Ibu. Tidak ada jawaban yang salah. Saya akan membacakan satu tugas, lalu Bapak/Ibu kerjakan sendiri seperti biasa. Silakan sambil bercerita apa yang sedang dipikirkan, misalnya 'saya cari tombol stok di sini'. Saya tidak akan membantu dulu supaya kami tahu bagian mana yang membingungkan. Kalau sudah selesai atau ingin berhenti, bilang 'selesai'."

**Cara mencatat:**

- **Waktu** dihitung sejak tugas selesai dibacakan sampai kriteria berhasil terlihat di layar (atau peserta menyerah). Tulis `mm:ss`.
- **Selesai:** `Ya` (berhasil sendiri), `Bantuan` (berhasil setelah dibantu), `Tidak` (menyerah atau melewati batas waktu).
- **Batas waktu:** jika terlewati, fasilitator boleh memberi petunjuk; tugas dicatat `Bantuan`. Jika masih buntu, lanjut ke tugas berikutnya dan catat `Tidak`.
- **Kesalahan:** setiap kali peserta salah klik menu, mengisi formulir lalu mendapat pesan validasi, menekan tombol yang salah, atau harus kembali ke halaman sebelumnya. Hitung jumlahnya dan tulis jenisnya singkat.
- **Komentar:** kutip ucapan peserta apa adanya, terutama keluhan, kebingungan dan pujian.

## 3. Tugas pemilik (admin)

Bacakan teks di kolom "Tugas" apa adanya. Kolom "Kriteria berhasil" hanya untuk pencatat.

| ID | Tugas (dibacakan) | Kriteria berhasil | Batas waktu | Kasus BB |
|---|---|---|---|---|
| A1 | "Silakan masuk ke aplikasi dengan akun Bapak/Ibu." | Dasbor admin tampil | 2 menit | BB-01 |
| A2 | "Hari ini datang jagung pipilan **5 ton** dari petani di Desa Menini. Catat stok masuknya." | Pesan "Stok masuk 5.000 kg dicatat." tampil; stok tersedia naik 5.000 kg | 3 menit | BB-12 |
| A3 | "Ada pesanan baru dari **Nyoman Sari**, 4 ton ke Tabanan. Kirim penawaran harga **Rp 5.300 per kg**." | Status pesanan menjadi *Ditawarkan*, total Rp 21.200.000 | 4 menit | BB-08 |
| A4 | "Pesanan **Ketut Rai** 10 ton sudah disetujui. Jadwalkan pengirimannya untuk besok dengan truk dan sopir yang tersedia." | Pesan "… dijadwalkan sebagai KRM-…" tampil; status *Dijadwalkan*; truk EA 9003 DM (satu-satunya yang muat dan bebas) | 5 menit | BB-14, BB-15 |
| A5 | "Truk untuk pesanan **Komang Ayu** 7,5 ton sudah berangkat pagi ini. Catat di aplikasi." | Status pengiriman *Dalam pengiriman*; pesan "Stok keluar 7.500 kg dicatat." | 3 menit | BB-16 |
| A6 | "**Made Arsana** baru mentransfer **Rp 15.000.000** lewat BRI untuk pesanannya yang sudah selesai. Catat pembayarannya." | Status pembayaran *Sebagian*; sisa tagihan Rp 19.450.000 | 4 menit | BB-18 |
| A7 | "Lihat laporan distribusi bulan ini, lalu unduh sebagai PDF." | Berkas PDF laporan terunduh dan bisa dibuka | 3 menit | BB-21, BB-22 |

## 4. Tugas pembeli

Pembeli memakai ponselnya sendiri. Pembeli A mengerjakan P1–P4 (penawaran 9 ton miliknya), Pembeli B mengerjakan P1–P5 (penawaran 4 ton dari tugas A3).

| ID | Tugas (dibacakan) | Kriteria berhasil | Batas waktu | Kasus BB |
|---|---|---|---|---|
| P1 | "Silakan masuk ke aplikasi dengan akun yang kami berikan." | Dasbor pembeli tampil | 2 menit | BB-01 |
| P2 | "Cari tahu berapa ton jagung yang tersedia saat ini." | Peserta menyebut jumlah stok tersedia yang tampil di layar | 2 menit | — |
| P3 | "Pesan **3 ton** jagung untuk dikirim ke alamat toko Bapak/Ibu." | Pesanan baru berstatus *Menunggu penawaran* | 4 menit | BB-07 |
| P4 | "UD Prasetya sudah mengirim penawaran harga untuk pesanan Bapak/Ibu. Periksa harganya, lalu setujui." | Status pesanan *Disetujui* | 3 menit | BB-09 |
| P5 | "Pesanan 14 ton Bapak/Ibu sedang dikirim. Cari tahu truk dan sopir mana yang membawanya, dan sudah sampai tahap apa." | Peserta menyebut pelat truk, nama sopir dan status *Dalam pengiriman* | 3 menit | BB-16 |

## 5. Tabel pengamatan

Satu tabel per peserta. Salin sesuai jumlah peserta.

**Peserta:** ______ (P1/P2/P3) **Peran:** pemilik / pembeli **Tanggal:** ________ **Perangkat:** laptop / ponsel ________

| Tugas | Selesai (Ya / Bantuan / Tidak) | Waktu (mm:ss) | Jumlah kesalahan | Jenis kesalahan | Komentar peserta |
|---|---|---|---|---|---|
| A1 / P1 | | | | | |
| A2 / P2 | | | | | |
| A3 / P3 | | | | | |
| A4 / P4 | | | | | |
| A5 / P5 | | | | | |
| A6 | | | | | |
| A7 | | | | | |

Pertanyaan terbuka setelah tugas (catat jawabannya):

1. Bagian mana yang paling membantu pekerjaan Bapak/Ibu?
2. Bagian mana yang paling membingungkan atau menyulitkan?
3. Apa yang Bapak/Ibu harapkan ada, tetapi belum ada?
4. Dibanding cara sekarang (buku catatan dan WhatsApp), lebih mudah atau lebih sulit? Mengapa?

## 6. Kuesioner kepuasan (SUS)

PLAN §11.3 tidak menyebut instrumen tertentu, jadi kepuasan diukur dengan **System Usability Scale (SUS)** (Brooke, 1996). SUS terdiri dari 10 pernyataan baku dengan skala Likert 1–5. Kalimat di bawah mengikuti adaptasi bahasa Indonesia yang telah divalidasi (Sharfina & Santoso, 2016). Jika proposal §3.2.4 menyebut instrumen lain, pakai instrumen itu.

Berikan kepada peserta **setelah** semua tugas selesai, sebelum pertanyaan terbuka dibahas panjang. Minta peserta menjawab dengan cepat, sesuai kesan pertama, dan tidak melewatkan satu pernyataan pun.

> Lingkari angka yang paling sesuai: **1 = sangat tidak setuju**, **5 = sangat setuju**.

| No | Pernyataan | 1 | 2 | 3 | 4 | 5 |
|---|---|---|---|---|---|---|
| 1 | Saya berpikir akan menggunakan sistem ini lagi. | ○ | ○ | ○ | ○ | ○ |
| 2 | Saya merasa sistem ini rumit untuk digunakan. | ○ | ○ | ○ | ○ | ○ |
| 3 | Saya merasa sistem ini mudah digunakan. | ○ | ○ | ○ | ○ | ○ |
| 4 | Saya membutuhkan bantuan dari orang lain atau teknisi dalam menggunakan sistem ini. | ○ | ○ | ○ | ○ | ○ |
| 5 | Saya merasa fitur-fitur sistem ini berjalan dengan semestinya. | ○ | ○ | ○ | ○ | ○ |
| 6 | Saya merasa ada banyak hal yang tidak konsisten (tidak serasi) pada sistem ini. | ○ | ○ | ○ | ○ | ○ |
| 7 | Saya merasa orang lain akan memahami cara menggunakan sistem ini dengan cepat. | ○ | ○ | ○ | ○ | ○ |
| 8 | Saya merasa sistem ini membingungkan. | ○ | ○ | ○ | ○ | ○ |
| 9 | Saya merasa tidak ada hambatan dalam menggunakan sistem ini. | ○ | ○ | ○ | ○ | ○ |
| 10 | Saya perlu membiasakan diri terlebih dahulu sebelum menggunakan sistem ini. | ○ | ○ | ○ | ○ | ○ |

### Cara menghitung skor SUS

Untuk setiap peserta:

- Pernyataan **ganjil** (1, 3, 5, 7, 9): kontribusi = jawaban − 1
- Pernyataan **genap** (2, 4, 6, 8, 10): kontribusi = 5 − jawaban
- **Skor SUS = (jumlah 10 kontribusi) × 2,5**, sehingga rentangnya 0–100.

Rumus lengkapnya:

```
SUS = 2,5 × [ (Q1 − 1) + (5 − Q2) + (Q3 − 1) + (5 − Q4) + (Q5 − 1)
            + (5 − Q6) + (Q7 − 1) + (5 − Q8) + (Q9 − 1) + (5 − Q10) ]
```

Contoh: jawaban 4, 2, 5, 1, 4, 2, 4, 2, 4, 3 → kontribusi 3, 3, 4, 4, 3, 3, 3, 3, 3, 2 = 31 → SUS = 31 × 2,5 = **77,5**.

| Peserta | Q1 | Q2 | Q3 | Q4 | Q5 | Q6 | Q7 | Q8 | Q9 | Q10 | Jumlah kontribusi | Skor SUS |
|---|---|---|---|---|---|---|---|---|---|---|---|---|
| P1 | | | | | | | | | | | | |
| P2 | | | | | | | | | | | | |
| P3 | | | | | | | | | | | | |
| **Rata-rata** | | | | | | | | | | | | |

**Menafsirkan skor** (Bangor, Kortum & Miller, 2009; Sauro, 2011). Rata-rata SUS dari ratusan penelitian adalah **68**.

| Skor SUS | Nilai | Tafsiran |
|---|---|---|
| ≥ 80,3 | A | Sangat baik |
| 68 – 80,2 | B–C | Baik, di atas rata-rata |
| 51 – 67,9 | D | Cukup, perlu perbaikan |
| < 51 | F | Buruk |

Dengan hanya 2–3 peserta, laporkan skor tiap peserta dan rata-ratanya apa adanya, tanpa uji statistik. Skor SUS tidak sama dengan persentase.

## 7. Log temuan untuk T7.3

Setiap masalah, kebingungan atau usulan dicatat satu baris. Setelah sesi, **setiap baris dijadikan satu issue GitHub** dengan templat [*Temuan uji pengguna*](../../.github/ISSUE_TEMPLATE/temuan-uji-pengguna.md) (GitHub → *Issues* → *New issue* → *Temuan uji pengguna*), lalu nomor issue ditulis kembali di kolom "Issue". T7.3 memperbaiki issue-issue itu dan menguji ulang.

**Tingkat keparahan:**

- **Kritis**: tugas tidak bisa diselesaikan, atau data salah (stok, uang, status).
- **Mayor**: tugas selesai, tetapi dengan bantuan, salah berulang, atau jauh melewati batas waktu.
- **Minor**: hambatan kecil: label membingungkan, tombol sulit ditemukan, teks salah.
- **Saran**: usulan peserta yang bukan kesalahan. Periksa dulu apakah masih dalam ruang lingkup proposal (CLAUDE.md §2 "Never build").

| No | Tanggal | Peserta (peran) | Tugas | Halaman / URL | Apa yang terjadi | Yang diharapkan | Kasus BB atau kutipan peserta | Tingkat | Issue | Status |
|---|---|---|---|---|---|---|---|---|---|---|
| 1 | | | | | | | | | # | Baru |
| 2 | | | | | | | | | # | |
| 3 | | | | | | | | | # | |
| 4 | | | | | | | | | # | |
| 5 | | | | | | | | | # | |

Status: `Baru` → `Diperbaiki` (PR T7.3 digabung) → `Diuji ulang` (diperiksa lagi bersama peserta atau dengan kasus BB terkait) → `Ditutup`. Temuan yang tidak diperbaiki (misalnya di luar ruang lingkup) ditutup dengan alasan tertulis di issue-nya.

Setelah perbaikan T7.3, jalankan ulang regresi: `node docs/testing/black-box.run.js` dan `npm run screens`. Keduanya membutuhkan `php artisan migrate:fresh --seed`, dan seeding ulang di antara keduanya, karena uji black-box mengubah data.

## 8. Ringkasan hasil (untuk BAB IV)

| Tugas | Peserta | Berhasil sendiri | Dengan bantuan | Gagal | Rata-rata waktu | Rata-rata kesalahan |
|---|---|---|---|---|---|---|
| A1 Masuk | 1 | | | | | |
| A2 Stok masuk 5 ton | 1 | | | | | |
| A3 Kirim penawaran | 1 | | | | | |
| A4 Jadwalkan pengiriman | 1 | | | | | |
| A5 Catat berangkat | 1 | | | | | |
| A6 Pembayaran sebagian | 1 | | | | | |
| A7 Laporan PDF | 1 | | | | | |
| P1 Masuk | 2 | | | | | |
| P2 Cek stok | 2 | | | | | |
| P3 Buat pesanan | 2 | | | | | |
| P4 Setujui penawaran | 2 | | | | | |
| P5 Cek pengiriman | 1 | | | | | |

- **Tingkat keberhasilan** = tugas berhasil sendiri ÷ semua percobaan tugas × 100%.
- **Skor SUS rata-rata**: ____ (nilai ____).
- **Jumlah temuan**: Kritis ____, Mayor ____, Minor ____, Saran ____; diperbaiki di T7.3: ____.

**Pustaka**

- Bangor, A., Kortum, P., & Miller, J. (2009). Determining what individual SUS scores mean: Adding an adjective rating scale. *Journal of Usability Studies, 4*(3), 114–123.
- Brooke, J. (1996). SUS: A "quick and dirty" usability scale. Dalam P. W. Jordan dkk. (Ed.), *Usability Evaluation in Industry* (hlm. 189–194). Taylor & Francis.
- Sauro, J. (2011). *A Practical Guide to the System Usability Scale*. Measuring Usability LLC.
- Sharfina, Z., & Santoso, H. B. (2016). An Indonesian adaptation of the System Usability Scale (SUS). *2016 International Conference on Advanced Computer Science and Information Systems (ICACSIS)*, 145–148.
