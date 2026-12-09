# DOKUMEN KOORDINASI KONTRAK REST API (FRONTEND & BACKEND)
## Sistem Pengelolaan Keuangan dan Piutang UMKM RAJASH (A26-CS148)

- **Frontend Developer:** Brian Dicky Vanka Andaraneva (React.js + Vite + Axios + Bootstrap 5)
- **Backend Developer:** Reinald Oryza Apriancahya (Laravel + PHP + Sanctum)
- **Base URL Default:** `http://rajash.test/api/v1` (Herd) atau `http://localhost:8000/api/v1` (Dev) — dikonfigurasi via `VITE_API_BASE_URL` pada file `.env` *(alias `/api/...` tetap dipertahankan untuk kompatibilitas balik)*
- **Format Pertukaran Data:** JSON (`Accept: application/json`, `Content-Type: application/json`)
- **Mekanisme Autentikasi:** Bearer Token (Laravel Sanctum) pada header `Authorization: Bearer <token>`
- **Validasi Backend:** Menggunakan **Laravel `FormRequest`** (`App\Http\Requests\Api\*`) yang mengembalikan HTTP `422 Unprocessable Entity` dengan format standar Laravel (`{ "message": "...", "errors": { "field": ["..."] } }`).

---

## 0. Health Check
- **Endpoint:** `GET /api/v1/health`
- **Response 200 OK:**
```json
{
  "status": "ok",
  "service": "RAJASH Keuangan REST API",
  "version": "v1",
  "timestamp": "2026-12-01T12:00:00.000000Z"
}
```

---

## 1. Autentikasi Pengguna (FR-01)

### 1.1 Login Owner
- **Endpoint:** `POST /api/v1/auth/login`
- **FormRequest:** `LoginRequest` (`username` atau `email` wajib salah satu, `password` wajib string)
- **Request Body:**
```json
{
  "username": "owner.rajash",
  "email": "owner.rajash",
  "password": "password_rahasia"
}
```
- **Response 200 OK:**
```json
{
  "message": "Login berhasil",
  "data": {
    "token": "1|laravel_sanctum_token_string",
    "user": {
      "id": 1,
      "name": "Dedy Darmansyah",
      "username": "owner.rajash",
      "email": "dedy@rajash-depot.id",
      "role": "Owner UMKM RAJASH"
    }
  }
}
```

### 1.2 Profil Sesi & Logout Owner
- **Profil Aktif:** `GET /api/v1/auth/me` (`Authorization: Bearer <token>`)
- **Logout:** `POST /api/v1/auth/logout` (`Authorization: Bearer <token>`)
- **Response 200 OK:**
```json
{
  "message": "Berhasil keluar dari sesi."
}
```

---

## 2. Dashboard & Rekapitulasi Keuangan Terpadu (FR-02, FR-07 & FR-08)

Seluruh fungsi ringkasan Dashboard dan Rekapitulasi Keuangan digabung dalam satu endpoint terpadu:

- **Endpoint:** `GET /api/v1/dashboard`
- **Query Params:**
  - `period_type`: `daily` | `weekly` | `monthly` | `all` (default: `monthly`)
  - `date`: `YYYY-MM-DD` (digunakan saat `period_type = daily` atau sebagai tanggal acuan minggu Senin–Minggu saat `period_type = weekly`)
  - `month`: `YYYY-MM` (digunakan saat `period_type = monthly`, contoh: `2026-11`)
  - `data_source`: opsional (`ALL` atau sumber data tertentu)
- **Prinsip Perhitungan:**
  - `actualCashReceived = cashSales + receivablePaymentsReceived` (`BR-02`)
  - `netCashProfit = actualCashReceived - totalExpenses` (`BR-04`)
  - `netTransactionProfit = totalSalesTransaction - totalExpenses`
- **Response 200 OK:**
```json
{
  "data": {
    "summary": {
      "cashSales": 558000,
      "creditSales": 660000,
      "totalSalesTransaction": 1218000,
      "receivablePaymentsReceived": 450000,
      "actualCashReceived": 1008000,
      "totalExpenses": 430000,
      "netCashProfit": 578000,
      "netTransactionProfit": 788000,
      "totalUnpaidReceivables": 450000,
      "activeReceivablesCount": 4,
      "periodUnpaidReceivables": 320000,
      "incomeCount": 9,
      "expenseCount": 5,
      "waterBreakdown": {
        "mineralSales": 888000,
        "roSales": 330000,
        "mineralGalonCount": 148,
        "roGalonCount": 42
      }
    },
    "todaySummary": {},
    "periodRange": {
      "start": "2026-11-01",
      "end": "2026-11-30"
    },
    "periodIncomes": [],
    "periodExpenses": [],
    "periodReceivablePayments": [],
    "expenseBreakdown": [
      {
        "category": "Pembelian Pasokan Air",
        "amount": 250000,
        "percentage": 58
      }
    ],
    "recentTransactions": [],
    "outstandingReceivables": [],
    "allActiveReceivables": [],
    "chartSeries": [
      {
        "date": "2026-11-10",
        "cashIn": 162000,
        "creditSales": 150000,
        "totalSales": 312000,
        "expense": 35000
      }
    ]
  }
}
```

---

## 3. Pencatatan Pemasukan & Validasi Duplikasi (FR-03 & FR-06)

### 3.1 Daftar Riwayat Pemasukan
- **Endpoint:** `GET /api/v1/incomes`
- **Query Params:** `start_date`, `end_date`, `payment_method` (`Tunai` | `Kredit`), `search`

