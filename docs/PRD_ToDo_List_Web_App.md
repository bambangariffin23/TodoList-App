# PRODUCT REQUIREMENTS DOCUMENT (PRD)

# To-Do List Web App

**Versi:** 1.0\
**Status:** Baseline pengembangan\
**Tanggal:** 17 Desember 2026\
**Platform:** Web application\
**Backend:** Native PHP 8.x\
**Database:** MySQL / MariaDB\
**Hosting utama:** InfinityFree\
**Frontend:** HTML5, CSS3, JavaScript ringan

------------------------------------------------------------------------

## 1. Product Overview

### 1.1 Deskripsi Produk

To-Do List Web App adalah aplikasi berbasis web untuk mencatat,
mengelola, memantau, dan menyelesaikan tugas harian. Aplikasi ditujukan
terutama untuk penggunaan pribadi, tetapi mendukung beberapa akun dengan
isolasi data berdasarkan pengguna.

Aplikasi harus ringan, responsif, mudah digunakan melalui laptop maupun
HP, dan dapat berjalan pada shared hosting dengan keterbatasan sumber
daya.

### 1.2 Tujuan Produk

1.  Memudahkan pencatatan tugas harian.
2.  Memantau tugas aktif dan tugas selesai.
3.  Menampilkan informasi tugas yang mendekati atau melewati deadline.
4.  Menyediakan pengingat dalam aplikasi dan melalui Telegram.
5.  Menyediakan aplikasi yang efisien untuk shared hosting.

### 1.3 Target Pengguna

-   **Pengguna utama:** individu yang mengelola aktivitas pribadi.
-   **Pengguna tambahan:** akun lain yang membutuhkan ruang tugas
    terpisah.
-   **Pemilik aplikasi:** pihak yang mengelola konfigurasi aplikasi dan
    kebijakan registrasi.

### 1.4 Cakupan Produk

**Termasuk:** - Registrasi, login, dan logout. - CRUD tugas sesuai tahap
pengembangan. - Isolasi data per pengguna. - Pengurutan tugas aktif dan
selesai. - Kategori dan deadline pada Phase 2. - Pengingat dalam
aplikasi. - Integrasi Telegram pada Phase 2.

**Tidak termasuk:** - Kolaborasi dan pembagian tugas antar pengguna. -
Chat antar pengguna. - Manajemen proyek kompleks. - Aplikasi Android/iOS
native. - Push notification browser. - Background worker permanen.

## 2. Target Platform dan Teknologi

  Komponen               Teknologi
  ---------------------- -------------------
  Backend                Native PHP 8.x
  Database               MySQL / MariaDB
  Akses database         PDO
  Frontend               HTML5, CSS3
  Interaksi              JavaScript ringan
  Hosting utama          InfinityFree
  Notifikasi eksternal   Telegram Bot API
  Kontainer opsional     Docker
  Web server Docker      `php:8.2-apache`
  Database Docker        `mariadb:11`

Aplikasi harus membaca konfigurasi koneksi dari environment variables
untuk lingkungan Docker dan menyediakan fallback konfigurasi yang sesuai
untuk shared hosting. Kredensial produksi tidak boleh disimpan dalam
repository.

## 3. Target Users & User Stories

  -----------------------------------------------------------------------
  ID                      User story              Prioritas
  ----------------------- ----------------------- -----------------------
  US-01                   Sebagai pengguna, saya  MVP
                          ingin membuat akun agar 
                          memiliki ruang tugas    
                          pribadi.                

  US-02                   Saya ingin login agar   MVP
                          dapat mengakses tugas   
                          saya.                   

  US-03                   Saya ingin logout untuk MVP
                          mengakhiri sesi.        

  US-04                   Saya ingin menambahkan  MVP
                          tugas baru.             

  US-05                   Saya ingin melihat      MVP
                          daftar tugas saya.      

  US-06                   Saya ingin menandai     MVP
                          tugas sebagai selesai   
                          atau aktif kembali.     

  US-07                   Saya ingin menghapus    MVP
                          tugas yang tidak        
                          diperlukan.             

  US-08                   Saya ingin tugas aktif  MVP
                          ditampilkan sebelum     
                          tugas selesai.          

  US-09                   Saya ingin              Phase 2
                          mengelompokkan tugas    
                          berdasarkan kategori.   

  US-10                   Saya ingin menetapkan   Phase 2
                          deadline tugas.         

  US-11                   Saya ingin mengedit     Phase 2
                          tugas.                  

  US-12                   Saya ingin memfilter    Phase 2
                          tugas berdasarkan       
                          status.                 

  US-13                   Saya ingin melihat      Phase 2
                          pengingat deadline.     

  US-14                   Saya ingin menerima     Phase 2
                          pengingat melalui       
                          Telegram.               
  -----------------------------------------------------------------------

