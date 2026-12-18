# Deployment Checklist — InfinityFree

Dokumen final persiapan deployment **To-Do List Web App** (MVP + Phase 2) ke shared hosting **InfinityFree**, disusun berdasarkan hasil pemeriksaan ulang [DEPLOYMENT_INFINITYFREE.md](DEPLOYMENT_INFINITYFREE.md), [PRD_ToDo_List_Web_App.md](PRD_ToDo_List_Web_App.md), [ERD_ToDo_List_Web_App.md](ERD_ToDo_List_Web_App.md), dan struktur file aktual proyek.

---

## 1. Status Kesiapan Umum

- Seluruh implementasi MVP dan Phase 2 dinyatakan siap untuk tahap unggah dan pengujian pada server aktual.
- `.gitignore` mengabaikan `.env`, `.env.*`, `config/local.php`, dan `config/production.php` sehingga **tidak ada kredensial DB, token Telegram, maupun scheduler secret di repository**.
- `bootstrapApp()` ([src/bootstrap.php](../src/bootstrap.php)) dan [scheduler_reminders.php](../public/actions/scheduler_reminders.php) menonaktifkan `display_errors` dan `display_startup_errors` secara otomatis saat mode debug `false`.
- `startAppSession()` ([src/auth/session.php](../src/auth/session.php)) mengaktifkan `session.use_strict_mode=1`, `session.use_only_cookies=1`, `HttpOnly`, `SameSite=Lax`, dan `Secure` adaptif terhadap HTTPS/reverse proxy (`isHttpsRequest()`).

---

## 2. Daftar File yang HARUS Diunggah ke `/htdocs/`

Unggah berkas berikut ke document root `/htdocs/` dengan mempertahankan struktur foldernya:

### Root `/htdocs/`
- `.htaccess` *(mengaktifkan `Options -Indexes`, memblokir file/folder bertitik `^\.`, memblokir akses langsung ke `config/`, `src/`, `database/`, `docs/`, `tests/`, dan mengarahkan `/` ke `public/index.php`)*

### `/htdocs/config/`
- `config/.htaccess` *(proteksi berlapis `Require all denied` / `Deny from all`)*
- `config/config.php`
- `config/env.php`
- `config/local.php` *(dibuat baru di komputer lokal/File Manager server dari template tanpa di-commit ke Git)*

### `/htdocs/src/`
- `src/.htaccess` *(proteksi berlapis `Require all denied` / `Deny from all`)*
- `src/bootstrap.php`
- `src/auth/auth_service.php`
- `src/auth/csrf.php`
- `src/auth/middleware.php`
- `src/auth/session.php`
- `src/auth/settings_service.php`
- `src/categories/category_service.php`
- `src/database/connection.php`
- `src/helpers/common.php`
- `src/notifications/reminder_service.php`
- `src/notifications/telegram_service.php`
- `src/tasks/task_service.php`
- `src/views/partials/deadline_banner.php`
- `src/views/partials/flash.php`
- `src/views/partials/layout_foot.php`
- `src/views/partials/layout_head.php`
- `src/views/partials/navbar.php`
- `src/views/partials/task_form.php`
- `src/views/partials/task_list.php`

### `/htdocs/public/`
- `public/.htaccess`
- `public/index.php`
- `public/assets/css/app.css`
- `public/assets/js/app.js`
- `public/pages/login.php`
- `public/pages/register.php`
- `public/pages/dashboard.php`
- `public/pages/categories.php`
- `public/pages/task_edit.php`
- `public/pages/settings.php`
- `public/actions/login.php`
- `public/actions/register.php`
- `public/actions/logout.php`
- `public/actions/task_create.php`
- `public/actions/task_toggle.php`
- `public/actions/task_update.php`
- `public/actions/task_delete.php`
- `public/actions/category_create.php`
- `public/actions/category_rename.php`
- `public/actions/category_delete.php`
- `public/actions/settings_update.php`
- `public/actions/telegram_test.php`
- `public/actions/scheduler_reminders.php`

---

## 3. Daftar File & Folder yang TIDAK BOLEH Diunggah ke `/htdocs/`

