# ENTITY RELATIONSHIP DIAGRAM (ERD)

# To-Do List Web App

**Versi:** 1.0\
**Database:** MySQL / MariaDB\
**Storage Engine:** InnoDB\
**Character Set:** utf8mb4

------------------------------------------------------------------------

## 1. Tujuan dan Ruang Lingkup

ERD ini mendefinisikan struktur data To-Do List Web App sesuai PRD versi
1.0. Database dibagi menjadi: - **MVP:** `users`, `tasks`. - **Phase
2:** `categories`, `user_settings`, `notification_logs`,
`notification_deliveries`.

Tabel Phase 2 tidak wajib dibuat pada implementasi MVP.

## 2. Daftar Entitas

  --------------------------------------------------------------------------------
  No.               Entitas                   Fungsi             Tahap
  ----------------- ------------------------- ------------------ -----------------
  1                 users                     Menyimpan akun     MVP
                                              pengguna           

  2                 tasks                     Menyimpan tugas    MVP

  3                 categories                Menyimpan kategori Phase 2
                                              milik pengguna     

  4                 user_settings             Menyimpan          Phase 2
                                              preferensi dan     
                                              konfigurasi        
                                              Telegram pengguna  

  5                 notification_logs         Menyimpan riwayat  Phase 2
                                              upaya/pengiriman   
                                              notifikasi         

  6                 notification_deliveries   Menjaga identitas  Phase 2
                                              kejadian dan       
                                              idempotensi        
                                              pengiriman         
  --------------------------------------------------------------------------------

## 3. Detail Entitas dan Atribut

### 3.1 Tabel `users` --- MVP

  Atribut           Tipe Data         Constraint           Keterangan
  ----------------- ----------------- -------------------- -----------------
  `id`              BIGINT UNSIGNED   PK, AUTO_INCREMENT   ID pengguna
  `username`        VARCHAR(50)       NOT NULL, UNIQUE     Nama akun
  `password_hash`   VARCHAR(255)      NOT NULL             Hash password
  `created_at`      DATETIME          NOT NULL             Waktu pembuatan
  `updated_at`      DATETIME          NOT NULL             Waktu perubahan

Ketentuan: - Username unik. - Password disimpan menggunakan
`password_hash()`. - Password asli tidak disimpan.

### 3.2 Tabel `tasks` --- MVP + kolom Phase 2

  ------------------------------------------------------------------------------
  Atribut          Tipe Data      Constraint       Tahap          Keterangan
  ---------------- -------------- ---------------- -------------- --------------
  `id`             BIGINT         PK,              MVP            ID tugas
                   UNSIGNED       AUTO_INCREMENT                  

  `user_id`        BIGINT         FK, NOT NULL     MVP            Pemilik tugas
                   UNSIGNED                                       

  `category_id`    BIGINT         FK, NULL         Phase 2        Kategori tugas
                   UNSIGNED                                       

  `title`          VARCHAR(150)   NOT NULL         MVP            Judul

  `description`    TEXT           NULL             MVP            Deskripsi

  `is_completed`   BOOLEAN        NOT NULL DEFAULT MVP            Status tugas
                                  0                               

  `sort_order`     INT            NOT NULL DEFAULT MVP            Nilai
                                  0                               pendukung
                                                                  urutan manual

  `due_at`         DATETIME       NULL             Phase 2        Tenggat waktu

  `completed_at`   DATETIME       NULL             MVP            Waktu
                                                                  penyelesaian

  `created_at`     DATETIME       NOT NULL         MVP            Waktu
                                                                  pembuatan

  `updated_at`     DATETIME       NOT NULL         MVP            Waktu
                                                                  perubahan
  ------------------------------------------------------------------------------

Ketentuan: - `user_id` wajib menunjuk pemilik tugas. - Tugas baru
berstatus aktif (`is_completed = 0`). - `completed_at` bernilai NULL
saat tugas aktif. - `completed_at` diisi saat tugas selesai dan
dikosongkan saat diaktifkan kembali. - `category_id` boleh NULL. -
`due_at` boleh NULL. - `sort_order` disediakan sebagai nilai pendukung
pengurutan manual; urutan baku MVP tetap status aktif lebih dahulu, lalu
waktu pembuatan terbaru.

