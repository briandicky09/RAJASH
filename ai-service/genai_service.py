import os
import json
from google import genai
from google.genai import types
from pydantic import BaseModel, Field

class FinancialInsightOutput(BaseModel):
    ringkasan_kondisi: str = Field(description="Ringkasan singkat kondisi keuangan periode ini dalam 2-3 kalimat.")
    analisis_arus_kas: str = Field(description="Analisis pemasukan, pengeluaran operasional terbesar, dan laba bersih.")
    peringatan_piutang: str = Field(description="Peringatan dan prioritas penagihan piutang pelanggan yang belum lunas.")
    rekomendasi_aksi: list[str] = Field(description="3 rekomendasi praktis untuk pemilik depot air berdasarkan data & prediksi.")

def generate_financial_insight(payload: dict) -> dict:
    api_key = os.environ.get("GEMINI_API_KEY")
    if not api_key:
        raise ValueError("GEMINI_API_KEY belum diset di environment variable.")

    client = genai.Client(api_key=api_key)

    system_instruction = (
        "Kamu adalah asisten konsultan keuangan bisnis UMKM untuk Depot Air Minum Isi Ulang RAJASH "
        "di Banda Aceh (milik Pak Dedy Darmansyah). Gunakan Bahasa Indonesia yang lugas, ramah, "
        "praktis, dan langsung berorientasi pada keputusan operasional harian depot air minum."
    )

    prompt = f"""
    Analisis rekap data keuangan dan prediksi operasional Depot Air Minum Isi Ulang RAJASH berikut:
    {json.dumps(payload, indent=2, ensure_ascii=False)}

    Berikan analisis yang tajam meliputi kondisi laba bersih, sorotan pengeluaran operasional
    (seperti BBM becak, gaji karyawan, listrik/genset, perawatan air), status piutang belum lunas,
    serta langkah persiapan stok/operasional menghadapi prediksi pesanan ke depan.
    """

    preferred = os.environ.get("GEMINI_MODEL", "gemini-3.5-flash-lite")
    candidate_models = list(
        dict.fromkeys(
            [
                preferred,
                "gemini-3.5-flash-lite",
                "gemini-flash-lite-latest",
                "gemini-3.1-flash-lite",
                "gemini-3-flash-preview",
            ]
        )
    )

    last_error = None
    for model_name in candidate_models:
        try:
            response = client.models.generate_content(
                model=model_name,
                contents=prompt,
                config=types.GenerateContentConfig(
                    system_instruction=system_instruction,
                    response_mime_type="application/json",
                    response_schema=FinancialInsightOutput,
                    temperature=0.3,
                ),
            )
            return json.loads(response.text)
        except Exception as exc:
            last_error = exc

    raise RuntimeError(f"Semua model Gemini gagal merespons: {last_error}")
