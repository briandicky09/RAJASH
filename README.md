# Sistem Pengelolaan Keuangan dan Piutang UMKM RAJASH

Aplikasi web full-stack berbasis **React.js + Vite + Axios + Bootstrap 5** (Frontend) dan **Laravel + Sanctum + SQLite/MySQL** (Backend REST API) untuk membantu pencatatan pemasukan, pengeluaran operasional, pengelolaan piutang, serta rekapitulasi dan laporan keuangan **Depot Air Minum Isi Ulang RAJASH** (Ulee Kareng, Banda Aceh).

- **Program:** Asah 2026 - Dicoding x GoTo
- **ID Tim:** A26-CS148
- **Frontend Engineer / UI/UX:** Brian Dicky Vanka Andaraneva (React 18 + Vite 5 + Axios + Bootstrap 5)
- **Backend Engineer:** Reinald Oryza Apriancahya (Laravel + PHP + Sanctum)
- **URL Deploy Publik:** *(Akan diperbarui setelah tahap deploy akhir)*

---

## 1. Mockup Aplikasi (Desktop & Mobile)

Mockup di bawah ini dirender langsung dari antarmuka aplikasi web RAJASH pada viewport desktop (`1440x900`) dan smartphone (`390x844`) dengan frame perangkat laptop & smartphone.

### Landing Page
![Mockup Landing Page RAJASH](docs/mockups/mockup-landing.png)

### Halaman Login Pemilik Depot
![Mockup Login RAJASH](docs/mockups/mockup-login.png)

### Dashboard & Rekapitulasi Keuangan (Harian, Mingguan, Bulanan + Unduh Laporan PDF/Excel)
![Mockup Dashboard dan Rekapitulasi RAJASH](docs/mockups/mockup-dashboard.png)

### Pencatatan Pemasukan & Pengeluaran Operasional
![Mockup Pemasukan dan Pengeluaran RAJASH](docs/mockups/mockup-transaksi.png)

### Pengelolaan Piutang & Cicilan Pelanggan
![Mockup Pengelolaan Piutang RAJASH](docs/mockups/mockup-piutang.png)

---

## 2. Fitur Utama Aplikasi

1. **Dashboard & Rekapitulasi Terpadu (`Harian`, `Mingguan`, `Bulanan`):**
   - Ringkasan Kas Masuk Aktual (`Tunai + Pelunasan Piutang`), Pengeluaran Operasional, Keuntungan Bersih Kas (`BR-04`), dan Total Piutang Aktif.
   - Grafik tren arus kas harian/mingguan/bulanan, rincian penjualan berdasarkan jenis air (`Air Mineral` vs `Air RO`), komposisi pengeluaran per kategori, dan daftar transaksi buku kas periode.
   - **Unduh Laporan Rapi:** Ekspor langsung ke format **PDF (`.pdf`)** dan **Excel (`.xls`)** lengkap dengan kop RAJASH, ringkasan, dan daftar transaksi periode.
2. **Pencatatan Pemasukan & Deteksi Duplikasi (`FR-INC` & `FR-DUP`):**
   - Pencatatan penjualan air galon (**Tunai / Lunas** maupun **Kredit / Belum Lunas** yang otomatis membuat data piutang).
   - Peringatan transaksi ganda otomatis apabila tanggal, pelanggan, dan nominal sama.
3. **Pencatatan Pengeluaran Operasional (`FR-EXP`):**
   - Mendukung 6 kategori operasional depot (`BBM Becak`, `Servis Kendaraan`, `Penggantian Oli`, `Perbaikan Ban`, `Pembelian Pasokan Air`, `Lainnya`).
4. **Pengelolaan Piutang Pelanggan (`FR-RCV`):**
   - Pengingat piutang belum lunas di Dashboard, pencatatan pembayaran bertahap (cicilan) atau pelunasan penuh, serta pembaruan status otomatis menjadi `Lunas`.

---

## 3. Arsitektur & Teknologi

- **Frontend:** React 18, Vite 5, React Router DOM v6, **Axios** (`src/services/apiClient.js`), Bootstrap 5, Phosphor Icons, jsPDF + jspdf-autotable.
- **Backend REST API:** Laravel (PHP >= 8.3), Laravel Sanctum (Bearer Token), validasi terstruktur **Laravel `FormRequest`**, endpoint berstandar **`/api/v1/...`**, database SQLite/MySQL.

---

## 4. Cara Menjalankan Project

### Opsi A — Langsung Melalui Laravel Herd (Rekomendasi Lokal)
Project ini sudah terkonfigurasi agar frontend dan backend berjalan langsung di satu domain lokal Herd:
1. Pastikan aplikasi **Laravel Herd** berjalan di Windows.
2. Buka browser ke **`http://rajash.test`** (atau di ponsel dalam satu jaringan bila di-expose).
3. Apabila mengubah kode React frontend, jalankan `npm run build` di root project untuk memperbarui bundle di `backend/public/`.

### Opsi B — Mode Development Terpisah (Vite + Artisan Serve)

#### Prasyarat
- Node.js >= 18 & npm >= 9
- PHP >= 8.3 & Composer >= 2.x

#### Langkah Menjalankan
1. **Backend Laravel** (di folder `backend/`):
   ```bash
   cd backend
   composer install
   cp .env.example .env
   php artisan key:generate
   php artisan migrate --seed
   php artisan serve
   ```
2. **Frontend React** (di root project):
   ```bash
   npm install
   cp .env.example .env
   npm run dev
   ```
3. Buka `http://localhost:5173` di browser (terhubung ke `VITE_API_BASE_URL=http://localhost:8000/api/v1`).

---

## 5. Kredensial Pengujian

- **Username / Email:** `owner.rajash` atau `dedy@rajash-depot.id`
- **Password:** `rajash2026`
- **Mode Fallback Demo:** Apabila server backend tidak aktif, frontend menyediakan mode simulasi data demo berbasis `localStorage` beserta tombol *"Isi Kredensial Demo"* pada halaman login.

---

## 6. Struktur Direktori Project

```text
c:\Users\Thinkpad\Downloads\RAJASH\
├── backend/
│   ├── app/Http/Controllers/Api/   # Auth, Dashboard, Income, Expense, Receivable
│   ├── app/Http/Requests/Api/      # FormRequest validasi schema input API
│   ├── database/                   # Migrasi, DatabaseSeeder, dan SQLite/MySQL
│   ├── public/                     # Entry point Laravel & hasil build SPA (spa.html)
│   └── routes/api.php              # Rute REST API /api/v1/...
├── docs/
│   └── mockups/                    # Mockup screenshot website (frame laptop & smartphone)
├── public/                         # Favicon dan aset statis landing page
├── src/
│   ├── components/
│   │   ├── common/                 # SummaryCard, DataTable, FinancialBarChart, dll.
│   │   └── layout/                 # AppSidebar, AppHeader, PageContainer, ProtectedShell
│   ├── context/                    # AuthContext dan ToastContext
│   ├── mocks/                      # Data simulasi demo (demoData.js)
│   ├── pages/                      # Landing, Login, Dashboard, Pemasukan, Pengeluaran, Piutang
│   ├── services/                   # apiClient.js (Axios) & financeService.js
│   ├── styles/                     # design-system.css
│   ├── utils/                      # formatters.js & reportExporter.js (PDF & Excel)
│   ├── App.jsx                     # Routing & proteksi halaman
│   └── main.jsx                    # Entry point React
├── API_CONTRACT.md                 # Dokumentasi kontrak REST API (/api/v1)
├── vite.config.js                  # Konfigurasi build SPA ke backend/public
└── package.json
```