## 4. Functional Requirements

### 4.1 MVP

#### FR-01 --- Registrasi Akun

Sistem menyediakan formulir registrasi dengan: - Username. - Password. -
Konfirmasi password.

Ketentuan: 1. Semua input wajib divalidasi di server. 2. Username harus
unik. 3. Password disimpan menggunakan `password_hash()`. 4. Password
asli tidak boleh disimpan. 5. Registrasi dapat dinonaktifkan melalui
konfigurasi aplikasi setelah akun utama dibuat. 6. Pesan kesalahan tidak
boleh membocorkan informasi sensitif.

#### FR-02 --- Login

1.  Pengguna login menggunakan username dan password.
2.  Password diverifikasi menggunakan `password_verify()`.
3.  Session dibuat setelah autentikasi berhasil.
4.  Session ID diregenerasi setelah login.
5.  Kegagalan login menampilkan pesan umum.
6.  Halaman privat wajib memeriksa autentikasi.

#### FR-03 --- Logout

Sistem mengakhiri session, menghapus data autentikasi session, dan
mengarahkan pengguna ke halaman login. Aksi logout menggunakan metode
POST dan perlindungan CSRF.

#### FR-04 --- Tambah Tugas

Input: - Judul tugas (wajib, maksimal 150 karakter). - Deskripsi
(opsional).

Ketentuan: 1. `user_id` diambil dari session yang tervalidasi, bukan
dari input pengguna. 2. Status awal tugas adalah aktif. 3. Sistem
mencatat `created_at` dan `updated_at`. 4. Input divalidasi di server.

#### FR-05 --- Tampilkan Tugas

Sistem hanya menampilkan tugas milik pengguna yang sedang login. Urutan
tampilan: 1. Tugas aktif terlebih dahulu. 2. Tugas selesai setelah tugas
aktif. 3. Dalam masing-masing kelompok, tugas terbaru ditampilkan
terlebih dahulu.

#### FR-06 --- Toggle Status

-   Aktif menjadi selesai.
-   Selesai menjadi aktif.
-   `completed_at` diisi saat tugas diselesaikan.
-   `completed_at` dikosongkan saat tugas diaktifkan kembali.
-   Hanya pemilik tugas yang boleh mengubah status.

#### FR-07 --- Hapus Tugas

1.  Pengguna hanya dapat menghapus tugas miliknya.
2.  Penghapusan menggunakan POST.
3.  Aksi dilindungi CSRF.
4.  Antarmuka meminta konfirmasi sebelum menghapus.

#### FR-08 --- Isolasi Data

Setiap operasi baca atau ubah data tugas wajib membatasi query
berdasarkan `user_id` dari session. Manipulasi ID tugas pada URL atau
request tidak boleh memungkinkan akses lintas akun.

### 4.2 Phase 2

#### FR-09 --- Kategori

Pengguna dapat membuat, mengubah nama, menghapus, dan menghubungkan
kategori ke tugas. Kategori dimiliki oleh pengguna pembuatnya. Tugas
tanpa kategori tetap diperbolehkan.

#### FR-10 --- Deadline

Pengguna dapat menetapkan tanggal dan waktu tenggat. Deadline bersifat
opsional dan disimpan sebagai `DATETIME`. Zona waktu default aplikasi
adalah `Asia/Jakarta`; konversi dan penyimpanan waktu harus konsisten.

