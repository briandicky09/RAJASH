import React, { useState } from 'react';
import {
  Sparkle,
  ArrowClockwise,
  Info,
  Drop,
  CalendarBlank,
  CheckCircle,
  WarningCircle,
  TrendUp,
  CaretUp,
  ClockCounterClockwise
} from '@phosphor-icons/react';
import { formatRupiah, formatTanggalIndonesia } from '../../utils/formatters';

/**
 * Menyorot angka nominal Rupiah dan jumlah transaksi dengan tebal secara aman tanpa HTML injection.
 */
function renderHighlightedText(text) {
  if (!text) return null;
  const parts = String(text).split(/(Rp[\d.]+|\b\d+\s+transaksi\b)/g);
  return parts.map((part, idx) =>
    /^(Rp[\d.]+|\d+\s+transaksi)$/.test(part) ? (
      <strong key={idx} style={{ color: 'var(--rj-text-primary)', fontWeight: 700 }}>
        {part}
      </strong>
    ) : (
      <React.Fragment key={idx}>{part}</React.Fragment>
    )
  );
}

/**
 * AIInsightCard - Modul Proyeksi Kebutuhan & Insight Keuangan (SRS FR-AIE-04, FR-AIE-05, FR-AIE-07, FR-AIE-08)
 */
export default function AIInsightCard({ aiData, onRefresh, isLoading = false, errorMessage = '' }) {
  const [isExpanded, setIsExpanded] = useState(false);
  const [isRefreshing, setIsRefreshing] = useState(false);
  const [showHistory, setShowHistory] = useState(false);

  const handleOpenPrediction = async () => {
    setIsExpanded(true);
    if (!aiData && onRefresh && !isLoading) {
      setIsRefreshing(true);
      try {
        await onRefresh();
      } finally {
        setTimeout(() => setIsRefreshing(false), 250);
      }
    }
  };

  const handleGenerate = async () => {
    if (isRefreshing || isLoading) return;
    setIsRefreshing(true);
    try {
      if (onRefresh) {
        await onRefresh();
      }
    } finally {
      setTimeout(() => {
        setIsRefreshing(false);
      }, 250);
    }
  };

  const predictions = aiData?.predictions || [];
  const tomorrow = predictions[0] || null;
  const insight = aiData?.insight || null;
  const historyEnd = aiData?.history_window?.end || null;
  const recentHistory = aiData?.recent_history || [];
  const historyCount = aiData?.history_count || recentHistory.length || 0;
  const noticeText = errorMessage || aiData?.status_notice || '';
  const busy = isLoading || isRefreshing;

  return (
    <div className="rj-ai-card p-3 p-md-4">
      {/* Header */}
      <div className="d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div className="d-flex align-items-center gap-2">
          <span className="rj-ai-icon-badge d-inline-flex align-items-center justify-content-center">
            <Sparkle size={19} weight="fill" />
          </span>
          <div>
            <div className="d-flex flex-wrap align-items-center gap-2">
              <h3 className="mb-0" style={{ fontSize: '1.08rem', fontWeight: 700, color: '#0f172a' }}>
                Prediksi Permintaan &amp; Insight Usaha
              </h3>
              {isExpanded && aiData?.is_demo && (
                <span className="rj-badge rj-badge-neutral" style={{ fontSize: '0.7rem' }}>
                  Mode Simulasi
                </span>
              )}
            </div>
            <p className="mb-0 mt-1" style={{ fontSize: '0.81rem', color: 'var(--rj-text-secondary)' }}>
              Estimasi kebutuhan galon harian dan ringkasan kondisi keuangan depot.
            </p>
          </div>
        </div>

        {!isExpanded ? (
          <button
            type="button"
            onClick={handleOpenPrediction}
            className="rj-ai-refresh-btn"
            aria-expanded={isExpanded}
          >
            <TrendUp size={15} weight="bold" />
            <span>Lihat Prediksi Besok</span>
          </button>
        ) : (
          <div className="d-flex flex-wrap align-items-center gap-2">
            <button
              type="button"
              onClick={handleGenerate}
              disabled={busy}
              className="rj-ai-refresh-btn"
            >
              <ArrowClockwise size={14} weight="bold" className={busy ? 'spin-animation' : ''} />
              <span>{busy ? 'Memproses...' : 'Perbarui Prediksi'}</span>
            </button>
            <button
              type="button"
              onClick={() => setIsExpanded(false)}
              className="rj-ai-secondary-btn"
              aria-expanded={isExpanded}
              title="Sembunyikan hasil prediksi"
            >
              <CaretUp size={14} weight="bold" />
              <span>Sembunyikan</span>
            </button>
          </div>
        )}
      </div>

      {/* Konten Prediksi & Insight (Muncul dengan animasi smooth saat diklik) */}
      <div className={`rj-ai-collapse${isExpanded ? ' rj-ai-collapse--open' : ''}`} aria-hidden={!isExpanded}>
        <div className="rj-ai-collapse-inner">
          {noticeText && (
            <div
              className="mb-3 px-3 py-2 d-flex flex-wrap align-items-center justify-content-between gap-2"
              role="status"
              style={{
                backgroundColor: errorMessage ? '#fef2f2' : '#fffbeb',
                border: `1px solid ${errorMessage ? '#fecaca' : '#fde68a'}`,
                color: errorMessage ? '#991b1b' : '#92400e',
                borderRadius: '10px',
                fontSize: '0.79rem'
              }}
            >
              <span className="d-flex align-items-center gap-2">
                <WarningCircle size={16} weight="fill" style={{ flexShrink: 0 }} />
                <span>{noticeText}</span>
              </span>
              {errorMessage && (
                <button
                  type="button"
                  onClick={handleGenerate}
                  disabled={busy}
                  className="rj-ai-secondary-btn py-1 px-2"
                  style={{ fontSize: '0.74rem' }}
                >
                  Coba Lagi
                </button>
              )}
            </div>
          )}

          {isLoading && !aiData ? (
            <div
              className="rj-ai-insight-panel rj-ai-panel-animate p-4 text-center"
              style={{
                fontSize: '0.84rem',
                color: 'var(--rj-text-secondary)'
              }}
            >
              Menghitung estimasi permintaan galon untuk 3 hari ke depan...
            </div>
          ) : errorMessage && !aiData ? (
            <div
              className="rj-ai-insight-panel rj-ai-panel-animate p-4 text-center"
              style={{
                fontSize: '0.84rem',
                color: '#991b1b'
              }}
            >
              {errorMessage}
            </div>
          ) : (
            <div className="row g-3">
              {/* Kolom 1: Estimasi Kebutuhan Galon */}
              <div className="col-12 col-lg-5">
                <div className="rj-ai-forecast-panel rj-ai-panel-animate p-3 h-100 d-flex flex-column justify-content-between">
                  <div>
                    <div className="mb-2">
                      <span
                        style={{
                          fontSize: '0.75rem',
                          fontWeight: 600,
                          color: '#475569',
                          textTransform: 'uppercase',
                          letterSpacing: '0.02em'
                        }}
                      >
                        Estimasi Hari Berikutnya{' '}
                        {tomorrow
                          ? `(${tomorrow.hari_id || tomorrow.hari}, ${formatTanggalIndonesia(tomorrow.tanggal)})`
                          : ''}
                      </span>
                    </div>

                    {tomorrow ? (
                      <>
                        <div className="d-flex flex-wrap align-items-baseline gap-2 mb-2">
                          <span
                            className="font-tabular fw-bold"
                            style={{ fontSize: '1.7rem', color: '#0f172a', lineHeight: 1.15 }}
                          >
                            ±{Math.round(tomorrow.estimasi_total_galon)} galon
                          </span>
                          <span
                            className="font-tabular fw-semibold"
                            style={{ fontSize: '0.88rem', color: '#2563eb' }}
                          >
                            (~{Math.round(tomorrow.prediksi_jumlah_transaksi)} transaksi)
                          </span>
                        </div>

                        <div
                          className="d-flex flex-wrap align-items-center gap-3 mb-2"
                          style={{ fontSize: '0.82rem', color: '#334155' }}
                        >
                          <span className="d-inline-flex align-items-center gap-1">
                            <Drop size={14} weight="fill" style={{ color: '#2563eb' }} />
                            Mineral: <strong style={{ color: '#0f172a' }}>{tomorrow.estimasi_galon_mineral} galon</strong>
                          </span>
                          <span className="d-inline-flex align-items-center gap-1">
                            <Drop size={14} weight="fill" style={{ color: '#60a5fa' }} />
                            RO: <strong style={{ color: '#0f172a' }}>{tomorrow.estimasi_galon_ro} galon</strong>
                          </span>
                        </div>

                        {tomorrow.estimasi_omzet_rp > 0 && (
                          <div
                            className="mb-3"
                            style={{ fontSize: '0.8rem', color: '#475569' }}
                          >
                            Estimasi omzet penjualan:{' '}
                            <strong className="font-tabular" style={{ color: '#0f172a' }}>
                              {formatRupiah(tomorrow.estimasi_omzet_rp)}
                            </strong>
                          </div>
                        )}

                        {/* Proyeksi 3 Hari */}
                        {predictions.length > 0 && (
                          <div className="d-flex flex-column gap-2 mt-2">
                            <div
                              style={{
                                fontSize: '0.75rem',
                                fontWeight: 600,
                                color: '#475569'
                              }}
                            >
                              Proyeksi {predictions.length} Hari Ke Depan:
                            </div>
                            {predictions.map((p, idx) => (
                              <div
                                key={p.tanggal}
                                className={`rj-ai-forecast-row px-3 py-2 d-flex align-items-center justify-content-between gap-2${
                                  idx === 0 ? ' rj-ai-forecast-row--active' : ''
                                }`}
                              >
                                <span className="d-inline-flex align-items-center gap-2 text-truncate">
                                  <CalendarBlank size={14} style={{ color: '#64748b', flexShrink: 0 }} />
                                  <span style={{ color: '#0f172a' }}>
                                    <strong>{p.hari_id || p.hari}</strong>{' '}
                                    <span style={{ color: '#64748b' }}>
                                      ({formatTanggalIndonesia(p.tanggal)})
                                    </span>
                                  </span>
                                </span>
                                <span className="font-tabular fw-bold" style={{ whiteSpace: 'nowrap', color: '#0f172a' }}>
                                  ~{Math.round(p.prediksi_jumlah_transaksi)} tx · {Math.round(p.estimasi_total_galon)} galon
                                </span>
                              </div>
                            ))}
                          </div>
                        )}
                      </>
                    ) : (
                      <p className="mb-0" style={{ fontSize: '0.8rem', color: 'var(--rj-text-secondary)' }}>
                        Data historis belum mencukupi untuk menghitung estimasi (minimal 7 hari terakhir).
                      </p>
                    )}
                  </div>

                  {historyEnd && (
                    <div
                      className="mt-3 pt-2"
                      style={{
                        borderTop: '1px solid rgba(148, 163, 184, 0.35)',
                        fontSize: '0.74rem',
                        color: '#475569'
                      }}
                    >
                      Basis data transaksi terakhir:{' '}
                      <strong style={{ color: '#0f172a' }}>{formatTanggalIndonesia(historyEnd)}</strong>
                    </div>
                  )}
                </div>
              </div>

              {/* Kolom 2: Ringkasan & Rekomendasi Operasional */}
              <div className="col-12 col-lg-7">
                <div className="rj-ai-insight-panel rj-ai-panel-animate rj-ai-panel-animate--delay p-3 p-md-4 h-100 d-flex flex-column justify-content-between">
                  <div className="d-flex flex-column gap-3">
                    <div>
                      <div className="fw-bold mb-1" style={{ fontSize: '0.85rem', color: '#0f172a' }}>
                        Ringkasan Kondisi Keuangan:
                      </div>
                      <p
                        className="mb-0"
                        style={{ fontSize: '0.815rem', color: '#475569', lineHeight: 1.52 }}
                      >
                        {insight?.ringkasan_kondisi
                          ? renderHighlightedText(insight.ringkasan_kondisi)
                          : 'Ringkasan kondisi keuangan akan tampil setelah data periode berhasil dimuat.'}
                      </p>
                    </div>

                    {insight?.analisis_arus_kas && (
                      <div>
                        <div className="fw-bold mb-1" style={{ fontSize: '0.835rem', color: '#0f172a' }}>
                          Sorotan Biaya Operasional:
                        </div>
                        <p
                          className="mb-0"
                          style={{ fontSize: '0.805rem', color: '#475569', lineHeight: 1.5 }}
                        >
                          {renderHighlightedText(insight.analisis_arus_kas)}
                        </p>
                      </div>
                    )}

                    {insight?.peringatan_piutang && (
                      <div className="rj-ai-receivable-callout px-3 py-2 d-flex align-items-start gap-2">
                        <WarningCircle
                          size={17}
                          weight="fill"
                          style={{ color: '#d97706', flexShrink: 0, marginTop: '2px' }}
                        />
                        <span style={{ lineHeight: 1.48 }}>
                          <strong style={{ color: '#0f172a' }}>Piutang:</strong>{' '}
                          {renderHighlightedText(insight.peringatan_piutang)}
                        </span>
                      </div>
                    )}

                    {Array.isArray(insight?.rekomendasi_aksi) && insight.rekomendasi_aksi.length > 0 && (
                      <div>
                        <div className="fw-bold mb-2" style={{ fontSize: '0.835rem', color: '#0f172a' }}>
                          Rekomendasi Aksi Operasional:
                        </div>
                        <ul className="list-unstyled mb-0 d-flex flex-column gap-2">
                          {insight.rekomendasi_aksi.slice(0, 3).map((rec, i) => (
                            <li
                              key={i}
                              className="d-flex align-items-start gap-2"
                              style={{ fontSize: '0.8rem', color: '#475569', lineHeight: 1.45 }}
                            >
                              <CheckCircle
                                size={16}
                                weight="fill"
                                style={{ color: '#2563eb', flexShrink: 0, marginTop: '2px' }}
                              />
                              <span>{rec}</span>
                            </li>
                          ))}
                        </ul>
                      </div>
                    )}
                  </div>

                  <div>
                    {showHistory && recentHistory.length > 0 && (
                      <div
                        className="mt-3 p-2"
                        style={{
                          backgroundColor: '#f8fafc',
                          border: '1px solid #e2e8f0',
                          borderRadius: '10px',
                          fontSize: '0.74rem'
                        }}
                      >
                        <div className="fw-semibold mb-1" style={{ color: '#0f172a' }}>
                          Riwayat Analisis Tersimpan di Database ({historyCount} total):
                        </div>
                        <div className="d-flex flex-column gap-1">
                          {recentHistory.map((item) => (
                            <div
                              key={item.id}
                              className="d-flex flex-wrap justify-content-between gap-2 py-1"
                              style={{ borderTop: '1px solid #e2e8f0', color: '#475569' }}
                            >
                              <span>
                                <strong>{item.periode}</strong> · ±{Math.round(item.predicted_tomorrow_galon || 0)} galon
                              </span>
                              <span style={{ color: '#64748b' }}>
                                {item.created_at
                                  ? new Date(item.created_at).toLocaleString('id-ID', {
                                      day: '2-digit',
                                      month: 'short',
                                      hour: '2-digit',
                                      minute: '2-digit'
                                    })
                                  : '-'}
                              </span>
                            </div>
                          ))}
                        </div>
                      </div>
                    )}

                    {/* Disclaimer Non-Teknis & Toggle Riwayat (SRS FR-AIE-08) */}
                    <div
                      className="d-flex flex-wrap align-items-center justify-content-between gap-2 pt-2 mt-3"
                      style={{
                        borderTop: '1px solid #e2e8f0',
                        fontSize: '0.74rem',
                        color: '#64748b'
                      }}
                    >
                      <span className="d-flex align-items-center gap-2">
                        <Info size={15} weight="fill" style={{ color: '#2563eb', flexShrink: 0 }} />
                        <span>
                          <strong style={{ color: '#334155' }}>Catatan:</strong>{' '}
                          {aiData?.disclaimer ||
                            'Hasil analisis ini merupakan estimasi bantuan operasional, bukan angka pembukuan resmi.'}
                        </span>
                      </span>

                      {recentHistory.length > 0 && (
                        <button
                          type="button"
                          onClick={() => setShowHistory((prev) => !prev)}
                          className="btn-rj-ghost py-1 px-2"
                          style={{ fontSize: '0.73rem', color: '#2563eb' }}
                        >
                          <ClockCounterClockwise size={14} />
                          <span>{showHistory ? 'Tutup Riwayat' : `Riwayat (${historyCount})`}</span>
                        </button>
                      )}
                    </div>
                  </div>
                </div>
              </div>
            </div>
          )}
        </div>
      </div>
    </div>
  );
}
