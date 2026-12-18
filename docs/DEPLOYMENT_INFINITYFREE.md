# Panduan & Pemeriksaan Kesiapan Deployment — InfinityFree

Dokumen ini merupakan panduan deployment langkah demi langkah serta daftar pemeriksaan kesiapan produksi To-Do List Web App pada shared hosting **InfinityFree**, mengacu pada [PRD_ToDo_List_Web_App.md](PRD_ToDo_List_Web_App.md), [ERD_ToDo_List_Web_App.md](ERD_ToDo_List_Web_App.md), dan [DEVELOPMENT_RULES.md](DEVELOPMENT_RULES.md).

---

## 1. Ringkasan Pemeriksaan Kesiapan (11 Aspek)

| No. | Aspek | Status Saat Ini | Catatan & Hal yang Harus Diperhatikan |
| --- | --- | --- | --- |
| 1 | **Kompatibilitas PHP** | Siap (**PHP 8.0+**) | Kode kompatibel mulai PHP 8.0 (`str_starts_with`/`str_contains`, union types, `redirectTo(): void`). Pastikan versi PHP di VistaPanel/Control Panel InfinityFree diatur ke PHP 8.x (disarankan 8.1 / 8.2 / 8.3) dan ekstensi `pdo_mysql`, `mbstring`, `curl`, `openssl` aktif. |
| 2 | **Kompatibilitas MySQL/MariaDB** | Siap | [schema.sql](../database/schema.sql) memakai `InnoDB`, `utf8mb4`, `utf8mb4_unicode_ci`, tanpa `CREATE DATABASE` / `USE` agar kompatibel dengan phpMyAdmin InfinityFree. `connection.php` menyinkronkan zona waktu via offset numerik (`SET time_zone = '+07:00'`) yang tidak memerlukan tabel `mysql.time_zone_name`. |
| 3 | **Struktur Direktori Hosting** | Siap (Wajib Uji Hosting) | InfinityFree memakai `/htdocs/` sebagai document root dan umumnya membatasi akses PHP ke luar `/htdocs/` (`open_basedir`). Jika `config/`, `src/`, `public/`, dan `.htaccess` diunggah ke `/htdocs/`, `.htaccess` root sudah mengarahkan akses `/` ke `public/index.php` (`DirectoryIndex` & `RewriteRule`). Jangan mengunggah folder `tests/` dan file `.env` dev lokal ke produksi. |
| 4 | **Konfigurasi Database** | Siap | Menggunakan PDO singleton (`getPdoConnection`) per request untuk menghemat batas koneksi (`max_user_connections`) InfinityFree, dengan `EMULATE_PREPARES => false` dan `ERRMODE_EXCEPTION`. |
| 5 | **Environment Variables / Config Hosting** | Siap (Dual-Mode) | InfinityFree tidak menyediakan UI injeksi env Docker. `config/config.php` mendukung `.env` maupun file fallback `config/local.php` (keduanya diabaikan oleh `.gitignore`). Untuk shared hosting, penggunaan `config/local.php` di folder `config/` yang terproteksi `.htaccess` lebih andal. |
| 6 | **Keamanan File Konfigurasi** | Siap (Wajib Uji HTTP) | `.gitignore` melindungi `.env`, `.env.*`, `config/local.php`, `config/production.php`. Tidak ada kredensial asli di repository. Proteksi HTTP diterapkan berlapis via `.htaccess` root (`mod_rewrite` + `^\.`) serta `config/.htaccess`, `src/.htaccess`, dan `database/.htaccess` (`Require all denied`). Setelah unggah, wajib uji bahwa `/config/local.php`, `/.env`, dan `/src/bootstrap.php` mengembalikan `403` atau `404`. |
| 7 | **`.htaccess`** | Siap (Wajib Uji Hosting) | `.htaccess` root menonaktifkan `Indexes`, memblokir seluruh file/folder bertitik (`^\.`), memblokir akses langsung ke `^(config|src|database|docs|tests)(/|$)` (`[F,L]`), serta mengarahkan `/` ke `public/index.php`. Perlu diuji langsung pada Apache InfinityFree. |
| 8 | **Pengaturan Session** | Siap (Wajib Uji Hosting) | `src/auth/session.php` mengaktifkan `use_strict_mode=1`, `use_only_cookies=1`, `HttpOnly`, `SameSite=Lax`, dan `Secure` adaptif. Jika session di InfinityFree cepat hilang, periksa konfigurasi `session.save_path` di cPanel/PHP settings. |
| 9 | **HTTPS** | Adaptif | `isHttpsRequest()` memeriksa `HTTPS`, port `443`, dan `HTTP_X_FORWARDED_PROTO` (untuk reverse proxy/Cloudflare SSL). Pastikan tidak terjadi login loop jika domain masih HTTP atau memakai Flexible SSL. |
| 10 | **Koneksi Telegram Bot API** | Siap di Kode (Wajib Uji Hosting) | `sendTelegramApiMessage()` memakai `cURL` HTTPS (`timeout 5s`, `connect_timeout 3s`, `SSL_VERIFYPEER=true`). **Harus diuji langsung** apakah hosting mengizinkan koneksi keluar ke `https://api.telegram.org` dan memiliki CA certificate bundle yang valid. |
| 11 | **External Scheduler** | Risiko Tinggi di InfinityFree | Endpoint `public/actions/scheduler_reminders.php` dilindungi header `X-Scheduler-Secret` atau `Authorization: Bearer ...`. Pada Apache CGI/FastCGI, header `Authorization` sering dipotong oleh server — gunakan `X-Scheduler-Secret`. Selain itu, proteksi anti-bot JS challenge InfinityFree berisiko memblokir request dari layanan cron eksternal. |

