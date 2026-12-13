# Panduan pemasangan (deployment) SIM Distribusi Jagung

Panduan ini menjelaskan cara memasang aplikasi di server sungguhan untuk UD Prasetya, langkah demi langkah. Ada dua jalur:

- **Jalur A: VPS Ubuntu 24.04.** Disarankan. Semua langkah di jalur ini sudah diuji di Ubuntu 24.04 dengan Nginx, PHP 8.3-FPM dan MySQL 8.0 (lihat [Catatan pengujian](#catatan-pengujian-panduan-ini)).
- **Jalur B: hosting cPanel.** Untuk hosting bersama (*shared hosting*) Indonesia yang menyediakan pilihan versi PHP.

Bagian [C](#c-untuk-kedua-jalur) berlaku untuk keduanya: memperbarui versi, mengatasi masalah, email, cadangan dan pemulihan, serta daftar periksa serah terima.

Perintah ditulis untuk disalin apa adanya. Ganti nilai contoh berikut dengan nilai Anda sendiri:

| Contoh di panduan | Artinya |
|---|---|
| `jagung.example.co.id` | Nama domain aplikasi |
| `simjagung` | Pengguna sistem (Linux) yang menjalankan aplikasi, dan juga nama pengguna MySQL |
| `/srv/sim-distribusi-jagung` | Folder aplikasi di VPS |
| `sim_distribusi_jagung` | Nama database |
| `GANTI-SANDI-DB` | Kata sandi database (buat yang panjang dan acak) |

> Simbol `$` di awal baris tidak ikut diketik. Perintah yang diawali `sudo` dijalankan oleh pengguna yang boleh menjadi root (pengguna login Anda di VPS).

## Kebutuhan

| Komponen | Versi | Catatan |
|---|---|---|
| PHP | 8.3 atau lebih baru | Ekstensi: `bcmath`, `mbstring`, `xml` (dom), `intl`, `zip`, `gd`, `pdo_mysql`, `curl`, `fileinfo`. `bcmath` **wajib** (perhitungan uang dan berat, sudah tercantum di `composer.json`). `zip` + `xml` + `gd` dipakai ekspor Excel dan PDF. `intl` dipakai format rupiah. |
| MySQL | 8.0 atau lebih baru | MariaDB 10.11+ juga bisa. |
| Composer | 2.x | Untuk memasang pustaka PHP. |
| Node.js | 22 | **Hanya** untuk membangun berkas CSS/JS (`npm run build`). Tidak perlu berjalan di server; bisa dibangun di laptop lalu folder `public/build` diunggah. |
| Web server | Nginx atau Apache | Folder yang dibuka ke publik **hanya** `public/`. |

---

## A. VPS Ubuntu 24.04

### A1. Pasang paket sistem

```bash
sudo apt update
sudo apt install -y nginx mysql-server cron git unzip \
  php8.3-fpm php8.3-cli php8.3-mysql php8.3-bcmath php8.3-mbstring \
  php8.3-xml php8.3-intl php8.3-zip php8.3-gd php8.3-curl composer
```

Periksa bahwa semua ekstensi aktif (harus muncul sembilan baris):

```bash
php -m | grep -iE '^(bcmath|mbstring|xml|dom|intl|zip|gd|pdo_mysql|curl)$'
```

> Ekstensi `bcmath` tidak terpasang bawaan di Ubuntu. Tanpa paket `php8.3-bcmath`, `composer install` menolak berjalan (`ext-bcmath is missing`).

**Node.js (pilih salah satu):**

- *Di server:* pasang Node 22 dari NodeSource:
  ```bash
  curl -fsSL https://deb.nodesource.com/setup_22.x | sudo -E bash -
  sudo apt install -y nodejs
  ```
- *Di laptop:* lewati langkah ini; nanti jalankan `npm ci && npm run build` di laptop dan unggah folder `public/build` ke server (lihat A7).

Firewall (disarankan):

```bash
sudo ufw allow OpenSSH
sudo ufw allow 'Nginx Full'
sudo ufw enable
```

### A2. Buat database dan pengguna MySQL

```bash
sudo mysql
```

Lalu di dalam MySQL:

```sql
CREATE DATABASE sim_distribusi_jagung CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'simjagung'@'localhost' IDENTIFIED BY 'GANTI-SANDI-DB';
GRANT ALL PRIVILEGES ON sim_distribusi_jagung.* TO 'simjagung'@'localhost';
FLUSH PRIVILEGES;
EXIT;
```

Pengguna ini hanya berhak atas satu database itu. Jangan pakai `root` untuk aplikasi.

### A3. Buat pengguna sistem khusus aplikasi

Aplikasi dijalankan oleh pengguna `simjagung`, bukan `root` dan bukan `www-data`. Jika aplikasi dibobol, penyerang tidak langsung menguasai seluruh server.

```bash
sudo adduser --disabled-password --gecos "" simjagung
sudo mkdir -p /srv/sim-distribusi-jagung
sudo chown simjagung:simjagung /srv/sim-distribusi-jagung
```

### A4. Ambil kode aplikasi

```bash
sudo -u simjagung git clone https://github.com/aguswirayasa/sim-distribusi-jagung.git /srv/sim-distribusi-jagung
```

Repositori privat butuh akses: buat *deploy key* (`sudo -u simjagung ssh-keygen -t ed25519`, tempel isi `~simjagung/.ssh/id_ed25519.pub` di GitHub → Settings → Deploy keys) lalu clone dengan alamat `git@github.com:aguswirayasa/sim-distribusi-jagung.git`. Cara lain: unggah berkas zip rilis dan ekstrak ke folder itu, lalu `sudo chown -R simjagung:simjagung /srv/sim-distribusi-jagung`.

Untuk rilis tertentu, misalnya `v1.0.0`: `sudo -u simjagung git -C /srv/sim-distribusi-jagung checkout v1.0.0`.

### A5. Pasang pustaka PHP

```bash
cd /srv/sim-distribusi-jagung
sudo -u simjagung composer install --no-dev --optimize-autoloader --prefer-dist --no-interaction
```

`--no-dev` tidak memasang alat pengembangan (Pest, Pint, Breeze, Faker). Data demo membutuhkan Faker, jadi data demo memang tidak bisa dan tidak boleh dimuat di server produksi.

### A6. Isi berkas `.env`

```bash
cd /srv/sim-distribusi-jagung
sudo -u simjagung cp .env.example .env
sudo chmod 640 .env
sudo -u simjagung nano .env
```

Ubah baris-baris ini (baris lain biarkan seperti di `.env.example`):

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://jagung.example.co.id
APP_TIMEZONE=Asia/Makassar

LOG_STACK=daily
LOG_LEVEL=warning

DB_HOST=127.0.0.1
DB_DATABASE=sim_distribusi_jagung
DB_USERNAME=simjagung
DB_PASSWORD="GANTI-SANDI-DB"

SESSION_SECURE_COOKIE=true
QUEUE_CONNECTION=sync

SEED_ADMIN_EMAIL=email-pemilik@contoh.co.id
SEED_ADMIN_PASSWORD="sandi-admin-yang-kuat"
```

Penjelasan singkat:

- `APP_ENV=production` dan `APP_DEBUG=false` **wajib**. Dengan `APP_DEBUG=true`, setiap galat menampilkan isi `.env` (termasuk kata sandi database) kepada pengunjung.
- `APP_URL` memakai `https://` dan tanpa garis miring di akhir. Tautan atur ulang kata sandi dibuat dari nilai ini.
- `SESSION_SECURE_COOKIE=true` membuat cookie login hanya dikirim lewat HTTPS. Pasang HTTPS dulu (A12); selama situs masih `http://`, isi `false` agar bisa login.
- `LOG_STACK=daily` membuat satu berkas log per hari dan menghapus yang lebih tua dari 14 hari (`LOG_DAILY_DAYS`).
- Tulis kata sandi di antara tanda kutip ganda jika mengandung spasi, `#` atau `"` (tulis `"` sebagai `\"`). Hindari `$` di kata sandi: di dalam kutip ganda, `$` dibaca sebagai variabel.
- `QUEUE_CONNECTION=sync`: lihat [A13](#a13-antrean-queue-cukup-sync).
- Pengaturan email (`MAIL_*`): lihat [C3](#c3-email-lupa-kata-sandi).

### A7. Kunci aplikasi, database, akun admin, berkas CSS/JS

```bash
cd /srv/sim-distribusi-jagung
sudo -u simjagung php artisan key:generate --force
sudo -u simjagung php artisan migrate --force
sudo -u simjagung php artisan db:seed --class=AdminSeeder --force
```

- `key:generate` mengisi `APP_KEY`. Jalankan **sekali saja**. Mengganti kunci nanti membuat semua pengguna keluar (logout).
- `--force` diperlukan karena Laravel meminta konfirmasi di lingkungan produksi.
- `AdminSeeder` membuat (atau memperbarui) akun admin dari `SEED_ADMIN_EMAIL` dan `SEED_ADMIN_PASSWORD` (minimal 8 karakter). Seeder ini membaca `.env` secara langsung, jadi jalankan **sebelum** `config:cache` (A9).
- Data demo **tidak** dimuat. `DatabaseSeeder` hanya memanggil `DemoSeeder` jika `APP_ENV=local` (lihat `database/seeders/DatabaseSeeder.php`). Sudah diperiksa: `php artisan db:seed --force` di produksi hanya membuat akun admin, dan tabel pelanggan, pesanan dan pengaturan tetap kosong.

Setelah akun admin jadi, **hapus baris `SEED_ADMIN_PASSWORD`** dari `.env` (atau kosongkan) agar kata sandi tidak tersimpan di server.

**`storage:link` tidak diperlukan.** Perintah itu hanya untuk disk `public` (berkas yang boleh dibuka siapa saja). Aplikasi ini tidak memakai disk `public`. Bukti transfer disimpan di disk privat `local` (`storage/app/private/payment-proofs`) dan hanya bisa dibuka lewat aplikasi, setelah login, oleh admin atau pembeli pemilik pesanan. Jangan membuat tautan ke folder `private`.

**Berkas CSS/JS.** Jika Node ada di server:

```bash
sudo -u simjagung npm ci --no-audit --no-fund
sudo -u simjagung npm run build
sudo -u simjagung rm -rf node_modules
```

Jika dibangun di laptop: jalankan `npm ci && npm run build` di laptop, lalu salin folder `public/build` ke `/srv/sim-distribusi-jagung/public/build` (misalnya dengan `scp -r public/build simjagung@server:/srv/sim-distribusi-jagung/public/`). Tanpa folder ini, setiap halaman galat dengan pesan *Vite manifest not found*.

### A8. Izin berkas

```bash
cd /srv/sim-distribusi-jagung
sudo chown -R simjagung:simjagung .
sudo find . -type d -exec chmod 755 {} +
sudo find . -type f -not -path './vendor/bin/*' -exec chmod 644 {} +
sudo chmod 640 .env
sudo chmod -R ug+rwX storage bootstrap/cache
```

Yang harus bisa ditulis aplikasi hanya `storage/` (log, sesi berkas, cache tampilan, font PDF, bukti transfer) dan `bootstrap/cache/`. PHP-FPM berjalan sebagai `simjagung` (A10), pemilik folder itu. Nginx (`www-data`) cukup membaca `public/`.

### A9. Cache produksi

```bash
cd /srv/sim-distribusi-jagung
sudo -u simjagung php artisan config:cache
sudo -u simjagung php artisan route:cache
sudo -u simjagung php artisan view:cache
sudo -u simjagung php artisan event:cache
```

(Keempatnya sekaligus: `php artisan optimize`.) **Setiap kali `.env` diubah, jalankan `config:cache` lagi**, karena setelah konfigurasi di-cache, `.env` tidak dibaca lagi.

### A10. Pool PHP-FPM khusus

Buat `/etc/php/8.3/fpm/pool.d/simjagung.conf`:

```bash
sudo nano /etc/php/8.3/fpm/pool.d/simjagung.conf
```

```ini
[simjagung]
user = simjagung
group = simjagung
listen = /run/php/php8.3-fpm-simjagung.sock
listen.owner = www-data
listen.group = www-data
listen.mode = 0660
pm = dynamic
pm.max_children = 10
pm.start_servers = 2
pm.min_spare_servers = 1
pm.max_spare_servers = 3
php_admin_value[upload_max_filesize] = 10M
php_admin_value[post_max_size] = 12M
php_admin_value[memory_limit] = 256M
```

Batas unggah penting: bukti transfer boleh sampai **4 MB**, sedangkan bawaan PHP hanya 2 MB. Tanpa baris ini, foto bukti transfer dari ponsel sering gagal diunggah.

```bash
sudo php-fpm8.3 -t
sudo systemctl restart php8.3-fpm
```

### A11. Nginx

```bash
sudo nano /etc/nginx/sites-available/sim-distribusi-jagung
```

```nginx
server {
    listen 80;
    listen [::]:80;
    server_name jagung.example.co.id;
    root /srv/sim-distribusi-jagung/public;

    index index.php;
    charset utf-8;
    client_max_body_size 12m;

    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    location /build/ {
        expires 1y;
        add_header Cache-Control "public, immutable";
        try_files $uri =404;
    }

    error_page 404 /index.php;

    location ~ ^/index\.php(/|$) {
        fastcgi_pass unix:/run/php/php8.3-fpm-simjagung.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_hide_header X-Powered-By;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }

    location ~ \.php$ {
        return 404;
    }
}
```

- `client_max_body_size 12m`: bawaan Nginx hanya 1 MB, terlalu kecil untuk bukti transfer.
- Hanya `index.php` yang dijalankan PHP; berkas tersembunyi (`.env`, `.git`) ditolak.

```bash
sudo ln -s /etc/nginx/sites-available/sim-distribusi-jagung /etc/nginx/sites-enabled/
sudo rm -f /etc/nginx/sites-enabled/default
sudo nginx -t
sudo systemctl reload nginx
```

Arahkan DNS domain (rekaman `A`) ke alamat IP VPS. Buka `http://jagung.example.co.id`; halaman depan harus tampil, dan `http://jagung.example.co.id/up` menjawab 200.

### A12. HTTPS dengan Let's Encrypt (certbot)

```bash
sudo apt install -y certbot python3-certbot-nginx
sudo certbot --nginx -d jagung.example.co.id --redirect
sudo certbot renew --dry-run
```

Certbot menambahkan sertifikat ke blok server di atas dan mengalihkan `http` ke `https`. Sertifikat diperpanjang otomatis oleh *timer* systemd (`systemctl list-timers | grep certbot`).

Setelah HTTPS jalan, pastikan `.env` berisi `APP_URL=https://…` dan `SESSION_SECURE_COOKIE=true`, lalu:

```bash
sudo -u simjagung php artisan config:cache
```

### A13. Antrean (queue): cukup `sync`

Tidak ada pekerjaan yang diantrekan di aplikasi ini. Notifikasi dalam aplikasi ditulis langsung ke tabel `notifications` saat permintaan berlangsung (`OrderNotification::via()` hanya `database`, tanpa `ShouldQueue`). Email atur ulang kata sandi juga dikirim langsung. Karena itu `QUEUE_CONNECTION=sync` sudah cukup, dan **tidak perlu** `queue:work`, Supervisor atau Redis.

### A14. Cron untuk penjadwal (wajib)

Penawaran harga yang lewat masa berlakunya ditandai kedaluwarsa oleh perintah `offers:expire`, yang dijadwalkan **setiap jam** (`routes/console.php`). Penjadwal Laravel hanya berjalan jika cron memanggil `schedule:run` setiap menit.

```bash
sudo crontab -u simjagung -e
```

Tambahkan satu baris:

```cron
* * * * * cd /srv/sim-distribusi-jagung && php artisan schedule:run >> /dev/null 2>&1
```

Periksa:

```bash
sudo -u simjagung php artisan schedule:list
# 0 * * * *  php artisan offers:expire ...... Next Due: 29 menit dari sekarang
```

Jadwal ini memakai `withoutOverlapping()`, yang membutuhkan penyimpan *cache* yang mendukung kunci (*lock*). Bawaan aplikasi `CACHE_STORE=database` sudah mendukungnya: kuncinya disimpan di tabel `cache_locks`, yang dibuat oleh migrasi `0001_01_01_000001_create_cache_table`. Jangan ganti ke `CACHE_STORE=array`.

Cara memastikan cron berjalan: lihat [C5](#c5-daftar-periksa-serah-terima-h75).

### A15. Selesai

Buka `https://jagung.example.co.id/login` dan masuk dengan akun admin. Lanjutkan ke [daftar periksa serah terima](#c5-daftar-periksa-serah-terima-h75) dan [cadangan harian](#c4-cadangan-dan-pemulihan).

---

## B. Hosting cPanel

Nama menu bisa sedikit berbeda antarpenyedia hosting. Pilih paket yang menyediakan **PHP 8.3**, **MySQL 8 atau MariaDB 10.11+**, **Cron Jobs** dan sebaiknya **Terminal/SSH**.

### B1. Pilih PHP 8.3 dan ekstensinya

- **MultiPHP Manager**: centang domain → pilih `PHP 8.3 (ea-php83)` → *Apply*.
- **Select PHP Version** (hosting CloudLinux): pilih `8.3`, lalu di tab *Extensions* centang `bcmath`, `mbstring`, `intl`, `zip`, `gd`, `pdo_mysql`, `mysqlnd`, `xml`, `dom`, `fileinfo`, `curl`. Simpan.
- **MultiPHP INI Editor** (atau tab *Options* di Select PHP Version): `upload_max_filesize = 10M`, `post_max_size = 12M`, `memory_limit = 256M`. Bukti transfer boleh sampai 4 MB, sedangkan bawaan PHP hanya 2 MB.

PHP untuk baris perintah (Terminal, cron) bisa berbeda versinya dari PHP situs. Pakai jalur lengkap PHP 8.3, biasanya `/opt/cpanel/ea-php83/root/usr/bin/php` (cPanel EasyApache) atau `/opt/alt/php83/usr/bin/php` (CloudLinux). Periksa dengan `/opt/cpanel/ea-php83/root/usr/bin/php -v`. Di bawah ini jalur itu ditulis `PHP83`.

### B2. Taruh aplikasi di luar `public_html`

Folder aplikasi diletakkan di **luar** folder web, misalnya `/home/USERCPANEL/sim-distribusi-jagung`. **Jangan pernah** mengekstrak seluruh aplikasi ke dalam `public_html`: jika aturan `.htaccess` gagal, `.env` (berisi kata sandi database) bisa diunduh siapa saja.

Lalu arahkan domain ke folder `public/`. Pilih salah satu cara:

1. **Disarankan, untuk subdomain atau domain tambahan** (misalnya `jagung.example.co.id`): menu **Domains** → *Create A New Domain* (atau *Manage*) → isi *Document Root* dengan `sim-distribusi-jagung/public`.
2. **Domain utama yang document root-nya terkunci di `public_html`, dan hosting mengizinkan symlink:** lewat Terminal:
   ```bash
   mv ~/public_html ~/public_html.lama
   ln -s ~/sim-distribusi-jagung/public ~/public_html
   ```
3. **Tanpa symlink (alternatif `public_html`):** salin **isi** folder `sim-distribusi-jagung/public/` (termasuk `.htaccess` dan folder `build/`) ke `public_html/`, lalu ubah `public_html/index.php` menjadi:
   ```php
   <?php

   use Illuminate\Foundation\Application;
   use Illuminate\Http\Request;

   define('LARAVEL_START', microtime(true));

   if (file_exists($maintenance = __DIR__.'/../sim-distribusi-jagung/storage/framework/maintenance.php')) {
       require $maintenance;
   }

   require __DIR__.'/../sim-distribusi-jagung/vendor/autoload.php';

   /** @var Application $app */
   $app = require_once __DIR__.'/../sim-distribusi-jagung/bootstrap/app.php';

   // public_html layout: tell Laravel where the public files are (Vite manifest).
   $app->usePublicPath(__DIR__);

   $app->handleRequest(Request::capture());
   ```
   Dengan cara ini, setiap kali memperbarui versi, folder `public/build` yang baru juga harus disalin lagi ke `public_html/build`.

### B3. Database dan pengguna MySQL

Menu **MySQL Database Wizard**:

1. Nama database, misalnya `jagung` → cPanel menjadikannya `USERCPANEL_jagung`.
2. Nama pengguna, misalnya `jagung` → `USERCPANEL_jagung`, dengan kata sandi acak yang panjang (pakai *Password Generator*).
3. Hak akses: **ALL PRIVILEGES** → *Next Step*.

Di `.env`: `DB_HOST=localhost`, `DB_DATABASE=USERCPANEL_jagung`, `DB_USERNAME=USERCPANEL_jagung`, `DB_PASSWORD="…"`.

### B4. Unggah kode

**Dengan Terminal/SSH** (menu *Terminal*, atau `ssh USERCPANEL@domain`):

```bash
cd ~
git clone https://github.com/aguswirayasa/sim-distribusi-jagung.git
cd sim-distribusi-jagung
PHP83 $(which composer) install --no-dev --optimize-autoloader --prefer-dist --no-interaction
cp .env.example .env && chmod 640 .env
nano .env                                     # isi seperti A6, dengan nilai B3
PHP83 artisan key:generate --force
PHP83 artisan migrate --force
PHP83 artisan db:seed --class=AdminSeeder --force
PHP83 artisan optimize
```

Jika `composer` tidak tersedia, unduh ke folder rumah: `PHP83 -r "copy('https://getcomposer.org/installer', 'composer-setup.php');" && PHP83 composer-setup.php && rm composer-setup.php`, lalu pakai `PHP83 ~/composer.phar install …`. Node biasanya tidak ada di cPanel: bangun CSS/JS di laptop (`npm ci && npm run build`) dan unggah folder `public/build` lewat File Manager.

**Tanpa Terminal (hanya File Manager):**

1. Di laptop (PHP 8.3 dan Node 22), di folder hasil clone:
   ```bash
   composer install --no-dev --optimize-autoloader --prefer-dist
   npm ci && npm run build
   php artisan key:generate --show      # salin hasilnya untuk APP_KEY
   ```
2. Buat zip dari seluruh folder **kecuali** `node_modules/`, `.git/` dan `.env`. Folder `vendor/` dan `public/build/` harus ikut.
3. Di cPanel → **File Manager** → folder rumah → *Upload* zip → *Extract* ke `sim-distribusi-jagung`.
4. Salin `.env.example` menjadi `.env`, edit (*Edit*) seperti A6, dan tempel `APP_KEY` dari langkah 1.
5. Jalankan perintah artisan sekali lewat **Cron Jobs** (lihat kotak di bawah).

> **Menjalankan perintah sekali tanpa Terminal.** Di **Cron Jobs**, tambahkan tugas *Once Per Minute* dengan perintah:
> ```
> cd /home/USERCPANEL/sim-distribusi-jagung && PHP83 artisan migrate --force > /home/USERCPANEL/artisan-hasil.txt 2>&1 && PHP83 artisan db:seed --class=AdminSeeder --force >> /home/USERCPANEL/artisan-hasil.txt 2>&1 && PHP83 artisan optimize >> /home/USERCPANEL/artisan-hasil.txt 2>&1
> ```
> Tunggu satu sampai dua menit, buka `artisan-hasil.txt` di File Manager untuk melihat hasilnya, lalu **hapus tugas cron itu** agar tidak berjalan terus.

Izin berkas: folder `storage` dan `bootstrap/cache` harus bisa ditulis (di cPanel, PHP berjalan sebagai pengguna cPanel sendiri, jadi izin 755 untuk folder dan 644 untuk berkas sudah cukup). `.env` sebaiknya 640 atau 600.

### B5. Cron di cPanel

Menu **Cron Jobs** → *Add New Cron Job* → *Common Settings*: **Once Per Minute (`* * * * *`)**. Perintah:

```
cd /home/USERCPANEL/sim-distribusi-jagung && PHP83 artisan schedule:run >> /dev/null 2>&1
```

(Ganti `PHP83` dengan jalur lengkap dari B1.) Jika hosting hanya mengizinkan cron setiap 5 atau 15 menit, itu masih cukup: `offers:expire` berjalan pada menit ke-0 setiap jam, dan menit ke-0 termasuk dalam jadwal tiap 5 atau 15 menit.

### B6. HTTPS dengan AutoSSL

Menu **SSL/TLS Status** → centang domain → *Run AutoSSL*. Setelah sertifikat terbit, aktifkan **Domains** → *Force HTTPS Redirect*. Lalu di `.env`: `APP_URL=https://…`, `SESSION_SECURE_COOKIE=true`, dan jalankan `PHP83 artisan config:cache` (lewat Terminal atau cron sekali jalan).

### B7. Jika `proc_open` / `exec` dimatikan hosting

Beberapa hosting mematikan fungsi `proc_open`, `exec`, `shell_exec` (lihat `disable_functions` di *Select PHP Version* → *Options*, atau buat berkas `phpinfo()` sementara lalu hapus lagi).

- **Penjadwal tidak bisa berjalan.** `schedule:run` menjalankan setiap tugas sebagai proses terpisah lewat `proc_open`. Sudah diuji: dengan `proc_open` dimatikan, perintah itu gagal (*The Process class relies on proc_open*). Penggantinya, panggil perintahnya langsung dari cron, **setiap jam**:
  ```
  0 * * * * cd /home/USERCPANEL/sim-distribusi-jagung && PHP83 artisan offers:expire >> /dev/null 2>&1
  ```
  `offers:expire` tidak membutuhkan `proc_open` (sudah diuji).
- **Composer** butuh `proc_open` untuk beberapa operasi. Bangun folder `vendor/` di laptop dan unggah (cara *tanpa Terminal* di B4).
- Bagian aplikasi lain (halaman, PDF, Excel, unggah bukti) tidak memakai `exec` atau `proc_open`.
- Skrip cadangan (`scripts/backup.sh`) dijalankan cron lewat `bash`, bukan lewat PHP, jadi tidak terpengaruh. Yang dibutuhkan hanya perintah `mysqldump`, `gzip` dan `tar` di server.

---

## C. Untuk kedua jalur

### C1. Memperbarui ke versi baru

```bash
cd /srv/sim-distribusi-jagung              # cPanel: cd ~/sim-distribusi-jagung, dan "php" = PHP83
sudo -u simjagung bash scripts/backup.sh    # cadangan dulu
sudo -u simjagung php artisan down          # mode perawatan: pengunjung melihat halaman 503
sudo -u simjagung git pull                  # atau: git fetch --tags && git checkout v1.0.1
sudo -u simjagung composer install --no-dev --optimize-autoloader --prefer-dist --no-interaction
sudo -u simjagung php artisan migrate --force
sudo -u simjagung npm ci --no-audit --no-fund && sudo -u simjagung npm run build && sudo -u simjagung rm -rf node_modules
                                            # atau unggah public/build hasil build di laptop
sudo -u simjagung php artisan optimize      # config, route, view, event cache baru
sudo systemctl reload php8.3-fpm            # mengosongkan OPcache (VPS saja)
sudo -u simjagung php artisan up
```

Di cPanel, perintah-perintah ini dijalankan tanpa `sudo -u simjagung` dan dengan `PHP83` sebagai pengganti `php`. Di cPanel tanpa Terminal: unggah zip versi baru (dengan `vendor/` dan `public/build/` dari laptop), timpa berkas lama (jangan menimpa `.env` dan `storage/`), lalu jalankan `migrate --force` dan `optimize` lewat cron sekali jalan.

**DomPDF:** `config/dompdf.php` sudah di-*publish* ke repositori (subsetting font aktif). Jika suatu saat `barryvdh/laravel-dompdf` dinaikkan versinya, bandingkan `vendor/barryvdh/laravel-dompdf/config/dompdf.php` dengan `config/dompdf.php`; opsi baru dari paket tidak otomatis masuk dan perlu digabung sendiri.

### C2. Mengatasi masalah

| Gejala | Penyebab dan solusi |
|---|---|
| **"500 Server Error"** tanpa rincian | Wajar dengan `APP_DEBUG=false`. Rinciannya ada di log: `storage/logs/laravel-YYYY-MM-DD.log` (dengan `LOG_STACK=daily`) atau `storage/logs/laravel.log`. Di VPS: `sudo tail -n 50 /srv/sim-distribusi-jagung/storage/logs/laravel-$(date +%F).log`; juga `/var/log/nginx/error.log`. Di cPanel: File Manager, atau menu *Errors*. **Jangan** menyalakan `APP_DEBUG=true` di situs yang terbuka untuk umum. |
| Log: `Permission denied` / `failed to open stream` di `storage` atau `bootstrap/cache` | Izin berkas. Ulangi A8. Penyebab umum: perintah artisan dijalankan sebagai `root` sehingga berkas cache dimiliki root. Selalu pakai `sudo -u simjagung php artisan …`, lalu `sudo chown -R simjagung:simjagung storage bootstrap/cache`. |
| `No application encryption key has been specified.` | `APP_KEY` kosong. Jalankan `php artisan key:generate --force` lalu `php artisan config:cache`. Jangan membuat kunci baru jika situs sudah dipakai. |
| Perubahan `.env` tidak berpengaruh | Konfigurasi masih dari cache lama. Jalankan `php artisan config:cache` (atau `php artisan optimize:clear` lalu `php artisan optimize`). |
| `Vite manifest not found at: …/public/build/manifest.json` | CSS/JS belum dibangun atau tidak terunggah. Jalankan `npm ci && npm run build` (A7), atau unggah `public/build`. Pada tata letak `public_html` (B2 cara 3), salin juga `build/` ke `public_html/` dan pastikan ada `usePublicPath(__DIR__)` di `index.php`. |
| `SQLSTATE[HY000] [1045] Access denied` | `DB_USERNAME`/`DB_PASSWORD` salah, atau kata sandi mengandung `#`/spasi tanpa tanda kutip. Perbaiki `.env`, lalu `config:cache`. |
| `SQLSTATE[HY000] [2002]` | MySQL mati atau `DB_HOST` salah. VPS: `sudo systemctl status mysql`, pakai `DB_HOST=127.0.0.1`. cPanel: `DB_HOST=localhost`. |
| Setelah login kembali ke halaman login, atau `419 Page Expired` | Situs dibuka lewat `http://` padahal `SESSION_SECURE_COOKIE=true`. Pasang HTTPS (A12/B6), atau sementara isi `false` lalu `config:cache`. Pastikan juga `APP_URL` sama persis dengan alamat yang dibuka. |
| Unggah bukti transfer gagal (`413 Request Entity Too Large`, atau "gagal diunggah") | Batas unggah terlalu kecil. Nginx: `client_max_body_size 12m` (A11). PHP: `upload_max_filesize`/`post_max_size` (A10 atau B1). |
| Penawaran yang lewat masa berlaku tidak berubah menjadi kedaluwarsa | Cron tidak berjalan. Periksa `crontab -u simjagung -l` (VPS) atau menu Cron Jobs (cPanel), lalu jalankan `php artisan schedule:run` manual dan lihat hasilnya. Lihat juga B7. |
| `nginx: [emerg] socket() [::]:80 failed (97: Address family not supported)` | Server tanpa IPv6. Hapus baris `listen [::]:80;` dari blok server. |
| PDF laporan galat atau font rusak | Folder `storage/fonts` harus bisa ditulis (A8). DomPDF menyimpan cache font di sana. |

### C3. Email (lupa kata sandi)

Email hanya dipakai untuk satu hal: tautan **Lupa kata sandi** (fitur bawaan Breeze). Notifikasi pesanan, penawaran, pengiriman dan pembayaran tampil **di dalam aplikasi** (ikon lonceng), tidak lewat email.

**Perilaku bawaan (`MAIL_MAILER=log`):** email tidak dikirim, tetapi ditulis ke log. Dengan `LOG_LEVEL=warning` seperti disarankan untuk produksi, email itu bahkan **tidak tercatat sama sekali**. Sudah diuji: halaman tetap menampilkan "Kami sudah mengirim surel…" dan token tersimpan di tabel `password_reset_tokens`, tetapi tidak ada email yang terkirim maupun tercatat. Jadi tanpa SMTP, fitur *Lupa kata sandi* **tidak berfungsi** bagi pengguna.

**Dengan SMTP** (dari penyedia hosting, misalnya akun email `noreply@domain` di cPanel → *Email Accounts* → *Connect Devices*, atau layanan email lain):

```dotenv
MAIL_MAILER=smtp
MAIL_SCHEME=smtps            # untuk port 465 (SSL). Untuk port 587 (STARTTLS) isi null
MAIL_HOST=mail.example.co.id
MAIL_PORT=465
MAIL_USERNAME=noreply@example.co.id
MAIL_PASSWORD="sandi-email"
MAIL_FROM_ADDRESS="noreply@example.co.id"
MAIL_FROM_NAME="${APP_NAME}"
```

Lalu `php artisan config:cache`. Email dikirim langsung saat tombol ditekan (tanpa antrean), dengan subjek *Setel ulang kata sandi Anda*, dan tautannya memakai `APP_URL`. Jika SMTP salah atur, pengguna melihat galat 500 saat meminta tautan; rinciannya ada di log. Satu email hanya bisa diminta sekali per 60 detik ("Harap tunggu sebelum mencoba lagi").

**Jika pemilik tidak punya SMTP:** aplikasi belum punya tombol "atur ulang kata sandi pembeli" untuk admin. Penggantinya, orang yang punya akses server mengganti kata sandi dari baris perintah, lalu memberi tahu pembeli lewat WhatsApp:

```bash
cd /srv/sim-distribusi-jagung
sudo -u simjagung php artisan tinker --execute="\$u = App\Models\User::where('email', 'pembeli@contoh.com')->firstOrFail(); \$u->password = 'SandiSementara-123'; \$u->save(); echo 'Kata sandi diganti untuk '.\$u->email;"
```

(Sudah diuji: pembeli bisa langsung masuk dengan kata sandi baru.) Minta pembeli segera menggantinya sendiri di menu **Profil**. Di cPanel tanpa Terminal, perintah yang sama bisa dijalankan sekali lewat Cron Jobs (B4). Untuk akun admin, cukup isi `SEED_ADMIN_PASSWORD` baru di `.env` dan jalankan `php artisan config:clear && php artisan db:seed --class=AdminSeeder --force && php artisan config:cache`, lalu hapus lagi baris itu.

### C4. Cadangan dan pemulihan

Setelah buku catatan kertas tidak dipakai lagi, database inilah satu-satunya catatan usaha. Skrip `scripts/backup.sh` membuat dua berkas setiap kali berjalan:

| Berkas | Isi |
|---|---|
| `sim-distribusi-jagung_db_YYYY-MM-DD_HHMMSS.sql.gz` | Seluruh database (`mysqldump --single-transaction --routines --triggers`), dikompres gzip |
| `sim-distribusi-jagung_bukti_YYYY-MM-DD_HHMMSS.tar.gz` | Semua foto/PDF bukti transfer (`storage/app/private/payment-proofs`). Tanpa berkas ini, pemulihan kehilangan semua bukti transfer. |

Yang dilakukan skrip:

- Cadangan yang lebih tua dari **14 hari** dihapus (bisa diubah dengan `KEEP_DAYS`). Penghapusan hanya dilakukan setelah cadangan baru berhasil, jadi cadangan lama tidak ikut terhapus saat dump gagal.
- Skrip **gagal dengan keras** (kode keluar bukan 0, tulisan `GAGAL` di log) jika `mysqldump` gagal, hasil dump kosong (tidak ada `CREATE TABLE`) atau terpotong (tidak ada penanda `Dump completed`), atau arsip rusak. Berkas setengah jadi dihapus.
- Semua kejadian dicatat di `BACKUP_DIR/backup.log`.
- Berkas cadangan dibuat dengan izin 600 (hanya pemiliknya yang bisa membaca).
- Dua cadangan tidak bisa berjalan bersamaan (kunci `flock`).

**Kredensial.** Nama database, host, port dan pengguna dibaca dari `.env` aplikasi. Kata sandinya diambil dari `~/.my.cnf` (izin 600) jika berkas itu ada; jika tidak, dari `DB_PASSWORD` di `.env`, yang ditulis ke berkas sementara berizin 600 lalu dihapus. Kata sandi **tidak pernah** muncul di baris perintah (yang bisa dilihat pengguna lain lewat `ps`) dan tidak ditulis di skrip. Skrip menolak berjalan jika `~/.my.cnf` bisa dibaca orang lain.

Disarankan membuat `~/.my.cnf`, karena berkas ini juga dipakai perintah `mysql` saat pemulihan:

```bash
sudo -u simjagung bash -c 'umask 077; cat > ~/.my.cnf' <<'EOF'
[client]
user=simjagung
password="GANTI-SANDI-DB"
host=127.0.0.1
EOF
```

(cPanel: buat berkas `.my.cnf` di folder rumah dengan File Manager, isi `user`/`password` dari B3 tanpa baris `host`, lalu ubah izinnya menjadi `600` lewat *Permissions*.)

**Pengaturan (opsional, lewat variabel lingkungan):**

| Variabel | Bawaan | Arti |
|---|---|---|
| `APP_DIR` | folder di atas `scripts/` | Folder aplikasi |
| `BACKUP_DIR` | `~/backups/sim-distribusi-jagung` | Tempat cadangan. Harus **di luar** folder web. |
| `KEEP_DAYS` | `14` | Jumlah hari cadangan yang disimpan |
| `LOG_FILE` | `BACKUP_DIR/backup.log` | Berkas log |

**Uji sekali dengan tangan:**

```bash
sudo -u simjagung bash /srv/sim-distribusi-jagung/scripts/backup.sh
# 2026-12-13 02:44:38 Mulai cadangan database 'sim_distribusi_jagung' (kredensial dari /home/simjagung/.my.cnf).
# 2026-12-13 02:44:38 OK database: /home/simjagung/backups/sim-distribusi-jagung/sim-distribusi-jagung_db_2026-12-13_024438.sql.gz (8.0K).
# 2026-12-13 02:44:38 OK bukti transfer: /home/simjagung/backups/sim-distribusi-jagung/sim-distribusi-jagung_bukti_2026-12-13_024438.tar.gz (1 file).
# 2026-12-13 02:44:38 Selesai. 0 cadangan lebih tua dari 14 hari dihapus.
```

**Jadwalkan setiap hari** (misalnya pukul 02.00 WITA, saat aplikasi sepi). Zona waktu cron mengikuti zona waktu server; periksa dengan `timedatectl` (atau atur dengan `sudo timedatectl set-timezone Asia/Makassar`).

- VPS: `sudo crontab -u simjagung -e`, tambahkan:
  ```cron
  0 2 * * * /bin/bash /srv/sim-distribusi-jagung/scripts/backup.sh >> /dev/null 2>&1
  ```
- cPanel: **Cron Jobs** → *Once Per Day* (ubah jam ke `2`) → perintah:
  ```
  /bin/bash /home/USERCPANEL/sim-distribusi-jagung/scripts/backup.sh >> /dev/null 2>&1
  ```

Keluaran dibuang karena semuanya sudah ada di `backup.log`. Periksa log sesekali: `tail ~/backups/sim-distribusi-jagung/backup.log`.

**Simpan salinan di tempat lain.** Cadangan di server yang sama ikut hilang jika servernya rusak. Paling sedikit seminggu sekali, unduh berkas cadangan terbaru (`.sql.gz` dan `.tar.gz`) ke laptop atau Google Drive pemilik, atau lewat File Manager di cPanel. Di VPS, salin dulu ke folder rumah pengguna login Anda, lalu unduh dengan `scp` atau WinSCP:

```bash
sudo install -o "$USER" -m 600 /home/simjagung/backups/sim-distribusi-jagung/*_2026-12-13_* ~/
# lalu di laptop: scp USERLOGIN@server:'sim-distribusi-jagung_*' .
```

#### Memulihkan (restore)

Semua perintah di bawah memakai `~/.my.cnf` di atas, jadi kata sandi tidak perlu diketik. Ganti nama berkas dengan cadangan yang dipilih.

**1. Uji pemulihan ke database percobaan** (disarankan sebulan sekali, untuk memastikan cadangan benar-benar bisa dipakai):

```bash
# VPS: buat database percobaan dan beri akses ke simjagung
sudo mysql -e "CREATE DATABASE sim_uji_pulih CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; GRANT ALL PRIVILEGES ON sim_uji_pulih.* TO 'simjagung'@'localhost';"
# (cPanel: buat database USERCPANEL_ujipulih lewat MySQL Databases dan tambahkan pengguna aplikasi dengan ALL PRIVILEGES)

# Folder cadangan hanya bisa dibuka simjagung, jadi perintahnya dijalankan sebagai simjagung
sudo -u simjagung bash -c "gunzip -c ~/backups/sim-distribusi-jagung/sim-distribusi-jagung_db_2026-12-13_024438.sql.gz | mysql sim_uji_pulih"

# Bandingkan jumlah baris beberapa tabel penting
for t in users customers orders price_offers shipments stock_movements payments; do
  printf '%-16s %6s %6s\n' $t \
    "$(sudo -u simjagung mysql -N -e "SELECT COUNT(*) FROM sim_distribusi_jagung.$t")" \
    "$(sudo -u simjagung mysql -N -e "SELECT COUNT(*) FROM sim_uji_pulih.$t")"
done

sudo mysql -e "DROP DATABASE sim_uji_pulih;"
```

**2. Pemulihan sungguhan** (database rusak, terhapus, atau pindah server):

```bash
cd /srv/sim-distribusi-jagung
sudo -u simjagung php artisan down

# a. Database: isi database (kosong atau lama) dengan cadangan
sudo -u simjagung bash -c "gunzip -c ~/backups/sim-distribusi-jagung/sim-distribusi-jagung_db_2026-12-13_024438.sql.gz | mysql sim_distribusi_jagung"

# b. Bukti transfer: ekstrak ke storage/app/private (membuat folder payment-proofs/)
sudo -u simjagung tar -xzf /home/simjagung/backups/sim-distribusi-jagung/sim-distribusi-jagung_bukti_2026-12-13_024438.tar.gz \
  -C /srv/sim-distribusi-jagung/storage/app/private

sudo -u simjagung php artisan optimize
sudo -u simjagung php artisan up
```

Dump berisi `DROP TABLE IF EXISTS` untuk setiap tabel, jadi bisa langsung ditimpakan ke database lama. Di server baru, buat dulu database dan penggunanya (A2/B3) dan pasang aplikasinya (A3–A11, tanpa `migrate` dan `AdminSeeder`), lalu pulihkan. Jika `APP_KEY` di server baru berbeda, semua pengguna hanya perlu login ulang; tidak ada data yang dienkripsi dengan kunci itu. Meski begitu, simpan salinan `.env` (terutama `APP_KEY`) di tempat aman.

Buka satu pesanan yang punya bukti transfer dan klik *Lihat bukti* untuk memastikan bukti kembali.

### C5. Daftar periksa serah terima (H7.5)

Lakukan bersama pemilik saat aplikasi diserahkan:

- [ ] **Akun admin sungguhan.** Masuk dengan akun dari `AdminSeeder`. Ganti nama di **Profil**, pakai email pemilik dan kata sandi yang kuat (minimal 12 karakter, bukan tanggal lahir). Pastikan `SEED_ADMIN_PASSWORD` sudah dihapus dari `.env` di server.
- [ ] **Pengaturan** (menu *Pengaturan*):
  - profil usaha: nama, pemilik, alamat, telepon/WhatsApp, email (tampil di surat jalan dan laporan);
  - rekening bank untuk transfer pembeli;
  - kabupaten tujuan pengiriman;
  - batas stok menipis (kg);
  - masa berlaku penawaran (hari).
- [ ] **Stok awal.** *Persediaan* → *Catat stok masuk* dengan jumlah jagung di gudang hari ini (catatan: "Stok awal").
- [ ] **Kendaraan dan pengemudi** sungguhan dimasukkan.
- [ ] **Data demo tidak ada.** Halaman *Pelanggan* dan *Pesanan* kosong (tidak ada baris bertanda `DATA DEMO`).
- [ ] **Cron berjalan.** `sudo -u simjagung php artisan schedule:list` menampilkan `offers:expire`. Untuk bukti bahwa cron benar-benar memanggilnya: tunggu lewat menit ke-0 suatu jam, lalu jalankan `journalctl -u cron --since "1 hour ago" | grep simjagung` (VPS; atau `sudo grep CRON /var/log/syslog | tail` jika ada rsyslog), atau di cPanel ubah sementara keluaran cron dari `/dev/null` ke `/home/USERCPANEL/cron.txt` dan lihat isinya setelah lewat menit ke-0.
- [ ] **Cadangan pertama.** Jalankan `scripts/backup.sh` sekali dengan tangan, pastikan dua berkas muncul dan log berisi `OK`. Pastikan cron harian terpasang. Unduh satu salinan ke laptop pemilik.
- [ ] **Uji pemulihan** ke database percobaan sekali (C4 langkah 1).
- [ ] **HTTPS.** Alamat `http://` dialihkan ke `https://` dan ada ikon gembok di peramban.
- [ ] **Email.** Jika ada SMTP, uji *Lupa kata sandi* dengan email sungguhan. Jika tidak, jelaskan cara pengganti di C3 kepada pemilik/pengelola.
- [ ] **Skrip pengembangan.** Lihat di bawah; putuskan disimpan atau dihapus.
- [ ] Tandai rilis `v1.0.0` di GitHub.

#### Berkas khusus pengembangan

Berkas berikut hanya dipakai saat pengembangan dan pengujian. Semuanya berada di luar folder `public/`, jadi tidak bisa dibuka dari web, dan aman dibiarkan:

| Berkas/folder | Gunanya |
|---|---|
| `tests/Browser/screens.spec.js` (`npm run screens`) | Menangkap layar semua halaman |
| `docs/testing/black-box.run.js` | Menjalankan uji black-box BB-01…BB-23 lewat peramban |
| `docs/screens/`, `docs/testing/evidence/`, `docs/preview/` | Tangkapan layar dan bukti uji untuk skripsi |
| `routes/dev.php` (`/_components`) | Galeri komponen; hanya dimuat jika `APP_ENV=local` |
| `tests/` | Uji otomatis (Pest) |

Kedua skrip pengembangan **mengubah data** (mendaftar pembeli, membuat pesanan). **Jangan pernah** menjalankannya ke situs produksi. Alat `pngquant` dan `pdftoppm` hanya dipakai skrip-skrip ini, jadi tidak perlu dipasang di server. Jika server dipasang dengan `git`, biarkan saja berkas-berkas ini agar `git pull` tetap lancar. Jika dipasang dari zip, folder `docs/` dan `tests/` boleh tidak ikut diunggah.

---

## Catatan pengujian panduan ini

Jalur A diikuti apa adanya pada 13 Desember 2026 di Ubuntu 24.04.5 (PHP 8.3.6-FPM, MySQL 8.0.46, Nginx 1.24.0), ke folder `/srv/sim-distribusi-jagung` dengan `APP_ENV=production` dan keempat cache produksi aktif. Uji asap (*smoke test*) lewat peramban (Playwright) berjalan lancar tanpa galat 500 dan tanpa galat di `storage/logs`: halaman depan; login admin, simpan Pengaturan, catat stok masuk; daftar sebagai pembeli, buat pesanan, admin mengirim penawaran, pembeli menyetujui; jadwalkan, berangkatkan dan selesaikan pengiriman; catat pembayaran dengan bukti transfer 2,9 MB; pembeli membuka bukti; unduh laporan PDF dan Excel. Uji cadangan dan pemulihan juga dijalankan: jumlah baris dan *checksum* setiap tabel sama setelah pemulihan, dan bukti transfer yang dipulihkan terbuka lewat aplikasi.

Yang **tidak** bisa diuji di lingkungan uji: sertifikat Let's Encrypt sungguhan (situs dilayani lewat `http://` di localhost dengan `SESSION_SECURE_COOKIE=false`) dan jalur cPanel (tidak ada akses cPanel). Tata letak `public_html` (B2 cara 3) dan perilaku tanpa `proc_open` (B7) diuji dengan Nginx dan PHP di Ubuntu, bukan di cPanel.
