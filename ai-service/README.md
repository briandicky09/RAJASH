# RAJASH UMKM AI Service (Tim A26-CS148)

Layanan kecerdasan buatan berbasis REST API (**FastAPI**) untuk **Sistem Pengelolaan Keuangan dan Piutang UMKM Depot Air Minum Isi Ulang RAJASH** (Banda Aceh).

## 1. Rumusan Masalah & Solusi AI
UMKM Depot Air Minum Isi Ulang RAJASH membutuhkan visibilitas arus kas harian serta estimasi permintaan pesanan galon (RO & Air Biasa) guna mengantisipasi lonjakan pesanan dan penagihan piutang pelanggan. Layanan ini menyediakan:
1. **Daily Demand Forecasting:** Memprediksi jumlah transaksi harian dan estimasi volume galon hingga 7 hari ke depan.
2. **Automated Financial Insight (Generative AI):** Menggunakan **Google Gemini (`gemini-2.5-flash`)** untuk merangkum kondisi laba bersih, beban operasional (BBM becak, gaji karyawan, listrik/genset), piutang aktif, dan rekomendasi operasional otomatis bagi pemilik usaha.

## 2. Dataset & Preprocessing
- **Sumber Data:** Dataset gabungan transaksi UMKM RAJASH (`23 April 2026 - 23 Oktober 2026`, total 184 hari kalender) yang terdiri dari **1.331 transaksi riil** dan **2.602 transaksi sintetis** pada sheet `Pemasukan`, serta **319 catatan biaya** pada sheet `Pengeluaran`.
- **Tahapan Preprocessing:**
  - Filtering baris *placeholder* (`Flag_Nol_Transaksi == False` pada Pemasukan dan `Flag_Non_Operasional == False` pada Pengeluaran).
  - Resampling deret waktu harian agar tidak terdapat celah tanggal.
  - Ekstraksi fitur *time-series*: `day_of_week`, `is_weekend`, `day_of_month`, `lag_1`, `lag_2`, `lag_3`, `lag_7`, `rolling_mean_3`, `rolling_mean_7`, `rolling_std_7`, `galon_lag_1`, dan `galon_rolling_7`.
  - Pemisahan data menggunakan **Chronological Split (80% Train / 20% Test)** untuk mencegah *data leakage*.

## 3. Evaluasi Komparatif Model Forecasting
Seluruh model dilatih pada data yang sama dan dievaluasi pada 20% data pengujian terakhir:

| Model                   |   MAE |   RMSE |   MAPE (%) |   sMAPE (%) |
|:------------------------|------:|-------:|-----------:|------------:|
| Random Forest Regressor | 3.636 |  4.517 |      22.55 |       19.18 |
| Extra Trees Regressor   | 3.66  |  4.474 |      22.47 |       19.36 |
| XGBoost Regressor       | 3.813 |  4.715 |      23.33 |       19.86 |

**Model Terpilih untuk Deployment:** `Random Forest Regressor`

## 4. Cara Menjalankan Layanan API
    pip install -r requirements.txt
    export GEMINI_API_KEY="your_gemini_api_key"
    uvicorn main:app --host 0.0.0.0 --port 8000

Dokumentasi interaktif Swagger UI dapat diakses di `http://localhost:8000/docs`.

## 5. Kontrak Endpoint API (Integrasi Backend Laravel)
- `GET /health` — Cek status server dan model aktif.
- `POST /predict` — Mengirim riwayat transaksi minimal 7 hari terakhir (`recent_history`) dan `horizon_days` (1-7) untuk memperoleh prediksi transaksi & galon.
- `POST /generate-insight` — Mengirim rekap pemasukan, rincian pengeluaran, piutang aktif, dan prediksi besok untuk memperoleh analisis keuangan terstruktur dari Gemini API.