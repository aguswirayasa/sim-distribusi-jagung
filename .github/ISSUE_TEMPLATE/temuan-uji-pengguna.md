---
name: Temuan uji pengguna
about: Satu temuan dari uji pengguna H7.4 (satu issue per baris log temuan), diperbaiki di T7.3
title: "Temuan uji pengguna: "
labels: ["temuan-uji-pengguna", "T7.3"]
assignees: []
---

<!--
Satu issue untuk satu temuan, sesuai satu baris "Log temuan" di docs/testing/user-trial.md §7.
Setelah issue dibuat, tulis nomornya kembali di kolom "Issue" log temuan.
Jangan cantumkan nama asli, nomor telepon atau data pribadi peserta; pakai kode peserta (P1, P2, P3).
-->

## Temuan

- **No. log temuan:** <!-- misalnya 3 -->
- **Tanggal uji:** <!-- 2027-01-05 -->
- **Peserta:** <!-- P1 (pemilik) / P2 (pembeli) / P3 (pembeli) -->
- **Perangkat:** <!-- laptop Chrome / ponsel Android Chrome, lebar layar jika tahu -->
- **Tugas:** <!-- misalnya A4 "Jadwalkan pengiriman" -->
- **Halaman / URL:** <!-- misalnya /admin/pengiriman/jadwalkan?order=… -->

## Yang terjadi

<!-- Apa yang dilakukan peserta dan apa yang tampil di layar. Lampirkan tangkapan layar jika ada. -->

## Yang diharapkan

<!-- Apa yang seharusnya terjadi, atau yang diharapkan peserta. -->

## Dasar

<!-- Isi salah satu atau keduanya. -->

- **Kasus black-box terkait:** <!-- misalnya BB-14 (PLAN §11.1), atau "tidak ada" -->
- **Kutipan peserta:** <!-- ucapan peserta apa adanya, misalnya "Saya kira tombolnya di menu Pesanan." -->

## Tingkat keparahan

<!-- Pilih satu (definisi di docs/testing/user-trial.md §7). -->

- [ ] Kritis: tugas tidak bisa diselesaikan, atau data salah (stok, uang, status)
- [ ] Mayor: selesai dengan bantuan, salah berulang, atau jauh melewati batas waktu
- [ ] Minor: hambatan kecil (label, letak tombol, teks)
- [ ] Saran: usulan, bukan kesalahan (periksa ruang lingkup di CLAUDE.md §2)

## Hasil pengamatan

| Selesai (Ya / Bantuan / Tidak) | Waktu (mm:ss) | Batas waktu | Jumlah kesalahan |
|---|---|---|---|
| | | | |

## Perbaikan dan uji ulang (diisi saat T7.3)

- [ ] Penyebab ditemukan dan dijelaskan di PR
- [ ] Diperbaiki di PR #
- [ ] Ada uji otomatis (Pest) jika menyangkut aturan bisnis
- [ ] Diuji ulang dengan kasus BB terkait atau bersama peserta
- [ ] Log temuan diperbarui (status "Diuji ulang" / "Ditutup")