---

## 2. Fitur Hosting yang Tidak Boleh Diasumsikan & Wajib Diuji Langsung

1. **Versi PHP Aktual & Ekstensi:** Pastikan PHP 8.x (minimal 8.0, disarankan 8.1+) serta `pdo_mysql` dan `curl` aktif.
2. **Dukungan `.htaccess` (`mod_rewrite` & `Require all denied`):** Pastikan folder `config/`, `src/`, `database/`, `docs/` benar-benar tidak dapat diakses lewat URL.
3. **Pembatasan `open_basedir`:** Uji apakah file di `public/` dapat meng-`require` folder `src/` dan `config/` di dalam `/htdocs/`.
4. **Outbound HTTPS ke `api.telegram.org`:** Uji pengiriman pesan uji Telegram dari halaman Pengaturan langsung di server InfinityFree.
5. **Aksesibilitas Endpoint External Scheduler:** Uji pemanggilan `POST` ke `public/actions/scheduler_reminders.php` dari luar (mis. `curl` dari mesin berbeda atau layanan cron eksternal) dengan header `X-Scheduler-Secret` — periksa apakah mendapat respons JSON `200` atau tertahan halaman anti-bot HTML/JS challenge InfinityFree.
6. **Stabilitas Session & Cookie `Secure`:** Uji login → pindah halaman → refresh → logout pada domain HTTPS/HTTP aktual.

---

## 3. Langkah-Langkah Deployment ke InfinityFree

### Langkah 1 — Verifikasi Lingkungan Hosting di Control Panel
1. Masuk ke Client Area / VistaPanel InfinityFree.
2. Buka **Select PHP Version** dan pastikan versi aktif PHP 8.x (minimal 8.0, disarankan 8.1 / 8.2 / 8.3).
3. Catat detail **MySQL Database Name**, **MySQL Username**, **MySQL Password**, dan **MySQL Hostname** (bukan `127.0.0.1` pada InfinityFree, melainkan host seperti `sqlXXX.infinityfree.com`).

### Langkah 2 — Buat Database & Impor Skema
1. Buat database baru melalui **MySQL Databases** di VistaPanel.
2. Buka **phpMyAdmin** untuk database tersebut.
3. Impor file [database/schema.sql](../database/schema.sql) dan pastikan ke-6 tabel (`users`, `categories`, `tasks`, `user_settings`, `notification_logs`, `notification_deliveries`) terbuat dengan engine `InnoDB` dan charset `utf8mb4`.

### Langkah 3 — Siapkan Konfigurasi Produksi (Tanpa Mengubah Repo)
Buat file `config/local.php` hanya di komputer lokal untuk diunggah ke server (atau langsung melalui File Manager hosting; **jangan commit ke Git**):

```php
<?php

return [
    'app' => [
        'name' => 'To-Do List Web App',
        'env' => 'production',
        'debug' => false,
        'timezone' => 'Asia/Jakarta',
        'allow_registration' => true, // ubah ke false setelah akun utama dibuat bila diinginkan
        'base_url' => 'https://domain-anda.infinityfreeapp.com',
    ],
    'db' => [
        'host' => 'sqlXXX.infinityfree.com',
        'port' => 3306,
        'name' => 'if0_xxxxxxxx_todolist',
        'user' => 'if0_xxxxxxxx',
        'pass' => 'ISI_PASSWORD_DB_HOSTING',
        'charset' => 'utf8mb4',
    ],
    'telegram' => [
        'bot_token' => 'ISI_BOT_TOKEN_JIKA_DIAKTIFKAN',
        'scheduler_secret' => 'ISI_RANDOM_SECRET_MIN_32_KARAKTER',
        'max_retry_attempts' => 3,
    ],
];
```

### Langkah 4 — Unggah Berkas ke `/htdocs/`
1. Unggah melalui FTP (FileZilla) atau File Manager ke `/htdocs/`:
   - `config/` (termasuk `config/.htaccess` dan `config/local.php` di server)
   - `src/` (termasuk `src/.htaccess`)
   - `public/` (termasuk `public/.htaccess`)
   - `.htaccess` (dari root proyek)