### 3.3 Tabel `categories` --- Phase 2

  Atribut        Tipe Data         Constraint           Keterangan
  -------------- ----------------- -------------------- ------------------
  `id`           BIGINT UNSIGNED   PK, AUTO_INCREMENT   ID kategori
  `user_id`      BIGINT UNSIGNED   FK, NOT NULL         Pemilik kategori
  `name`         VARCHAR(80)       NOT NULL             Nama kategori
  `created_at`   DATETIME          NOT NULL             Waktu pembuatan
  `updated_at`   DATETIME          NOT NULL             Waktu perubahan

Constraint: - `UNIQUE(user_id, name)` untuk mencegah nama kategori
duplikat per pengguna. - `UNIQUE(user_id, id)` sebagai target foreign
key komposit dari `tasks`.

### 3.4 Tabel `user_settings` --- Phase 2

  --------------------------------------------------------------------------
  Atribut              Tipe Data         Constraint        Keterangan
  -------------------- ----------------- ----------------- -----------------
  `id`                 BIGINT UNSIGNED   PK,               ID pengaturan
                                         AUTO_INCREMENT    

  `user_id`            BIGINT UNSIGNED   FK, NOT NULL,     Pemilik
                                         UNIQUE            pengaturan

  `telegram_chat_id`   VARCHAR(64)       NULL              Chat ID Telegram

  `telegram_enabled`   BOOLEAN           NOT NULL DEFAULT  Status integrasi
                                         0                 Telegram

  `reminder_enabled`   BOOLEAN           NOT NULL DEFAULT  Status pengingat
                                         1                 

  `timezone`           VARCHAR(64)       NOT NULL DEFAULT  Zona waktu
                                         'Asia/Jakarta'    pengguna

  `created_at`         DATETIME          NOT NULL          Waktu pembuatan

  `updated_at`         DATETIME          NOT NULL          Waktu perubahan
  --------------------------------------------------------------------------

Ketentuan: - Satu pengguna memiliki maksimal satu baris pengaturan. -
Chat ID boleh NULL sebelum Telegram dihubungkan. - Telegram nonaktif
secara default. - Token bot disimpan di konfigurasi/environment server,
bukan di tabel ini.

### 3.5 Tabel `notification_logs` --- Phase 2

  Atribut           Tipe Data         Constraint           Keterangan
  ----------------- ----------------- -------------------- ------------------------
  `id`              BIGINT UNSIGNED   PK, AUTO_INCREMENT   ID log
  `user_id`         BIGINT UNSIGNED   FK, NOT NULL         Penerima/pemilik log
  `task_id`         BIGINT UNSIGNED   FK, NULL             Tugas terkait
  `channel`         VARCHAR(20)       NOT NULL             Kanal notifikasi
  `event_type`      VARCHAR(40)       NOT NULL             Jenis kejadian
  `status`          VARCHAR(20)       NOT NULL             Hasil pengiriman
  `message`         TEXT              NULL                 Isi/ringkasan pesan
  `error_message`   TEXT              NULL                 Ringkasan kesalahan
  `sent_at`         DATETIME          NULL                 Waktu berhasil dikirim
  `created_at`      DATETIME          NOT NULL             Waktu log dibuat

Nilai yang disarankan: - `channel`: `TELEGRAM`, `IN_APP`. -
`event_type`: `TASK_CREATED`, `TASK_COMPLETED`, `DEADLINE_TODAY`,
`DEADLINE_OVERDUE`. - `status`: `SUCCESS`, `FAILED`.

Nilai tersebut merupakan daftar nilai aplikasi yang harus divalidasi.
Jika menggunakan ENUM database, perubahan nilainya harus dikelola
melalui migrasi.

