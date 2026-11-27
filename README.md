<p align="center">
  <img src="docs/images/logo-pln.png" width="120" alt="Logo PT PLN (Persero)">
</p>

<h1 align="center">Dashboard Manajemen Proyek</h1>

<p align="center">
  Aplikasi web manajemen proyek berbasis <strong>Laravel 12</strong> untuk pemantauan portofolio proyek, penjadwalan WBS &amp; Gantt Chart, pelacakan Kurva-S, pengendalian anggaran, manajemen risiko, change request, serta pengelolaan tim dan peran kustom.
</p>

<p align="center">
  <img src="https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white" alt="PHP 8.2+">
  <img src="https://img.shields.io/badge/Laravel-12.x-FF2D20?logo=laravel&logoColor=white" alt="Laravel 12">
  <img src="https://img.shields.io/badge/Database-MySQL%20(proyek__dashboard)-4479A1?logo=mysql&logoColor=white" alt="MySQL">
  <img src="https://img.shields.io/badge/Code%20Style-Laravel%20Pint-orange" alt="Laravel Pint">
  <img src="https://img.shields.io/badge/Auth-Google%20OAuth%20%26%20Sanctum-4285F4" alt="Auth">
</p>

---

## Ringkasan Fitur

- **Executive & Project Dashboard**: Ringkasan portofolio proyek, distribusi status proyek, penyerapan anggaran, status task, milestone, dan risiko aktif secara visual menggunakan **Chart.js**.
- **Manajemen Proyek & Fase (WBS)**: Pengelolaan proyek (`Draft`, `Active`, `Suspended`, `Completed`, `Cancelled`) khusus Admin serta penyusunan urutan fase kerja proyek.
- **Task Management & Gantt Chart Analysis**: Pengelolaan task, sub-task, prioritas (`Low`, `Medium`, `High`, `Critical`), rollup progress otomatis ke fase, serta visualisasi jadwal berbasis **Gantt Chart**.
- **Kurva-S / EVM**: Pemantauan progress kumulatif rencana vs realisasi, deviasi jadwal, input manual per periode, serta fitur **Auto Snapshot** dari rata-rata progress task.
- **Manajemen Anggaran**: Perbandingan plafon awal vs rincian pos anggaran, realisasi, variansi surplus/defisit, dan persentase serapan.
- **Risk & Issue Management**: Pencatatan risiko dengan perhitungan otomatis `skor_risiko` (Probabilitas × Dampak), mitigasi, PIC, dan filter risiko kritis.
- **Change Request (CR)**: Pengajuan perubahan lingkup/biaya proyek dengan penomoran otomatis (`CR-{project_id}-XXX`) serta alur persetujuan (`Approve` / `Reject`).
- **Milestone Tracker, Outsourcing & Resource Allocation**: Pelacakan target milestone, kontrak vendor pihak ketiga, serta kalkulasi otomatis `total_biaya` alokasi SDM, material, dan peralatan.
- **Manajemen Tim & Peran Kustom**: Pengaturan anggota proyek beserta peran kustom (maks. 15 peran per proyek dengan warna badge kustom).
- **REST API & Audit Log**: Endpoint API terproteksi **Laravel Sanctum** dengan rate limiting dan pencatatan aktivitas tulis pada tabel `audit_logs` (lihat [API_SECURITY.md](API_SECURITY.md)).

---

## Video Demo Aplikasi

> [!WARNING]
> **Peringatan Data Dummy:** Seluruh data, proyek, vendor, pengguna, dan angka nominal yang ditampilkan di dalam video demo merupakan **DATA DUMMY / SIMULASI** untuk demonstrasi fungsionalitas sistem dan **BUKAN merupakan data resmi PT PLN (Persero)**.

- 🎬 **Video Demo (MP4)**: [`docs/demo/demo-aplikasi.mp4`](docs/demo/demo-aplikasi.mp4)
- 🎬 **Video Demo (WebM / Preview Ringan)**: [`docs/demo/demo-aplikasi.webm`](docs/demo/demo-aplikasi.webm)