#### FR-11 --- Edit Tugas

Pengguna dapat mengubah judul, deskripsi, kategori, dan deadline.
Kepemilikan tugas dan kategori harus divalidasi di server.

#### FR-12 --- Filter Status

Sediakan filter: - Semua. - Aktif. - Selesai.

Hasil filter tetap dibatasi pada tugas milik pengguna yang login.

#### FR-13 --- Pengingat Dalam Aplikasi

Saat dashboard dibuka, sistem memeriksa: - Tugas belum selesai yang
jatuh tempo hari ini. - Tugas belum selesai yang deadline-nya telah
lewat.

Sistem menampilkan banner atau alert. Pemeriksaan dilakukan saat halaman
dimuat, bukan melalui polling berkala.

#### FR-14 --- Integrasi Telegram

Sistem menyediakan: 1. Penyimpanan Telegram Chat ID per pengguna. 2.
Pengaturan aktif/nonaktif Telegram. 3. Pengiriman pesan melalui Telegram
Bot API. 4. Pencatatan hasil pengiriman. 5. Pencegahan pengiriman
duplikat untuk satu kejadian pengingat. 6. Penanganan kegagalan dan
percobaan ulang yang terkendali.

Token bot disimpan di environment/configuration server, tidak di
database pengguna, HTML, JavaScript, URL, atau repository publik.

## 5. Notification & Hosting Constraints

### 5.1 Strategi Notifikasi

  -----------------------------------------------------------------------
  Jenis                               Mekanisme
  ----------------------------------- -----------------------------------
  Deadline hari ini                   Pemeriksaan saat dashboard dibuka

  Deadline terlewat                   Pemeriksaan saat dashboard dibuka

  Notifikasi berbasis aksi            Request aplikasi setelah aksi
                                      tertentu

  Pengingat berkala Telegram          External Scheduler yang memanggil
                                      endpoint aplikasi
  -----------------------------------------------------------------------

### 5.2 Batasan InfinityFree

1.  Tidak mengandalkan cron internal atau background worker permanen.
2.  Tidak menggunakan polling JavaScript berfrekuensi tinggi.
3.  Meminimalkan query dan proses pada setiap request.
4.  Menggunakan HTTP request biasa.
5.  External Scheduler hanya digunakan jika layanan tersebut tersedia
    dan endpoint dapat diakses.
6.  Dukungan koneksi HTTP keluar ke Telegram Bot API harus diuji pada
    hosting aktual.
7.  Jangan mengasumsikan fitur hosting tersedia tanpa verifikasi.

Endpoint scheduler wajib memvalidasi secret token, membatasi akses, dan
menggunakan mekanisme idempotensi agar pemanggilan berulang tidak
menghasilkan pesan duplikat.

### 5.3 Docker Opsional

Lingkungan masa depan dapat menggunakan: - `php:8.2-apache` -
`mariadb:11` - `docker-compose.yml` - `.env`

Konfigurasi aplikasi harus mendukung environment variables dan fallback
konfigurasi hosting.

## 6. Non-Functional Requirements

### NFR-01 --- Keamanan

-   Gunakan PDO prepared statements.
-   Gunakan `password_hash()` dan `password_verify()`.
-   Gunakan `htmlspecialchars()` untuk output dinamis.
-   Terapkan validasi session pada halaman privat.
-   Regenerasi session ID setelah login.
-   Terapkan CSRF token untuk operasi perubahan data.
-   Gunakan cookie session `HttpOnly`, `SameSite`, dan `Secure` jika
    HTTPS tersedia.
-   Validasi kepemilikan tugas dan kategori di server.
-   Jangan mengekspos kredensial dan token Telegram.

### NFR-02 --- Performa

-   Hindari polling dan proses latar belakang berat.
-   Gunakan query efisien dan index yang relevan.
-   Terapkan pagination jika jumlah tugas berkembang besar.
-   Jaga halaman dashboard tetap ringan.

### NFR-03 --- Responsivitas dan Usability