### 3.6 Tabel `notification_deliveries` --- Phase 2

  -------------------------------------------------------------------------
  Atribut             Tipe Data         Constraint        Keterangan
  ------------------- ----------------- ----------------- -----------------
  `id`                BIGINT UNSIGNED   PK,               ID delivery
                                        AUTO_INCREMENT    

  `user_id`           BIGINT UNSIGNED   FK, NOT NULL      Pemilik

  `task_id`           BIGINT UNSIGNED   FK, NOT NULL      Tugas terkait

  `channel`           VARCHAR(20)       NOT NULL          Kanal pengiriman

  `event_type`        VARCHAR(40)       NOT NULL          Jenis kejadian

  `occurrence_key`    VARCHAR(120)      NOT NULL          Identitas unik
                                                          kejadian

  `status`            VARCHAR(20)       NOT NULL          Status proses

  `attempt_count`     INT UNSIGNED      NOT NULL DEFAULT  Jumlah percobaan
                                        0                 

  `last_attempt_at`   DATETIME          NULL              Waktu percobaan
                                                          terakhir

  `created_at`        DATETIME          NOT NULL          Waktu pembuatan

  `updated_at`        DATETIME          NOT NULL          Waktu perubahan
  -------------------------------------------------------------------------

Constraint: - `UNIQUE(user_id, channel, occurrence_key)`. -
`occurrence_key` harus stabil untuk kejadian yang sama, misalnya
identitas tugas + jenis pengingat + tanggal kejadian. - Percobaan ulang
memperbarui baris kejadian yang sama, bukan membuat kejadian baru. -
Status yang disarankan: `PENDING`, `SUCCESS`, `FAILED`.

## 4. Relasi dan Kardinalitas

  -------------------------------------------------------------------------
  Relasi                    Kardinalitas            Penjelasan
  ------------------------- ----------------------- -----------------------
  users → tasks             1 : N                   Satu pengguna memiliki
                                                    banyak tugas

  users → categories        1 : N                   Satu pengguna memiliki
                                                    banyak kategori

  categories → tasks        1 : 0..N                Satu kategori dapat
                                                    dipakai banyak tugas;
                                                    tugas boleh tanpa
                                                    kategori

  users → user_settings     1 : 0..1                Satu pengguna memiliki
                                                    maksimal satu
                                                    pengaturan

  users → notification_logs 1 : N                   Satu pengguna memiliki
                                                    banyak log

  tasks → notification_logs 1 : 0..N                Satu tugas dapat
                                                    menghasilkan banyak
                                                    log; log dapat tetap
                                                    ada setelah tugas
                                                    dihapus

  users →                   1 : N                   Satu pengguna memiliki
  notification_deliveries                           banyak catatan
                                                    pengiriman

  tasks →                   1 : N                   Satu tugas dapat
  notification_deliveries                           memiliki banyak
                                                    kejadian pengingat
  -------------------------------------------------------------------------

## 5. Diagram ERD --- Mermaid

``` mermaid
erDiagram
    USERS ||--o{ TASKS : owns
    USERS ||--o{ CATEGORIES : creates
    CATEGORIES o|--o{ TASKS : categorizes
    USERS ||--o| USER_SETTINGS : configures
    USERS ||--o{ NOTIFICATION_LOGS : receives
    TASKS o|--o{ NOTIFICATION_LOGS : generates
    USERS ||--o{ NOTIFICATION_DELIVERIES : owns
    TASKS ||--o{ NOTIFICATION_DELIVERIES : triggers

    USERS {
        BIGINT id PK
        VARCHAR username UK
        VARCHAR password_hash
        DATETIME created_at
        DATETIME updated_at
    }

    TASKS {
        BIGINT id PK
        BIGINT user_id FK
        BIGINT category_id FK
        VARCHAR title
        TEXT description
        BOOLEAN is_completed
        INT sort_order
        DATETIME due_at
        DATETIME completed_at
        DATETIME created_at
        DATETIME updated_at
    }

    CATEGORIES {
        BIGINT id PK
        BIGINT user_id FK
        VARCHAR name
        DATETIME created_at
        DATETIME updated_at
    }

    USER_SETTINGS {
        BIGINT id PK
        BIGINT user_id FK
        VARCHAR telegram_chat_id
        BOOLEAN telegram_enabled
        BOOLEAN reminder_enabled
        VARCHAR timezone
        DATETIME created_at
        DATETIME updated_at
    }

    NOTIFICATION_LOGS {
        BIGINT id PK
        BIGINT user_id FK
        BIGINT task_id FK
        VARCHAR channel
        VARCHAR event_type
        VARCHAR status
        TEXT message
        TEXT error_message
        DATETIME sent_at
        DATETIME created_at
    }

    NOTIFICATION_DELIVERIES {
        BIGINT id PK
        BIGINT user_id FK
        BIGINT task_id FK
        VARCHAR channel
        VARCHAR event_type
        VARCHAR occurrence_key UK
        VARCHAR status
        INT attempt_count
        DATETIME last_attempt_at
        DATETIME created_at
        DATETIME updated_at
    }
```