---

## Tangkapan Layar Aplikasi

> [!NOTE]
> Seluruh kode proyek, nominal anggaran, persentase, dan angka sensitif pada tangkapan layar berikut telah **disensor** untuk menjaga kerahasiaan data.

### 1. Halaman Masuk (Google OAuth & Akses Darurat)
![Halaman Login](docs/screenshots/01-login.png)

### 2. Executive Dashboard
![Executive Dashboard](docs/screenshots/02-executive-dashboard.png)

### 3. Manajemen Daftar Proyek & Overview Proyek
| Daftar Proyek | Overview Proyek |
| :---: | :---: |
| ![Daftar Proyek](docs/screenshots/03-projects-list.png) | ![Overview Proyek](docs/screenshots/04-project-overview.png) |

### 4. Gantt Chart & Kurva-S Progress
| Gantt Chart Analysis | Kurva-S / EVM |
| :---: | :---: |
| ![Gantt Chart](docs/screenshots/05-gantt-chart.png) | ![Kurva-S](docs/screenshots/06-kurva-s.png) |

### 5. Manajemen Anggaran & Risiko
| Budget Management | Risk & Issue Management |
| :---: | :---: |
| ![Anggaran](docs/screenshots/07-budget.png) | ![Risiko](docs/screenshots/08-risks.png) |

### 6. Fase WBS, Milestone & Outsourcing Vendor
| Fase & WBS | Milestone Tracker |
| :---: | :---: |
| ![Fase dan WBS](docs/screenshots/11-phases.png) | ![Milestone](docs/screenshots/12-milestones.png) |

![Outsourcing dan Vendor](docs/screenshots/13-outsourcing.png)

### 7. Manajemen Anggota Tim & Peran Kustom
| Anggota Tim | Kelola Peran (Maks. 15 Peran) |
| :---: | :---: |
| ![Anggota Tim](docs/screenshots/09-members.png) | ![Kelola Peran](docs/screenshots/10-roles.png) |

---

## Teknologi yang Digunakan

- **Backend**: PHP 8.2+, Laravel 12, Laravel Sanctum, Laravel Socialite (Google OAuth)
- **Database**: MySQL (`proyek_dashboard`) / SQLite (testing in-memory)
- **Frontend**: Blade Templates, Vanilla CSS (`public/css/app.css`), Chart.js 4, Font Awesome 6
- **Build & Tooling**: Vite 7, Tailwind CSS 4, Laravel Pint, PHPUnit 11

---

## Panduan Instalasi & Konfigurasi

1. **Clone repositori & instal dependensi**
   ```bash
   git clone https://github.com/Subarukunowo/Manajemen-Proyek.git
   cd Manajemen-Proyek
   composer install
   npm install && npm run build
   ```

2. **Konfigurasi Environment & Database (`proyek_dashboard`)**
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```
   Pastikan database MySQL `proyek_dashboard` telah dibuat dan sesuaikan konfigurasi `.env`:
   ```env
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=proyek_dashboard
   DB_USERNAME=root
   DB_PASSWORD=
   ```

3. **Migrasi & Seeding Database**
   ```bash
   php artisan migrate
   php artisan db:seed
   php artisan db:seed --class=AdminSeeder
   ```

4. **Jalankan Aplikasi**
   ```bash
   php artisan serve
   ```
   Akses melalui browser di `http://127.0.0.1:8000` (akses login darurat tersedia di `/login?emergency=1`).

---

## Pengujian & Linter

- **Laravel Pint (Linter & Code Formatter)**
  ```bash
  ./vendor/bin/pint --test
  ```
- **PHPUnit & Coverage Test**
  ```bash
  php artisan test
  # atau dengan Xdebug coverage:
  php -d zend_extension=php_xdebug.dll -d xdebug.mode=coverage vendor/phpunit/phpunit/phpunit --coverage-text
  ```

---

## Lisensi

Aplikasi ini dikembangkan menggunakan framework Laravel berlisensi [MIT License](https://opensource.org/licenses/MIT).
