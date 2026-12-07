import React, { useState } from 'react';
import {
  Sparkle,
  ArrowClockwise,
  Info,
  Drop,
  CalendarBlank,
  CheckCircle,
  WarningCircle
} from '@phosphor-icons/react';
import { formatRupiah, formatTanggalIndonesia } from '../../utils/formatters';

/**
 * AIInsightCard - Modul Proyeksi Kebutuhan & Insight Keuangan (SRS FR-AIE-04, FR-AIE-05, FR-AIE-07, FR-AIE-08)
 */
export default function AIInsightCard({ aiData, onRefresh, isLoading = false }) {
  const [isRefreshing, setIsRefreshing] = useState(false);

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
  const busy = isLoading || isRefreshing;

  return (
    <div
      className="rj-card p-3 p-md-4"
      style={{
        borderColor: 'var(--rj-primary-border)',
        backgroundColor: 'var(--rj-white)'
      }}
    >
      {/* Header */}
      <div className="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <div className="d-flex align-items-center gap-2">
          <span
            className="d-inline-flex align-items-center justify-content-center"
            style={{
              width: '36px',
              height: '36px',
              borderRadius: '10px',
              backgroundColor: 'var(--rj-primary-subtle)',
              color: 'var(--rj-primary)',
              flexShrink: 0
            }}
          >
            <Sparkle size={19} weight="fill" />
          </span>
          <div>
            <div className="d-flex flex-wrap align-items-center gap-2">
              <h3 className="mb-0" style={{ fontSize: '1.05rem', fontWeight: 700 }}>
                Prediksi Permintaan &amp; Insight Usaha
              </h3>
              {aiData?.is_demo && (
                <span className="rj-badge rj-badge-neutral" style={{ fontSize: '0.7rem' }}>
                  Mode Simulasi
                </span>
              )}
            </div>
            <p className="mb-0 mt-1" style={{ fontSize: '0.8rem', color: 'var(--rj-text-secondary)' }}>
              Estimasi kebutuhan galon harian dan ringkasan kondisi keuangan depot.
            </p>
          </div>
        </div>

        <button
          type="button"
          onClick={handleGenerate}
          disabled={busy}
          className="btn-rj-secondary py-1 px-3"
          style={{ fontSize: '0.78rem' }}
        >
          <ArrowClockwise size={14} className={busy ? 'spin-animation' : ''} />
          <span>{busy ? 'Memproses...' : 'Perbarui Prediksi'}</span>
        </button>
      </div>

      {isLoading && !aiData ? (
        <div
          className="p-4 text-center"
          style={{
            backgroundColor: 'var(--rj-bg)',
            border: '1px solid var(--rj-border)',
            borderRadius: '10px',
            fontSize: '0.84rem',
            color: 'var(--rj-text-secondary)'
          }}
        >
          Menghitung estimasi permintaan galon untuk 3 hari ke depan...
        </div>
      ) : (
        <div className="row g-3">
          {/* Kolom 1: Estimasi Kebutuhan Galon */}
          <div className="col-12 col-lg-5">
            <div
              className="p-3 h-100 d-flex flex-column justify-content-between"
              style={{
                backgroundColor: 'var(--rj-bg)',
                border: '1px solid var(--rj-border)',
                borderRadius: '10px'
              }}
            >
              <div>
                <div className="mb-2">
                  <span
                    style={{
                      fontSize: '0.76rem',
                      fontWeight: 700,
                      color: 'var(--rj-text-secondary)',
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
                    <div className="d-flex flex-wrap align-items-baseline gap-2 mb-1">
                      <span
                        className="font-tabular fw-bold"
                        style={{ fontSize: '1.5rem', color: 'var(--rj-text-primary)', lineHeight: 1.2 }}
                      >
                        ±{Math.round(tomorrow.estimasi_total_galon)} galon
                      </span>
                      <span
                        className="font-tabular fw-semibold"
                        style={{ fontSize: '0.85rem', color: 'var(--rj-primary)' }}
                      >
                        (~{Math.round(tomorrow.prediksi_jumlah_transaksi)} transaksi)
                      </span>
                    </div>

                    <div
                      className="d-flex flex-wrap align-items-center gap-3 mb-2"
                      style={{ fontSize: '0.8rem', color: 'var(--rj-text-secondary)' }}
                    >
                      <span className="d-inline-flex align-items-center gap-1">
                        <Drop size={14} weight="fill" style={{ color: 'var(--rj-primary)' }} />
                        Mineral: <strong style={{ color: 'var(--rj-text-primary)' }}>{tomorrow.estimasi_galon_mineral} galon</strong>
                      </span>
                      <span className="d-inline-flex align-items-center gap-1">
                        <Drop size={14} weight="fill" style={{ color: '#1D4ED8' }} />
                        RO: <strong style={{ color: 'var(--rj-text-primary)' }}>{tomorrow.estimasi_galon_ro} galon</strong>
                      </span>
                    </div>

                    {tomorrow.estimasi_omzet_rp > 0 && (
                      <div
                        className="mb-3"
                        style={{ fontSize: '0.78rem', color: 'var(--rj-text-secondary)' }}
                      >
                        Estimasi omzet penjualan:{' '}
                        <strong className="font-tabular" style={{ color: 'var(--rj-text-primary)' }}>
                          {formatRupiah(tomorrow.estimasi_omzet_rp)}
                        </strong>
                      </div>
                    )}

                    {/* Proyeksi 3 Hari */}
                    {predictions.length > 0 && (
                      <div className="d-flex flex-column gap-1 mt-2">
                        <div
                          style={{
                            fontSize: '0.73rem',
                            fontWeight: 600,
                            color: 'var(--rj-text-secondary)',
                            marginBottom: '2px'
                          }}
                        >
                          Proyeksi {predictions.length} Hari Ke Depan:
                        </div>
                        {predictions.map((p, idx) => (
                          <div
                            key={p.tanggal}
                            className="px-2 py-1 d-flex align-items-center justify-content-between gap-2"
                            style={{
                              backgroundColor: idx === 0 ? 'var(--rj-primary-subtle)' : 'var(--rj-white)',
                              border: `1px solid ${idx === 0 ? 'var(--rj-primary-border)' : 'var(--rj-border-subtle)'}`,
                              borderRadius: '8px',
                              fontSize: '0.77rem'
                            }}
                          >
                            <span className="d-inline-flex align-items-center gap-1 text-truncate">
                              <CalendarBlank size={13} style={{ color: 'var(--rj-primary)', flexShrink: 0 }} />
                              <strong>{p.hari_id || p.hari}</strong>
                              <span style={{ color: 'var(--rj-text-secondary)' }}>
                                ({formatTanggalIndonesia(p.tanggal)})
                              </span>
                            </span>
                            <span className="font-tabular fw-semibold" style={{ whiteSpace: 'nowrap' }}>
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
                    borderTop: '1px solid var(--rj-border-subtle)',
                    fontSize: '0.72rem',
                    color: 'var(--rj-text-secondary)'
                  }}
                >
                  Basis data transaksi terakhir: <strong>{formatTanggalIndonesia(historyEnd)}</strong>
                </div>
              )}
            </div>
          </div>

          {/* Kolom 2: Ringkasan & Rekomendasi Operasional */}
          <div className="col-12 col-lg-7">
            <div
              className="p-3 h-100 d-flex flex-column justify-content-between"
              style={{
                backgroundColor: 'var(--rj-bg)',
                border: '1px solid var(--rj-border)',
                borderRadius: '10px'
              }}
            >
              <div className="d-flex flex-column gap-2">
                <div>
                  <div className="fw-semibold mb-1" style={{ fontSize: '0.83rem', color: 'var(--rj-text-primary)' }}>
                    Ringkasan Kondisi Keuangan:
                  </div>
                  <p
                    className="mb-0"
                    style={{ fontSize: '0.805rem', color: 'var(--rj-text-secondary)', lineHeight: 1.5 }}
                  >
                    {insight?.ringkasan_kondisi ||
                      'Ringkasan kondisi keuangan akan tampil setelah data periode berhasil dimuat.'}
                  </p>
                </div>

                {insight?.analisis_arus_kas && (
                  <div>
                    <div className="fw-semibold mb-1" style={{ fontSize: '0.81rem', color: 'var(--rj-text-primary)' }}>
                      Sorotan Biaya Operasional:
                    </div>
                    <p
                      className="mb-0"
                      style={{ fontSize: '0.795rem', color: 'var(--rj-text-secondary)', lineHeight: 1.48 }}
                    >
                      {insight.analisis_arus_kas}
                    </p>
                  </div>
                )}

                {insight?.peringatan_piutang && (
                  <div
                    className="px-2 py-2 d-flex align-items-start gap-2"
                    style={{
                      backgroundColor: 'var(--rj-white)',
                      border: '1px solid var(--rj-border-subtle)',
                      borderRadius: '8px',
                      fontSize: '0.785rem',
                      color: 'var(--rj-text-secondary)'
                    }}
                  >
                    <WarningCircle
                      size={16}
                      weight="fill"
                      style={{ color: '#D97706', flexShrink: 0, marginTop: '2px' }}
                    />
                    <span>
                      <strong style={{ color: 'var(--rj-text-primary)' }}>Piutang:</strong>{' '}
                      {insight.peringatan_piutang}
                    </span>
                  </div>
                )}

                {Array.isArray(insight?.rekomendasi_aksi) && insight.rekomendasi_aksi.length > 0 && (
                  <div>
                    <div className="fw-semibold mb-1" style={{ fontSize: '0.81rem', color: 'var(--rj-text-primary)' }}>
                      Rekomendasi Aksi Operasional:
                    </div>
                    <ul className="list-unstyled mb-0 d-flex flex-column gap-1">
                      {insight.rekomendasi_aksi.slice(0, 3).map((rec, i) => (
                        <li
                          key={i}
                          className="d-flex align-items-start gap-2"
                          style={{ fontSize: '0.785rem', color: 'var(--rj-text-secondary)', lineHeight: 1.4 }}
                        >
                          <CheckCircle
                            size={15}
                            weight="fill"
                            style={{ color: 'var(--rj-primary)', flexShrink: 0, marginTop: '2px' }}
                          />
                          <span>{rec}</span>
                        </li>
                      ))}
                    </ul>
                  </div>
                )}
              </div>

              {/* Disclaimer Non-Teknis (SRS FR-AIE-08) */}
              <div
                className="d-flex align-items-center gap-1 pt-2 mt-3"
                style={{
                  borderTop: '1px solid var(--rj-border-subtle)',
                  fontSize: '0.72rem',
                  color: 'var(--rj-text-secondary)'
                }}
              >
                <Info size={14} weight="fill" style={{ color: 'var(--rj-primary)', flexShrink: 0 }} />
                <span>
                  <strong>Catatan:</strong>{' '}
                  {aiData?.disclaimer ||
                    'Hasil analisis ini merupakan estimasi bantuan operasional, bukan angka pembukuan resmi.'}
                </span>
              </div>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