## 6. Referential Integrity dan Penghapusan Data

### 6.1 Users

Penghapusan pengguna menghapus data turunannya: - `tasks`:
`ON DELETE CASCADE`. - `categories`: `ON DELETE CASCADE`. -
`user_settings`: `ON DELETE CASCADE`. - `notification_logs`:
`ON DELETE CASCADE`. - `notification_deliveries`: `ON DELETE CASCADE`.

Penghapusan akun harus merupakan operasi terkontrol dan bukan bagian
dari fitur MVP kecuali ditetapkan kemudian.

### 6.2 Categories

-   Foreign key kategori pada tugas menggunakan `ON DELETE SET NULL`.
-   Penghapusan kategori tidak menghapus tugas.
-   Relasi komposit harus memastikan kategori dan tugas berasal dari
    pengguna yang sama.

### 6.3 Tasks

-   `notification_deliveries.task_id`: `ON DELETE CASCADE`.
-   `notification_logs.task_id`: `ON DELETE SET NULL`.
-   Log tetap tersedia selama akun pemiliknya masih ada.

### 6.4 Kepemilikan Kategori

Untuk menjamin sebuah tugas hanya menggunakan kategori milik
pemiliknya: 1. Tambahkan unique key `(user_id, id)` pada `categories`.
2. Gunakan foreign key komposit `(user_id, category_id)` dari `tasks` ke
`(user_id, id)` pada `categories`. 3. Pastikan tipe data dan aturan NULL
sesuai dengan MySQL/MariaDB.

## 7. Index Database

  -------------------------------------------------------------------------
  Tabel                     Index                   Tujuan
  ------------------------- ----------------------- -----------------------
  users                     UNIQUE(username)        Login dan keunikan akun

  tasks                     INDEX(user_id,          Daftar tugas
                            is_completed,           
                            created_at)             

  tasks                     INDEX(user_id, due_at,  Pemeriksaan deadline
                            is_completed)           

  tasks                     UNIQUE(user_id, id)     Target relasi komposit

  categories                UNIQUE(user_id, name)   Keunikan nama kategori
                                                    per user

  categories                UNIQUE(user_id, id)     Target relasi komposit

  user_settings             UNIQUE(user_id)         Maksimal satu
                                                    pengaturan per user

  notification_logs         INDEX(user_id,          Riwayat notifikasi
                            created_at)             

  notification_deliveries   UNIQUE(user_id,         Idempotensi
                            channel,                
                            occurrence_key)         
  -------------------------------------------------------------------------

## 8. Aturan Implementasi Database

1.  Gunakan InnoDB.
2.  Gunakan `utf8mb4`.
3.  Primary key menggunakan `BIGINT UNSIGNED AUTO_INCREMENT`.
4.  Tipe foreign key harus sama dengan kolom yang dirujuk.
5.  Gunakan `DATETIME` dengan pengelolaan zona waktu aplikasi yang
    konsisten.
6.  Password menggunakan `VARCHAR(255)`.
7.  Token Telegram tidak disimpan di database.
8.  Seluruh operasi data tetap harus memvalidasi kepemilikan pada
    lapisan aplikasi; foreign key bukan pengganti otorisasi.
9.  Indeks tambahan hanya boleh dibuat jika mendukung query yang
    benar-benar digunakan dan tidak bertentangan dengan desain ini.

## 9. Prioritas Implementasi

### MVP

1.  `users`
2.  `tasks` tanpa kolom Phase 2 jika ingin migrasi bertahap.

### Phase 2

3.  Penambahan `categories`.
4.  Penambahan `category_id` dan `due_at` pada `tasks`.
5.  `user_settings`.
6.  `notification_logs`.
7.  `notification_deliveries`.

**END OF ERD VERSION 1.0**
