# To-Do List Web App

Aplikasi web manajemen tugas harian berbasis **Native PHP 8.x**, **MySQL / MariaDB (PDO)**, dan **HTML5/CSS3/JavaScript ringan**, dirancang untuk penggunaan pribadi multi-akun dengan isolasi data per pengguna serta kompatibel dengan shared hosting (**InfinityFree**) maupun lingkungan **Docker** opsional.

## Dokumen Acuan

- [Product Requirements Document (PRD)](docs/PRD_ToDo_List_Web_App.md)
- [Entity Relationship Diagram (ERD)](docs/ERD_ToDo_List_Web_App.md)
- [Aturan Pengembangan Proyek](docs/DEVELOPMENT_RULES.md)

## Target Teknologi

| Komponen | Teknologi |
| --- | --- |
| Backend | Native PHP 8.x |
| Database | MySQL / MariaDB (`InnoDB`, `utf8mb4`) |
| Akses Database | PDO (Prepared Statements) |
| Frontend | HTML5, CSS3, JavaScript ringan |
| Hosting Utama | InfinityFree (Apache shared hosting) |
| Notifikasi Eksternal (Phase 2) | Telegram Bot API |
| Kontainer Opsional | Docker (`php:8.2-apache`, `mariadb:11`) |

## Struktur Direktori

```text
TodoList-App/
├── config/                 # Konfigurasi aplikasi, database, session, & integrasi
├── database/
│   ├── migrations/         # Skrip migrasi SQL bertahap (MVP -> Phase 2)
│   └── seeds/              # Data uji opsional
├── docs/                   # PRD, ERD, dan aturan pengembangan proyek
├── public/                 # Webroot HTTP (DocumentRoot Docker / isi htdocs InfinityFree)
│   ├── actions/            # Endpoint handler POST (auth, tasks, categories, notifications)
│   ├── assets/
│   │   ├── css/            # Stylesheet responsif
│   │   └── js/             # Script interaksi ringan (tanpa polling berat)
│   ├── pages/              # Halaman UI (login, register, dashboard, settings, dll.)
│   ├── .htaccess           # Proteksi webroot Apache
│   └── index.php           # Entry point aplikasi
├── src/                    # Logika backend inti (di luar webroot)
│   ├── auth/               # Autentikasi, session hardening, CSRF, guard
│   ├── categories/         # [Phase 2] Logika & repository kategori
│   ├── database/           # Koneksi PDO & helper transaksi
│   ├── helpers/            # Validasi input, escaping, redirect, timezone
│   ├── notifications/      # [Phase 2] In-app reminder, Telegram, log, idempotensi
│   └── tasks/              # Logika & repository tugas (MVP & Phase 2)
├── tests/                  # Pengujian unit, integrasi, dan keamanan
├── .env.example            # Template variabel lingkungan (tanpa kredensial asli)
├── .gitignore              # Pengecualian file sensitif & lokal dari Git
├── .htaccess               # Proteksi folder non-publik jika diletakkan di htdocs
└── README.md
```

## Persiapan Awal Environment

1. Salin `.env.example` menjadi `.env`:
   ```bash
   cp .env.example .env
   ```
2. Sesuaikan nilai pada `.env` (koneksi database, `APP_BASE_URL`, dan pada Phase 2 `TELEGRAM_BOT_TOKEN` serta `SCHEDULER_SECRET`).
3. **Jangan pernah** menaruh file `.env` atau kredensial asli ke dalam repository Git atau folder webroot yang dapat diakses publik.

## Roadmap Tahapan

- **MVP:** Setup struktur & konfigurasi -> Database `users` & `tasks` -> Autentikasi & session -> CRUD tugas & isolasi data -> Audit keamanan & UI responsif.
- **Phase 2:** Kategori, deadline (`Asia/Jakarta`), edit tugas, filter status, pengingat dalam aplikasi, integrasi Telegram Bot API, log & idempotensi pengiriman, serta endpoint external scheduler.
