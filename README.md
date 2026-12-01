<div align="center">

<img src="public/favicon.svg" alt="RAJASH Logo" width="84" />

<h3>RAJASH — Sistem Pengelolaan Keuangan &amp; Piutang UMKM Depot Air Minum</h3>

[![React](https://img.shields.io/badge/React-18.3-61DAFB?style=for-the-badge&logo=react&logoColor=black)](https://react.dev)
[![Vite](https://img.shields.io/badge/Vite-5.4-646CFF?style=for-the-badge&logo=vite&logoColor=white)](https://vitejs.dev)
[![Laravel](https://img.shields.io/badge/Laravel-13.x-FF2D20?style=for-the-badge&logo=laravel&logoColor=white)](https://laravel.com)
[![PHP](https://img.shields.io/badge/PHP-8.3+-777BB4?style=for-the-badge&logo=php&logoColor=white)](https://www.php.net)
[![Bootstrap](https://img.shields.io/badge/Bootstrap-5.3-7952B3?style=for-the-badge&logo=bootstrap&logoColor=white)](https://getbootstrap.com)

<p>
  <a href="#cuplikan-antarmuka">Mockup</a> •
  <a href="#fitur-utama">Fitur Utama</a> •
  <a href="#alur-pengguna">Alur Pengguna</a> •
  <a href="#tech-stack--arsitektur">Tech Stack</a> •
  <a href="#cara-menjalankan">Cara Menjalankan</a> •
  <a href="#dokumentasi">Dokumentasi</a>
</p>

</div>

---

## Tentang RAJASH

**RAJASH** adalah aplikasi web full-stack untuk pencatatan pemasukan, pengeluaran operasional, pengelolaan piutang/cicilan pelanggan, serta rekapitulasi laporan keuangan **Depot Air Minum Isi Ulang RAJASH** (Ulee Kareng, Banda Aceh).  
Dikembangkan dalam program **Asah 2026 - Dicoding x GoTo (Tim A26-CS148)** oleh **Brian Dicky Vanka Andaraneva** (Frontend &amp; UI/UX) dan **Reinald Oryza Apriancahya** (Backend REST API).

---

## Cuplikan Antarmuka

<details open>
<summary><b>Mockup Desktop (<code>1440x900</code>) &amp; Mobile (<code>390x844</code>)</b></summary>
<br />

| Landing Page | Halaman Login Pemilik |
| :---: | :---: |
| ![Mockup Landing Page RAJASH](docs/mockups/mockup-landing.png) | ![Mockup Login RAJASH](docs/mockups/mockup-login.png) |

| Dashboard &amp; Rekapitulasi Keuangan | Pencatatan Pemasukan &amp; Pengeluaran |
| :---: | :---: |
| ![Mockup Dashboard RAJASH](docs/mockups/mockup-dashboard.png) | ![Mockup Transaksi RAJASH](docs/mockups/mockup-transaksi.png) |

| Pengelolaan Piutang &amp; Cicilan Pelanggan |
| :---: |
| ![Mockup Piutang RAJASH](docs/mockups/mockup-piutang.png) |

</details>

---

## Fitur Utama

<table>
  <tr>
    <td width="50%" valign="top">
      <h3>Dashboard, Rekapitulasi &amp; Laporan</h3>
      <ul>
        <li><b>Rekapitulasi Periode</b>: Ringkasan Kas Masuk Aktual (<i>Tunai + Pelunasan Piutang</i>), Pengeluaran Operasional, Keuntungan Bersih Kas (<code>BR-04</code>), dan Total Piutang Aktif dalam mode <b>Harian</b>, <b>Mingguan</b>, dan <b>Bulanan</b>.</li>
        <li><b>Visualisasi Tren &amp; Komposisi</b>: Grafik tren arus kas, rincian penjualan (<i>Air Mineral</i> vs <i>Air RO</i>), dan komposisi pengeluaran per kategori.</li>
        <li><b>Ekspor Laporan Siap Cetak</b>: Unduh laporan rapi ber-kop RAJASH langsung dalam format <b>PDF (<code>.pdf</code>)</b> dan <b>Excel (<code>.xls</code>)</b>.</li>
      </ul>
    </td>
    <td width="50%" valign="top">
      <h3>Operasional Kas &amp; Piutang Pelanggan</h3>
      <ul>
        <li><b>Pencatatan Pemasukan (<code>FR-INC</code> &amp; <code>FR-DUP</code>)</b>: Penjualan galon <b>Tunai / Lunas</b> maupun <b>Kredit / Belum Lunas</b> yang otomatis membuat catatan piutang, disertai deteksi transaksi duplikat.</li>
        <li><b>Pengeluaran Operasional (<code>FR-EXP</code>)</b>: Mendukung 6 kategori operasional depot (<i>BBM Becak, Servis Kendaraan, Penggantian Oli, Perbaikan Ban, Pembelian Pasokan Air, Lainnya</i>).</li>
        <li><b>Manajemen Piutang (<code>FR-RCV</code>)</b>: Pengingat piutang aktif di Dashboard, pencatatan cicilan bertahap/pelunasan penuh, dan pembaruan status otomatis ke <code>Lunas</code>.</li>
      </ul>
    </td>
  </tr>
</table>

---

## Alur Pengguna

```mermaid
flowchart LR
    A["Landing & Login\nSanctum Bearer atau Demo"] --> B["Dashboard Keuangan\nHarian · Mingguan · Bulanan"]
    B --> C["Catat Pemasukan\nTunai atau Kredit Piutang"]
    B --> D["Catat Pengeluaran\n6 Kategori Operasional"]
    C --> E["Kelola Piutang\nCicilan hingga Lunas"]
    B --> F["Ekspor Laporan\nPDF & Excel Rapi"]
```

---

## Tech Stack &amp; Arsitektur

| Lapisan | Teknologi |
| :--- | :--- |
| **Frontend SPA** | React `18.3` • Vite `5.4` • React Router DOM `v6` • Axios • Bootstrap `5.3` • Phosphor Icons |
| **Ekspor Laporan** | `jspdf` (`^4.2.1`) • `jspdf-autotable` (`^5.0.9`) • Excel (`.xls`) |
| **Backend REST API** | Laravel `13.x` • PHP `^8.3` • Laravel Sanctum `^4.0` • Validasi `FormRequest` (`/api/v1/...`) |
| **Database** | SQLite / MySQL |
| **Testing &amp; Tooling** | PHPUnit `^12.5` • Laravel Pint `^1.27` • Laravel Herd Ready |

<details>
<summary><b>Struktur Direktori Project</b></summary>

```text
RAJASH/
├── backend/
│   ├── app/Http/Controllers/Api/   # Auth, Dashboard, Income, Expense, Receivable
│   ├── app/Http/Requests/Api/      # FormRequest validasi schema input API
│   ├── database/                   # Migrasi, DatabaseSeeder & SQLite/MySQL
│   ├── public/                     # Entry point Laravel & bundle SPA produksi
│   └── routes/api.php              # Rute REST API /api/v1/...
├── docs/
│   └── mockups/                    # Mockup screenshot desktop & mobile
├── public/                         # Favicon & aset statis landing page
├── src/
│   ├── components/                 # SummaryCard, DataTable, FinancialBarChart, AppSidebar, AppHeader
│   ├── context/                    # AuthContext & ToastContext
│   ├── mocks/                      # Data simulasi demo (demoData.js)
│   ├── pages/                      # Landing, Login, Dashboard, Pemasukan, Pengeluaran, Piutang
│   ├── services/                   # apiClient.js (Axios) & financeService.js
│   ├── utils/                      # formatters.js & reportExporter.js (PDF & Excel)
│   ├── App.jsx & main.jsx
├── API_CONTRACT.md                 # Dokumentasi kontrak REST API (/api/v1)
├── PRD.md                          # Product Requirements Document
└── vite.config.js                  # Build SPA ke backend/public
```

</details>

---

## Cara Menjalankan

### Opsi A — Melalui Laravel Herd (Rekomendasi Lokal)
1. Pastikan **Laravel Herd** berjalan di Windows dan buka **`http://rajash.test`**.
2. Jika mengubah kode React frontend, jalankan `npm run build` di root project untuk memperbarui bundle di `backend/public/`.

### Opsi B — Mode Development Terpisah (Vite + Artisan)
1. **Backend Laravel (`/backend`):**
   ```powershell
   git clone https://github.com/briandicky09/RAJASH.git
   cd RAJASH/backend
   composer install
   cp .env.example .env
   php artisan key:generate
   php artisan migrate --seed
   php artisan serve
   ```
2. **Frontend React (root project):**
   ```powershell
   npm install
   cp .env.example .env
   npm run dev
   ```
   Akses aplikasi di `http://localhost:5173` (`VITE_API_BASE_URL=http://localhost:8000/api/v1`).

> **Kredensial Pengujian:** Username/Email `owner.rajash` atau `dedy@rajash-depot.id` | Password `rajash2026` *(atau gunakan mode fallback demo `localStorage` dari tombol "Isi Kredensial Demo").*

---

## Pengujian &amp; Build

```powershell
# Backend API tests
cd backend
php artisan test

# Frontend production bundle
npm run build
```

---

## Dokumentasi

- [PRD.md](PRD.md) — Kebutuhan produk &amp; aturan bisnis keuangan depot (`BR-*`, `FR-*`).
- [API_CONTRACT.md](API_CONTRACT.md) — Spesifikasi kontrak endpoint REST `/api/v1/...`.
- [PROJECT_CONTEXT.md](PROJECT_CONTEXT.md) — Ringkasan konteks arsitektur &amp; status pengembangan.

<div align="center">
  <br />
  <img src="public/favicon.svg" alt="RAJASH Icon" width="40" />
  <br />
  <sub>Built with React, Vite &amp; Laravel — UMKM Depot Air Minum RAJASH (Asah 2026 A26-CS148)</sub>
</div>