Antarmuka harus nyaman digunakan pada smartphone, tablet, laptop, dan
desktop. Status tugas harus mudah dibedakan dan setiap operasi
memberikan umpan balik yang jelas.

### NFR-04 --- Maintainability

Pisahkan konfigurasi, koneksi database, autentikasi, logika tugas,
notifikasi, dan aset frontend. Hindari duplikasi logika dan
dokumentasikan konfigurasi deployment.

### NFR-05 --- Kompatibilitas

Target PHP 8.x, MySQL/MariaDB, Apache pada shared hosting, dan browser
modern. Versi PHP yang tersedia pada hosting harus diverifikasi sebelum
deployment.

### NFR-06 --- Reliability

Tangani kegagalan database dan layanan eksternal secara aman. Pesan
kepada pengguna tidak boleh menampilkan stack trace, kredensial, atau
detail internal.

## 7. Success Metrics & Acceptance Criteria

### Authentication

-   [ ] Registrasi berhasil jika data valid dan registrasi aktif.
-   [ ] Username duplikat ditolak.
-   [ ] Password tersimpan sebagai hash.
-   [ ] Login dan logout berfungsi.
-   [ ] Session ID diregenerasi setelah login.
-   [ ] Halaman privat tidak dapat diakses tanpa autentikasi.

### Task Management

-   [ ] Pengguna dapat menambah dan melihat tugas.
-   [ ] Pengguna dapat mengubah status tugas.
-   [ ] `completed_at` konsisten dengan status.
-   [ ] Pengguna dapat menghapus tugas.
-   [ ] Tugas aktif tampil sebelum tugas selesai.
-   [ ] Pengguna tidak dapat mengakses tugas akun lain.

### Security

-   [ ] Query menggunakan prepared statements.
-   [ ] Output dinamis di-escape.
-   [ ] Operasi perubahan data dilindungi CSRF.
-   [ ] Validasi dilakukan di server.
-   [ ] Akses lintas akun ditolak.

### Phase 2

-   [ ] Kategori dapat dikelola dan kepemilikannya divalidasi.
-   [ ] Deadline dapat disimpan dan diperiksa.
-   [ ] Edit dan filter tugas berfungsi.
-   [ ] Banner deadline muncul sesuai kondisi.
-   [ ] Telegram mengirim pesan saat dikonfigurasi dan diaktifkan.
-   [ ] Log mencatat keberhasilan/kegagalan.
-   [ ] Kejadian notifikasi yang sama tidak dikirim berulang.

### Deployment

-   [ ] Aplikasi berjalan pada hosting target.
-   [ ] Database dapat diakses.
-   [ ] Konfigurasi sensitif tidak terekspos.
-   [ ] Aplikasi responsif.
-   [ ] Aplikasi tidak membutuhkan worker permanen.

**Definition of Done:** Fitur dinyatakan selesai setelah implementasi
sesuai PRD, pengujian terkait lulus, dan hasilnya dilaporkan. Fitur
tidak boleh dinyatakan berhasil hanya berdasarkan kode yang telah
dibuat.

## 8. Development Roadmap

  Tahap   Pekerjaan
  ------- --------------------------------------------------
  1       Inisialisasi proyek dan dokumentasi
  2       Database MVP: users dan tasks
  3       Registrasi, login, logout, session
  4       CRUD tugas MVP
  5       Audit keamanan dan pengujian backend
  6       Frontend responsif
  7       Integrasi frontend-backend
  8       Phase 2: kategori, deadline, edit, filter, alert
  9       Telegram, log, idempotensi, external scheduler
  10      Pengujian dan deployment

## 9. Governance dan Perubahan Kebutuhan

PRD ini merupakan baseline kebutuhan versi 1.0. Perubahan fitur, aturan
bisnis, atau kebutuhan teknis harus didokumentasikan dan disetujui
sebelum implementasi. Jika terdapat konflik atau ketidakjelasan, tandai
dan minta keputusan pemilik proyek; jangan membuat asumsi sendiri.

**END OF PRD VERSION 1.0**