| Item | Alasan Pengecualian |
| --- | --- |
| `.git/` & `.gitignore` | Riwayat dan metadata Git tidak boleh terekspos di hosting publik. |
| `.env` | File `.env` lokal berisi konfigurasi pengembangan (Docker/localhost) dan tidak boleh masuk produksi. |
| `.env.example` & `config/local.php.example` | File template hanya untuk persiapan lokal, tidak diperlukan di server produksi. |
| `tests/` | Skrip pengujian unit, integrasi, keamanan, dan E2E hanya untuk lingkungan pengembangan/CI. |
| `database/` | Skrip SQL ([database/schema.sql](../database/schema.sql) dan `migrations/`) diimpor lewat **phpMyAdmin**, tidak perlu berada di web server publik. |
| `docs/` & `README.md` | Dokumentasi internal (PRD, ERD, aturan pengembangan, panduan) tidak perlu dipublikasikan di webroot. |
| Seluruh file `.gitkeep` | Penanda folder kosong Git; tidak diperlukan oleh runtime PHP. |

---

## 4. Template Konfigurasi Produksi (Tanpa Kredensial Asli)

Gunakan template [config/local.php.example](../config/local.php.example) sebagai dasar pembuatan `config/local.php` di server (jangan simpan file hasil isian ke Git):

```php
<?php

declare(strict_types=1);

return [
    'app' => [
        'name' => 'To-Do List Web App',
        'env' => 'production',
        'debug' => false, // Wajib false agar display_errors tetap mati di produksi
        'timezone' => 'Asia/Jakarta',
        'allow_registration' => true, // Set ke false setelah akun utama selesai dibuat
        'base_url' => 'https://DOMAIN_ANDA.infinityfreeapp.com',
    ],
    'db' => [
        'host' => 'sqlXXX.infinityfree.com', // Hostname MySQL dari VistaPanel InfinityFree (bukan 127.0.0.1)
        'port' => 3306,
        'name' => 'if0_xxxxxxxx_todolist',
        'user' => 'if0_xxxxxxxx',
        'pass' => 'GANTI_DENGAN_PASSWORD_DB_INFINITYFREE',
        'charset' => 'utf8mb4',
    ],
    'session' => [
        'name' => 'todolist_sess',
        'lifetime' => 7200,
        'samesite' => 'Lax',
    ],
    'telegram' => [
        'bot_token' => '', // Isi hanya di server bila fitur Telegram diaktifkan
        'scheduler_secret' => '', // Isi string acak min. 32 karakter hanya di server
        'max_retry_attempts' => 3,
    ],
];
```

**Catatan Keamanan Wajib:**
- Jangan pernah memasukkan `pass`, `bot_token`, atau `scheduler_secret` ke repository Git.
- Pastikan `'env' => 'production'` dan `'debug' => false`.
- Setelah HTTPS aktif di InfinityFree, cookie session otomatis mengirim flag `Secure` (ditangani `isHttpsRequest()` pada [src/helpers/common.php](../src/helpers/common.php)).

---

## 5. Langkah Impor Database melalui phpMyAdmin InfinityFree

1. Masuk ke **VistaPanel** InfinityFree → buka menu **MySQL Databases**.
2. Buat database baru dan catat:
   - **MySQL Hostname** (contoh: `sqlXXX.infinityfree.com`)
   - **MySQL Database Name** (contoh: `if0_xxxxxxxx_todolist`)
   - **MySQL Username** & **Password**
3. Dari daftar database di VistaPanel, klik **Admin** / **phpMyAdmin** untuk database tersebut.
4. Pilih nama database Anda pada panel kiri phpMyAdmin, lalu buka tab **Import**.
5. Pilih file lokal [database/schema.sql](../database/schema.sql) (format **SQL**, character set **utf8mb4**), lalu klik **Go** / **Import**.
6. Pastikan proses impor selesai tanpa error dan keenam tabel berikut terbentuk dengan engine **InnoDB** serta collation **`utf8mb4_unicode_ci`**:
   - `users`
   - `categories`
   - `tasks`
   - `user_settings`
   - `notification_logs`
   - `notification_deliveries`

---

## 6. Checklist Eksekusi Deployment

