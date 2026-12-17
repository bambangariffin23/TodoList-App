# Aturan Pengembangan Proyek — To-Do List Web App

Dokumen ini menjadi pedoman teknis dan tata kelola pengembangan To-Do List Web App agar implementasi konsisten dengan [PRD_ToDo_List_Web_App.md](PRD_ToDo_List_Web_App.md) dan [ERD_ToDo_List_Web_App.md](ERD_ToDo_List_Web_App.md).

---

## 1. Governance & Baseline

1. **Dokumen Acuan:** `PRD_ToDo_List_Web_App.md` dan `ERD_ToDo_List_Web_App.md` adalah baseline versi 1.0.
2. **Larangan Perubahan Sepihak:** Jangan mengubah PRD/ERD, menambah fitur di luar tahap aktif, atau membuat asumsi bisnis sendiri saat menemukan konflik/ketidakjelasan — tandai dan minta keputusan pemilik proyek terlebih dahulu.
3. **Pengembangan Bertahap:** Kerjakan MVP terlebih dahulu hingga lolos verifikasi keamanan dan acceptance criteria sebelum memulai Phase 2.

---

## 2. Arsitektur & Pemisahan Lapisan Kode

Setiap komponen wajib berada di direktori sesuai tanggung jawabnya:

- `config/`: Konfigurasi aplikasi, loader `.env` dengan fallback shared hosting, koneksi DB, session, kebijakan registrasi, dan integrasi Phase 2. **Tanpa kredensial produksi.**
- `src/database/`: Koneksi PDO dan utilitas query/transaksi.
- `src/auth/`: Registrasi, login, logout, manajemen session, CSRF token, dan proteksi halaman privat.
- `src/tasks/`: Logika bisnis dan query data tugas (MVP & Phase 2).
- `src/categories/`: Logika bisnis dan query data kategori (Phase 2).
- `src/notifications/`: Pengingat dalam aplikasi, Telegram Bot API client, pencatatan log, dan idempotensi pengiriman (Phase 2).
- `src/helpers/`: Validasi input, HTML escaping, redirect, dan penanganan waktu `Asia/Jakarta`.
- `public/pages/`: Tampilan/halaman antarmuka (`HTML`/`PHP` template ringan). Tidak boleh berisi query SQL langsung.
- `public/actions/`: Endpoint handler `POST` untuk mutasi data (autentikasi, CRUD, dll.) yang mendelegasikan logika ke `src/`.
- `public/assets/`: File statis `css/` dan `js/`.
- `database/`: Skrip migrasi SQL bertahap (`migrations/`) dan data uji (`seeds/`).
- `tests/`: Pengujian unit, integrasi, dan keamanan.

---

## 3. Standar Keamanan Wajib (`NFR-01`)

1. **Akses Database:** Wajib menggunakan **PDO prepared statements** (`ATTR_EMULATE_PREPARES => false`). Dilarang menyusun query SQL dengan konkatenasi input pengguna.
2. **Password:** Wajib hash dengan `password_hash()` dan verifikasi dengan `password_verify()`. Password asli tidak boleh disimpan atau dicatat di log.
3. **Session Hardening:**
   - Wajib regenerasi session ID (`session_regenerate_id(true)`) setiap login berhasil.
   - Cookie session wajib menggunakan `HttpOnly` dan `SameSite` (`Lax` atau `Strict`), serta flag `Secure` ketika HTTPS tersedia.
   - Setiap halaman privat dan action terautentikasi wajib memeriksa session aktif terlebih dahulu.
4. **CSRF Protection:** Seluruh operasi pengubah data (logout, tambah, edit, toggle status, hapus tugas, kelola kategori, pengaturan Telegram) wajib memakai metode `POST` dan divalidasi dengan CSRF token.
5. **Isolasi Data Lintas Akun (`FR-08`):** `user_id` selalu diambil dari session tervalidasi, bukan dari input request/URL. Seluruh query baca, ubah, dan hapus wajib membatasi data dengan `user_id` pemilik dan memvalidasi kepemilikan di server.
6. **XSS Prevention:** Seluruh output dinamis yang ditampilkan ke HTML wajib di-escape menggunakan `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`.
7. **Kerahasiaan Kredensial:** Kredensial DB, `TELEGRAM_BOT_TOKEN`, dan `SCHEDULER_SECRET` hanya disimpan di `.env` / konfigurasi server (di luar webroot) dan dilarang keras muncul di Git, tabel pengguna, HTML, JavaScript, atau URL.
8. **Penanganan Error (`NFR-06`):** Pesan kesalahan ke pengguna harus bersifat umum dan aman — dilarang menampilkan stack trace, detail query SQL, atau kredensial.

---

## 4. Standar Database & Waktu

1. **Engine & Charset:** Gunakan `InnoDB` dan `utf8mb4` pada seluruh tabel.
2. **Tipe Kunci:** Primary key dan foreign key menggunakan `BIGINT UNSIGNED`.
3. **Zona Waktu (`FR-10`):** Zona waktu default aplikasi adalah `Asia/Jakarta`. Simpan `DATETIME` dan lakukan perhitungan deadline secara konsisten antara PHP dan MySQL/MariaDB.
4. **Migrasi Bertahap:** Semua perubahan struktur tabel dikelola sebagai skrip SQL bernomor urut di `database/migrations/`.

---

## 5. Standar Performa & Hosting InfinityFree (`NFR-02`, PRD 5.2)

1. **Tanpa Background Worker & Polling:** Jangan menggunakan daemon permanen, cron internal hosting, atau polling JavaScript berfrekuensi tinggi.
2. **Efisiensi Query:** Minimalkan jumlah query per request, manfaatkan indeks yang dirancang di ERD, dan hindari pola query N+1.
3. **Integrasi Eksternal (Phase 2):**
   - Panggilan HTTP keluar ke Telegram Bot API wajib menggunakan timeout pendek dan penanganan kegagalan yang tidak merusak alur utama pengguna.
   - Endpoint untuk External Scheduler wajib memvalidasi secret token dan menerapkan mekanisme idempotensi (`notification_deliveries`) agar tidak terjadi pengiriman duplikat.
4. **Portabilitas Lingkungan:** Kode harus mendukung pembacaan konfigurasi dari environment variables (Docker/lokal) dengan fallback konfigurasi yang sesuai untuk shared hosting InfinityFree.

---

## 6. Standar Frontend & Kode

1. **Responsif (`NFR-03`):** Antarmuka HTML5/CSS3 harus mobile-friendly untuk smartphone, tablet, laptop, dan desktop, dengan pembedaan visual yang jelas antara tugas aktif dan selesai.
2. **JavaScript Ringan:** Gunakan JS secukupnya (misalnya konfirmasi hapus dan UX ringan) tanpa dependensi framework berat.
3. **Anti-Duplikasi (`NFR-04`):** Gunakan helper bersama untuk koneksi PDO, CSRF, autentikasi, validasi, dan escaping; hindari penyalinan blok logika yang sama di banyak file.

---

## 7. Alur Kerja & Definition of Done

1. Pastikan setiap tahap dikerjakan sesuai urutan roadmap dan hanya dimulai setelah prasyarat sebelumnya siap.
2. Jangan menandai fitur atau tahap sebagai selesai hanya karena kode sudah ditulis.
3. **Definition of Done:** Implementasi sesuai PRD & ERD, kode bersih tanpa duplikasi, seluruh pengujian relevan (termasuk audit keamanan/isolasi data) dijalankan setelah perubahan terakhir, dan hasilnya dilaporkan secara faktual.
