import os
from datetime import timedelta
from typing import List, Optional
import joblib
import numpy as np
import pandas as pd
from fastapi import FastAPI, HTTPException
from fastapi.middleware.cors import CORSMiddleware
from pydantic import BaseModel, Field
from genai_service import generate_financial_insight

app = FastAPI(
    title="RAJASH UMKM AI Service",
    description="REST API Prediksi Permintaan Harian & Generative AI Financial Insight untuk UMKM RAJASH",
    version="1.0.0"
)

app.add_middleware(
    CORSMiddleware,
    allow_origins=["*"],
    allow_credentials=True,
    allow_methods=["*"],
    allow_headers=["*"],
)

# Load model artifacts saat startup (relatif terhadap direktori file ini)
BASE_DIR = os.path.dirname(os.path.abspath(__file__))
ARTIFACTS_PATH = os.path.join(BASE_DIR, "model_artifacts.joblib")
if not os.path.exists(ARTIFACTS_PATH):
    raise RuntimeError("File model_artifacts.joblib tidak ditemukan. Jalankan training terlebih dahulu.")

artifacts = joblib.load(ARTIFACTS_PATH)
model = artifacts["model"]
FEATURE_COLS = artifacts["feature_cols"]
AVG_GALON_PER_TX = float(artifacts["avg_galon_per_tx"])
EVALUATION_TABLE = artifacts.get("evaluation_table", [])


# --- Pydantic Schemas ---
class DailyHistoryItem(BaseModel):
    tanggal: str = Field(..., example="2026-10-20", description="Format YYYY-MM-DD")
    jumlah_transaksi: float = Field(..., ge=0, example=21)
    total_galon: Optional[float] = Field(None, ge=0, example=72.5)


class PredictRequest(BaseModel):
    recent_history: List[DailyHistoryItem] = Field(
        ..., min_length=7, description="Minimal 7 hari riwayat transaksi terakhir secara berurutan"
    )
    horizon_days: int = Field(default=3, ge=1, le=7, description="Jumlah hari prediksi ke depan (1-7 hari)")


class PiutangItem(BaseModel):
    nama_pelanggan: str = Field(..., example="Warung Bu Ani")
    nominal_piutang: float = Field(..., example=45000)


class PengeluaranKategoriItem(BaseModel):
    kategori: str = Field(..., example="Becak")
    total_rp: float = Field(..., example=60000)


class InsightRequest(BaseModel):
    periode: str = Field(..., example="2026-10-17 s.d. 2026-10-23")
    total_pemasukan_rp: float = Field(..., example=2150000)
    total_pengeluaran_rp: float = Field(..., example=680000)
    laba_bersih_rp: float = Field(..., example=1470000)
    rincian_pengeluaran: List[PengeluaranKategoriItem]
    total_piutang_aktif_rp: float = Field(..., example=185000)
    daftar_piutang_terbesar: List[PiutangItem] = Field(default=[])
    prediksi_besok_transaksi: Optional[float] = Field(None, example=22.4)
    prediksi_besok_galon: Optional[float] = Field(None, example=76.8)


# --- Endpoints ---
@app.get("/health")
def health_check():
    return {
        "status": "healthy",
        "active_model": artifacts["model_name"],
        "avg_galon_per_tx": AVG_GALON_PER_TX,
        "evaluation_table": EVALUATION_TABLE,
        "gemini_configured": bool(os.environ.get("GEMINI_API_KEY"))
    }


@app.post("/predict")
def predict_demand(req: PredictRequest):
    try:
        hist_df = pd.DataFrame([item.model_dump() for item in req.recent_history])
        hist_df["tanggal"] = pd.to_datetime(hist_df["tanggal"])
        hist_df = hist_df.sort_values("tanggal").reset_index(drop=True)

        # Isi estimasi galon jika null
        hist_df["total_galon"] = hist_df["total_galon"].fillna(
            hist_df["jumlah_transaksi"] * AVG_GALON_PER_TX
        )

        tx_series = hist_df["jumlah_transaksi"].tolist()
        galon_series = hist_df["total_galon"].tolist()
        last_date = hist_df["tanggal"].iloc[-1]

        predictions = []
        for step in range(1, req.horizon_days + 1):
            target_date = last_date + timedelta(days=step)
            dow = target_date.dayofweek
            is_weekend = 1 if dow >= 5 else 0
            dom = target_date.day

            features = pd.DataFrame([{
                "day_of_week": dow,
                "is_weekend": is_weekend,
                "day_of_month": dom,
                "lag_1": tx_series[-1],
                "lag_2": tx_series[-2],
                "lag_3": tx_series[-3],
                "lag_7": tx_series[-7],
                "rolling_mean_3": float(np.mean(tx_series[-3:])),
                "rolling_mean_7": float(np.mean(tx_series[-7:])),
                "rolling_std_7": float(np.std(tx_series[-7:], ddof=1)),
                "galon_lag_1": galon_series[-1],
                "galon_rolling_7": float(np.mean(galon_series[-7:]))
            }])[FEATURE_COLS]

            pred_tx = max(0.0, float(model.predict(features)[0]))
            pred_galon = pred_tx * AVG_GALON_PER_TX

            predictions.append({
                "tanggal": target_date.strftime("%Y-%m-%d"),
                "hari": target_date.strftime("%A"),
                "prediksi_jumlah_transaksi": round(pred_tx, 1),
                "estimasi_total_galon": round(pred_galon, 1)
            })

            # Update series untuk prediksi iteratif hari berikutnya
            tx_series.append(pred_tx)
            galon_series.append(pred_galon)

        return {
            "status": "success",
            "model_used": artifacts["model_name"],
            "avg_galon_per_tx": AVG_GALON_PER_TX,
            "evaluation_table": EVALUATION_TABLE,
            "predictions": predictions
        }
    except Exception as e:
        raise HTTPException(status_code=500, detail=f"Gagal memproses prediksi: {str(e)}")


@app.post("/generate-insight")
def create_insight(req: InsightRequest):
    try:
        insight = generate_financial_insight(req.model_dump())
        return {
            "status": "success",
            "insight": insight
        }
    except Exception as e:
        raise HTTPException(status_code=500, detail=f"Gagal menghasilkan insight GenAI: {str(e)}")