### 3.2 Pemeriksaan Potensi Transaksi Ganda (FR-06)
- **Endpoint:** `POST /api/v1/incomes/check-duplicate`
- **FormRequest:** `CheckDuplicateIncomeRequest` (`date`, `amount`, `customer_name`)
- **Request Body:**
```json
{
  "date": "2026-11-10",
  "customer_name": "Warkop Kupi Khop Ulee Kareng",
  "amount": 90000,
  "payment_method": "Tunai"
}
```
- **Response 200 OK:**
```json
{
  "data": {
    "isDuplicate": true,
    "matches": [
      {
        "id": "INC-20261110-01",
        "date": "2026-11-10",
        "customer_name": "Warkop Kupi Khop Ulee Kareng",
        "amount": 90000,
        "payment_method": "Tunai"
      }
    ]
  }
}
```

### 3.3 Tambah & Hapus Transaksi Pemasukan
- **Tambah:** `POST /api/v1/incomes` (**FormRequest:** `StoreIncomeRequest`)
- **Hapus:** `DELETE /api/v1/incomes/{id}`
- **Request Body (`POST`):**
```json
{
  "date": "2026-11-10",
  "customer_name": "RM Kari Kambing Pak Hasan",
  "amount": 150000,
  "payment_method": "Kredit",
  "description": "Pemesanan WhatsApp 25 galon isi ulang"
}
```
- **Catatan Logika Bisnis Backend:** Apabila `payment_method === "Kredit"`, backend otomatis membuat entitas piutang (`receivables`) baru dengan `status = "Belum Lunas"` dan `remaining_amount = amount`.

---

## 4. Pencatatan Pengeluaran Operasional (FR-04)

- **Daftar Kategori:** `GET /api/v1/expense-categories`
- **Endpoint Daftar:** `GET /api/v1/expenses` (`start_date`, `end_date`, `category`, `search`)
- **Endpoint Tambah:** `POST /api/v1/expenses` (**FormRequest:** `StoreExpenseRequest`)
  - Kategori wajib salah satu dari kategori terdaftar (`BBM Becak`, `Servis Kendaraan`, `Penggantian Oli`, `Perbaikan Ban`, `Pembelian Pasokan Air`, `Lainnya`).
- **Endpoint Hapus:** `DELETE /api/v1/expenses/{id}`

---

## 5. Pengelolaan Piutang & Pembayaran Bertahap/Penuh (FR-05)

### 5.1 Daftar & Detail Piutang Pelanggan
- **Daftar:** `GET /api/v1/receivables` (`status` [`Belum Lunas` | `Lunas`], `start_date`, `end_date`, `search`)
- **Detail:** `GET /api/v1/receivables/{id}`

### 5.2 Catat Pembayaran Piutang
- **Endpoint:** `POST /api/v1/receivables/{id}/payments` (**FormRequest:** `StoreReceivablePaymentRequest`)
- **Request Body:**
```json
{
  "amount": 100000,
  "payment_date": "2026-11-10",
  "note": "Pembayaran cicilan pertama"
}
```
- **Aturan Validasi Backend:**
  - `amount >= 1` dan `amount <= remaining_amount`
  - Jika `remaining_amount - amount == 0`, status otomatis berubah menjadi `"Lunas"`.

---

## 6. Prediksi Permintaan & Layanan Generative AI (`FR-AIE`)

Seluruh akses frontend ke layanan prediksi Data Science dan Generative AI melewati Backend REST API Laravel (bukan langsung dari browser ke LLM/ML service), dengan penyimpanan riwayat otomatis ke tabel `ai_insights`.

### 6.1 Endpoint Terpadu Backend Laravel
- **Ambil Prediksi & Insight Terbaru (serta simpan riwayat):** `GET /api/v1/ai/insight`
  - **Query Params:** `period_type`, `date`, `month`, `horizon_days` (`1..7`, default `3`), `refresh` (`0|1`), `data_source`
  - **Response `200 OK`:**
    ```json
    {
      "data": {
        "prediction_engine": "python_fastapi | exported_rf_model",
        "insight_engine": "python_gemini | gemini_direct | data_driven_summary",
        "model_used": "Random Forest Regressor",
        "predictions": [
          {
            "tanggal": "2026-10-24",
            "hari_id": "Sabtu",
            "prediksi_jumlah_transaksi": 20.5,
            "estimasi_total_galon": 71.0,
            "estimasi_galon_mineral": 34,
            "estimasi_galon_ro": 37,
            "estimasi_omzet_rp": 312155
          }
        ],
        "insight": {
          "ringkasan_kondisi": "...",
          "analisis_arus_kas": "...",
          "peringatan_piutang": "...",
          "rekomendasi_aksi": ["...", "...", "..."]
        },
        "saved_insight_id": 1,
        "history_count": 1,
        "recent_history": [],
        "status_notice": null
      }
    }
    ```
- **Daftar Riwayat Analisis AI Tersimpan:** `GET /api/v1/ai/history` (`limit` default `10`, maks `30`)

### 6.2 Kontrak Microservice AI Python (`ai-service`, FastAPI)
- **`GET /health`** — Cek status service, model aktif (`Random Forest Regressor`), dan ketersediaan `GEMINI_API_KEY`.
- **`POST /predict`** — Menerima `recent_history` (minimal 7 hari berurutan: `tanggal`, `jumlah_transaksi`, `total_galon`) dan `horizon_days` (`1-7`), mengembalikan array `predictions`.
- **`POST /generate-insight`** — Menerima rekap `periode`, `total_pemasukan_rp`, `total_pengeluaran_rp`, `laba_bersih_rp`, `rincian_pengeluaran`, `total_piutang_aktif_rp`, `daftar_piutang_terbesar`, dan hasil prediksi besok, mengembalikan analisis terstruktur dari Gemini API (`gemini-3.5-flash-lite`).