2. **Jangan unggah** folder `tests/`, `.git/`, atau file `.env` lokal pengembangan.
3. Setelah terunggah, akses ke `https://domain-anda/` akan diarahkan oleh `.htaccess` root ke `public/index.php`.

### Langkah 5 — Verifikasi Keamanan Awal & Buat Akun Utama
1. Buka URL `https://domain-anda/config/local.php` dan `https://domain-anda/src/bootstrap.php` — wajib gagal (`403 Forbidden` / `404`).
2. Buka `https://domain-anda/public/pages/register.php`, buat akun utama Anda.
3. Jika aplikasi hanya untuk penggunaan pribadi, ubah `'allow_registration' => false` pada `config/local.php` di server agar pendaftaran baru tertutup (`FR-01`).

### Langkah 6 — Uji & Konfigurasi Telegram + External Scheduler (Opsional Phase 2)
1. Login, buka halaman **Pengaturan**, masukkan `Telegram Chat ID`, centang aktifkan Telegram, simpan, lalu klik **Kirim Pesan Uji Telegram**.
2. Uji akses endpoint `https://domain-anda/public/actions/scheduler_reminders.php` dari luar dengan header `X-Scheduler-Secret: <secret>`.
3. Jika endpoint mengembalikan `200 OK {"ok":true,...}`, daftarkan ke layanan external scheduler (mis. cron-job.org). Jika diblokir anti-bot JS challenge InfinityFree, jangan andalkan external cron di hosting gratis tersebut (gunakan in-app reminder & notifikasi berbasis aksi, atau evaluasi hosting yang mendukung akses API/cron tanpa JS challenge).

---

## 4. Checklist Deployment

- [ ] Versi PHP di InfinityFree terverifikasi PHP 8.x (minimal 8.0, disarankan 8.1+; `pdo_mysql` & `curl` aktif).
- [ ] Database MySQL dibuat dan [schema.sql](../database/schema.sql) berhasil diimpor (`InnoDB`, `utf8mb4`).
- [ ] Kredensial DB, `TELEGRAM_BOT_TOKEN`, dan `SCHEDULER_SECRET` hanya disimpan di server (`config/local.php` / `.env`), tidak ada di repository Git.
- [ ] File `.htaccess` (root, `config/`, `src/`, `public/`) terunggah dan akses langsung ke `/config/`, `/src/`, `/database/`, serta `/.env` mengembalikan `403`/`404`.
- [ ] Mode debug produksi nonaktif (`'debug' => false` pada `config/local.php`, atau `APP_DEBUG=false` pada `.env`) agar `display_errors` mati.
- [ ] `allow_registration` diatur sesuai kebijakan setelah akun utama dibuat.
- [ ] HTTPS aktif dan cookie session bekerja tanpa login loop.

---

## 5. Daftar Pengujian Akhir Pasca-Deployment (Server Aktual)

1. **Keamanan & Paparan Konfigurasi:**
   - [ ] Akses langsung ke `/config/local.php`, `/config/config.php`, `/src/bootstrap.php`, `/.htaccess` ditolak (`403`/`404`).
   - [ ] Akses `/public/pages/dashboard.php` tanpa login diarahkan ke `/public/pages/login.php`.
2. **Autentikasi & Session:**
   - [ ] Registrasi akun baru berhasil, lalu registrasi ulang ditolak bila `allow_registration = false`.
   - [ ] Login berhasil, session bertahan antar halaman, dan logout (`POST`) mengakhiri sesi.
3. **CRUD Tugas MVP & Phase 2:**
   - [ ] Tambah tugas dengan dan tanpa kategori/deadline berhasil.
   - [ ] Tugas aktif tampil sebelum tugas selesai; toggle status memperbarui `completed_at`.
   - [ ] Edit tugas dan filter `Semua` / `Aktif` / `Selesai` berfungsi.
   - [ ] Hapus kategori tidak menghapus tugas (`category_id` menjadi `NULL`).
   - [ ] Banner pengingat deadline menampilkan tugas aktif overdue/hari ini dan tidak menandai tugas selesai sebagai overdue.
   - [ ] Uji dua akun berbeda memastikan isolasi data lintas akun tetap terjaga.
4. **Telegram & External Scheduler:**
   - [ ] Pesan uji Telegram dari halaman Pengaturan terkirim dan tercatat `SUCCESS` di `notification_logs`.
   - [ ] Pemanggilan `scheduler_reminders.php` tanpa header secret ditolak (`403`).
   - [ ] Pemanggilan `scheduler_reminders.php` dari luar dengan `X-Scheduler-Secret` valid mengembalikan `200` JSON (memastikan tidak terblokir JS challenge) dan pemanggilan kedua tidak mengirim duplikat.
5. **Responsivitas:**
   - [ ] Uji tampilan di HP dan desktop memastikan seluruh tombol dan form mudah digunakan tanpa overflow horizontal.