- [ ] **PHP Hosting:** Versi PHP di VistaPanel terpasang minimal **PHP 8.0** (disarankan 8.1/8.2/8.3) dan ekstensi `pdo_mysql`, `curl`, `mbstring`, `openssl` aktif.
- [ ] **Database:** Database terbuat dan [database/schema.sql](../database/schema.sql) berhasil diimpor via phpMyAdmin (6 tabel `InnoDB`, `utf8mb4`).
- [ ] **Konfigurasi Produksi:** `config/local.php` terisi di server dengan hostname `sqlXXX.infinityfree.com`, `'env' => 'production'`, `'debug' => false`, tanpa tersimpan di repository Git.
- [ ] **Unggah Bersih:** Hanya berkas daftar unggah (bagian 2) yang diunggah ke `/htdocs/`; `.git/`, `tests/`, `.env`, `database/`, dan `docs/` tidak ikut diunggah.
- [ ] **HTTPS:** SSL/HTTPS domain aktif dan URL aplikasi dapat dibuka melalui `https://`.
- [ ] **Registrasi Awal:** Akun utama telah dibuat, lalu `'allow_registration'` di `config/local.php` diubah menjadi `false` bila aplikasi bersifat pribadi.

---

## 7. Prosedur Pengujian Setelah Upload (Server Aktual)

Jalankan pengujian berikut secara berurutan setelah berkas terunggah:

### A. Proteksi File Konfigurasi & Halaman Privat
- [ ] Buka `https://domain-anda/config/local.php`, `https://domain-anda/config/config.php`, `https://domain-anda/src/bootstrap.php`, dan `https://domain-anda/.htaccess` → wajib mengembalikan **`403 Forbidden`** atau **`404 Not Found`**.
- [ ] Buka `https://domain-anda/` → diarahkan ke `/public/pages/login.php`.
- [ ] Buka `https://domain-anda/public/pages/dashboard.php` tanpa login → diarahkan ke `/public/pages/login.php` dengan pesan peringatan.

### B. Autentikasi, Session & HTTPS
- [ ] Uji registrasi akun utama melalui `/public/pages/register.php`.
- [ ] Setelah mengubah `'allow_registration' => false`, pastikan akses `/public/pages/register.php` menolak pendaftaran baru.
- [ ] Login dengan akun terdaftar → pastikan redirect ke dashboard, refresh halaman tetap login (session stabil), dan cookie `todolist_sess` memiliki flag `HttpOnly`, `SameSite=Lax`, serta `Secure` (di HTTPS).
- [ ] Uji logout (`POST`) → sesi berakhir dan dashboard tidak lagi dapat diakses.

### C. Fungsionalitas MVP & Phase 2 + Isolasi Data
- [ ] Tambah beberapa tugas (dengan dan tanpa kategori/deadline) → tugas baru aktif dan tugas aktif tampil di atas tugas selesai.
- [ ] Selesaikan tugas (`completed_at` terisi) lalu aktifkan kembali (`completed_at` kosong).
- [ ] Edit tugas (judul, deskripsi, kategori, deadline) → perubahan tersimpan benar.
- [ ] Uji filter `Semua`, `Aktif`, dan `Selesai`.
- [ ] Hapus kategori → tugas terkait tetap ada tanpa kategori.
- [ ] Buat tugas aktif melewati deadline → banner pengingat overdue muncul; tandai tugas tersebut selesai → **tidak lagi** muncul sebagai overdue.
- [ ] Bila tersedia 2 akun uji, login dengan akun kedua dan pastikan tugas/kategori akun pertama tidak terlihat dan tidak bisa dimanipulasi.

### D. Integrasi Telegram & External Scheduler (Jika Diaktifkan)
- [ ] Di halaman **Pengaturan**, isi `Telegram Chat ID`, aktifkan notifikasi Telegram, simpan, lalu klik **Kirim Pesan Uji Telegram** → cek pesan masuk di Telegram dan status `SUCCESS` di Riwayat Pengiriman (`notification_logs`).
- [ ] Uji pemanggilan `POST` ke `https://domain-anda/public/actions/scheduler_reminders.php` **tanpa** header `X-Scheduler-Secret` → wajib mengembalikan `403`.
- [ ] Uji pemanggilan `POST` dari luar ke endpoint scheduler **dengan** header `X-Scheduler-Secret` valid → periksa apakah mengembalikan `200 OK {"ok":true,...}` (bukan halaman anti-bot JS challenge InfinityFree). Jika berhasil, uji panggilan kedua di hari yang sama untuk memastikan pesan tidak terkirim ganda.

### E. Tampilan & Responsivitas
- [ ] Uji seluruh halaman (`login`, `register`, `dashboard`, `categories`, `task_edit`, `settings`) di layar HP (~360px) dan desktop → pastikan tidak ada overflow horizontal dan seluruh tombol aksi mudah diakses.
