import React, { useId, useState } from 'react';
import { formatRupiah, formatTanggalIndonesia } from '../../utils/formatters';

function formatCompactRupiah(value) {
  const num = Number(value || 0);
  if (num === 0) return 'Rp0';
  if (num >= 1000000) {
    const jt = num / 1000000;
    return `Rp${Number.isInteger(jt) ? jt : jt.toFixed(1).replace('.', ',')}jt`;
  }
  if (num >= 1000) {
    return `Rp${Math.round(num / 1000)}rb`;
  }
  return `Rp${Math.round(num)}`;
}

function buildLinePath(points) {
  if (!points.length) return '';
  return points.map((pt, idx) => `${idx === 0 ? 'M' : 'L'} ${pt.x.toFixed(2)} ${pt.y.toFixed(2)}`).join(' ');
}

function buildAreaPath(points, baselineY) {
  if (!points.length) return '';
  const line = buildLinePath(points);
  const last = points[points.length - 1];
  const first = points[0];
  return `${line} L ${last.x.toFixed(2)} ${baselineY.toFixed(2)} L ${first.x.toFixed(2)} ${baselineY.toFixed(2)} Z`;
}

/**
 * FinancialLineChart - Grafik Time Series (Line Chart) tren arus kas harian
 * Membandingkan Kas Diterima, Penjualan Kredit (Piutang Baru), dan Pengeluaran Operasional.
 */
export default function FinancialLineChart({ series = [] }) {
  const [hoveredIdx, setHoveredIdx] = useState(null);
  const gradientId = useId();

  if (!series || series.length === 0) {
    return (
      <div
        className="text-center py-5"
        style={{ fontSize: '0.85rem', color: 'var(--rj-text-secondary)' }}
      >
        Belum ada data transaksi pada periode ini untuk ditampilkan pada grafik.
      </div>
    );
  }

  const rawMax = Math.max(
    100000,
    ...series.map((d) =>
      Math.max(Number(d.cashIn || 0), Number(d.creditSales || 0), Number(d.expense || 0))
    )
  );
  // Bulatkan batas atas sumbu Y agar kelipatan grid rapi (dibagi 3 interval)
  const stepUnit = rawMax >= 1000000 ? 300000 : rawMax >= 300000 ? 150000 : 30000;
  const maxValue = Math.ceil(rawMax / stepUnit) * stepUnit;

  const padLeft = 58;
  const padRight = 24;
  const padTop = 16;
  const padBottom = 32;
  const svgHeight = 236;
  const svgWidth = Math.max(560, padLeft + padRight + Math.max(0, series.length - 1) * 68);
  const plotWidth = svgWidth - padLeft - padRight;
  const plotHeight = svgHeight - padTop - padBottom;
  const baselineY = padTop + plotHeight;

  const getX = (idx) => {
    if (series.length === 1) return padLeft + plotWidth / 2;
    return padLeft + (idx / (series.length - 1)) * plotWidth;
  };

  const getY = (val) => {
    const clamped = Math.max(0, Number(val || 0));
    return baselineY - (clamped / maxValue) * plotHeight;
  };

  const cashPoints = series.map((item, idx) => ({
    x: getX(idx),
    y: getY(item.cashIn),
    value: Number(item.cashIn || 0)
  }));
  const creditPoints = series.map((item, idx) => ({
    x: getX(idx),
    y: getY(item.creditSales),
    value: Number(item.creditSales || 0)
  }));
  const expensePoints = series.map((item, idx) => ({
    x: getX(idx),
    y: getY(item.expense),
    value: Number(item.expense || 0)
  }));

  const yTicks = [0, 1 / 3, 2 / 3, 1].map((ratio) => {
    const val = Math.round(maxValue * ratio);
    return {
      val,
      y: getY(val),
      label: formatCompactRupiah(val)
    };
  });

  const hitColWidth = series.length === 1 ? plotWidth : plotWidth / Math.max(1, series.length - 1);

  return (
    <div>
      {/* Legenda Grafik */}
      <div className="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <div className="d-flex flex-wrap align-items-center gap-3" style={{ fontSize: '0.78rem' }}>
          <div className="d-inline-flex align-items-center gap-2">
            <span
              style={{
                width: '14px',
                height: '3px',
                borderRadius: '999px',
                backgroundColor: '#2563EB',
                display: 'inline-block'
              }}
            />
            <span style={{ color: 'var(--rj-text-secondary)', fontWeight: 500 }}>
              Kas Diterima (Tunai + Cicilan)
            </span>
          </div>
          <div className="d-inline-flex align-items-center gap-2">
            <span
              style={{
                width: '14px',
                height: '3px',
                borderRadius: '999px',
                backgroundColor: '#60A5FA',
                display: 'inline-block'
              }}
            />
            <span style={{ color: 'var(--rj-text-secondary)', fontWeight: 500 }}>
              Penjualan Kredit (Piutang Baru)
            </span>
          </div>
          <div className="d-inline-flex align-items-center gap-2">
            <span
              style={{
                width: '14px',
                height: '3px',
                borderRadius: '999px',
                backgroundColor: '#475569',
                display: 'inline-block'
              }}
            />
            <span style={{ color: 'var(--rj-text-secondary)', fontWeight: 500 }}>
              Pengeluaran Operasional
            </span>
          </div>
        </div>
      </div>

      {/* Tooltip / Info Bar Aktif */}
      <div
        className="px-3 py-2 mb-3 d-flex flex-wrap align-items-center justify-content-between gap-2"
        style={{
          backgroundColor: 'var(--rj-bg)',
          border: '1px solid var(--rj-border)',
          borderRadius: '8px',
          minHeight: '42px',
          fontSize: '0.8rem'
        }}
      >
        {hoveredIdx !== null && series[hoveredIdx] ? (
          <>
            <span className="fw-semibold" style={{ color: 'var(--rj-text-primary)' }}>
              {formatTanggalIndonesia(series[hoveredIdx].date)}
            </span>
            <div className="d-flex flex-wrap gap-2 gap-sm-3 font-tabular" style={{ minWidth: 0 }}>
              <span>
                Kas Diterima:{' '}
                <strong style={{ color: '#2563EB' }}>
                  {formatRupiah(series[hoveredIdx].cashIn)}
                </strong>
              </span>
              <span>
                Kredit:{' '}
                <strong style={{ color: '#1D4ED8' }}>
                  {formatRupiah(series[hoveredIdx].creditSales)}
                </strong>
              </span>
              <span>
                Pengeluaran:{' '}
                <strong style={{ color: '#111827' }}>
                  {formatRupiah(series[hoveredIdx].expense)}
                </strong>
              </span>
            </div>
          </>
        ) : (
          <span style={{ color: 'var(--rj-text-secondary)' }}>
            Arahkan kursor atau ketuk titik grafik untuk melihat rincian nominal per tanggal.
          </span>
        )}
      </div>

      {/* Area Grafik Time Series (Line Chart) */}
      <div style={{ overflowX: 'auto', WebkitOverflowScrolling: 'touch' }}>
        <svg
          viewBox={`0 0 ${svgWidth} ${svgHeight}`}
          style={{
            width: '100%',
            minWidth: series.length > 8 ? `${svgWidth}px` : '100%',
            height: 'auto',
            display: 'block',
            overflow: 'visible'
          }}
          role="img"
          aria-label="Grafik garis time series tren kas diterima, penjualan kredit, dan pengeluaran operasional"
        >
          <defs>
            <linearGradient id={gradientId} x1="0" y1="0" x2="0" y2="1">
              <stop offset="0%" stopColor="#2563EB" stopOpacity="0.16" />
              <stop offset="100%" stopColor="#2563EB" stopOpacity="0.01" />
            </linearGradient>
          </defs>

          {/* Garis Grid Horizontal & Label Sumbu Y */}
          {yTicks.map((tick) => (
            <g key={tick.val}>
              <line
                x1={padLeft}
                y1={tick.y}
                x2={svgWidth - padRight}
                y2={tick.y}
                stroke={tick.val === 0 ? '#CBD5E1' : '#E2E8F0'}
                strokeWidth={tick.val === 0 ? 1.2 : 1}
                strokeDasharray={tick.val === 0 ? undefined : '4 4'}
              />
              <text
                x={padLeft - 8}
                y={tick.y + 4}
                textAnchor="end"
                style={{
                  fontSize: '10.5px',
                  fill: '#64748B',
                  fontFamily: 'var(--rj-mono-font, monospace)'
                }}
              >
                {tick.label}
              </text>
            </g>
          ))}

          {/* Garis Panduan Vertikal Saat Hover/Aktif */}
          {hoveredIdx !== null && cashPoints[hoveredIdx] && (
            <line
              x1={cashPoints[hoveredIdx].x}
              y1={padTop}
              x2={cashPoints[hoveredIdx].x}
              y2={baselineY}
              stroke="#93C5FD"
              strokeWidth="1.5"
              strokeDasharray="4 3"
            />
          )}

          {/* Area Gradien Bawah Garis Kas Diterima */}
          {series.length > 1 && (
            <path d={buildAreaPath(cashPoints, baselineY)} fill={`url(#${gradientId})`} />
          )}

          {/* Garis Series: Pengeluaran Operasional */}
          {series.length > 1 && (
            <path
              d={buildLinePath(expensePoints)}
              fill="none"
              stroke="#475569"
              strokeWidth="2.2"
              strokeLinecap="round"
              strokeLinejoin="round"
            />
          )}

          {/* Garis Series: Penjualan Kredit */}
          {series.length > 1 && (
            <path
              d={buildLinePath(creditPoints)}
              fill="none"
              stroke="#60A5FA"
              strokeWidth="2.2"
              strokeLinecap="round"
              strokeLinejoin="round"
            />
          )}

          {/* Garis Series Utama: Kas Diterima */}
          {series.length > 1 && (
            <path
              d={buildLinePath(cashPoints)}
              fill="none"
              stroke="#2563EB"
              strokeWidth="2.6"
              strokeLinecap="round"
              strokeLinejoin="round"
            />
          )}

          {/* Titik Data + Label Tanggal Sumbu X + Area Interaktif per Tanggal */}
          {series.map((item, idx) => {
            const isSelected = hoveredIdx === idx;
            const x = getX(idx);
            const hitStart = idx === 0 ? padLeft - 12 : x - hitColWidth / 2;
            const hitEnd =
              idx === series.length - 1 ? svgWidth - padRight + 12 : x + hitColWidth / 2;
            const hitX = series.length === 1 ? padLeft : hitStart;
            const hitWidth = series.length === 1 ? plotWidth : Math.max(20, hitEnd - hitStart);
            const shortDateLabel = formatTanggalIndonesia(item.date, { shortMonth: true }).replace(
              /\s+\d{4}$/,
              ''
            );

            return (
              <g key={item.date}>
                {/* Titik Pengeluaran */}
                <circle
                  cx={x}
                  cy={expensePoints[idx].y}
                  r={isSelected ? 5 : 3.5}
                  fill="#475569"
                  stroke="#FFFFFF"
                  strokeWidth="1.8"
                />

                {/* Titik Penjualan Kredit */}
                <circle
                  cx={x}
                  cy={creditPoints[idx].y}
                  r={isSelected ? 5 : 3.5}
                  fill="#60A5FA"
                  stroke="#FFFFFF"
                  strokeWidth="1.8"
                />

                {/* Titik Kas Diterima */}
                <circle
                  cx={x}
                  cy={cashPoints[idx].y}
                  r={isSelected ? 5.5 : 4}
                  fill="#2563EB"
                  stroke="#FFFFFF"
                  strokeWidth="2"
                />

                {/* Label Tanggal Sumbu X */}
                <text
                  x={x}
                  y={svgHeight - 8}
                  textAnchor="middle"
                  style={{
                    fontSize: '11px',
                    fontWeight: isSelected ? 700 : 500,
                    fill: isSelected ? '#2563EB' : '#64748B',
                    fontFamily: 'var(--rj-mono-font, monospace)'
                  }}
                >
                  {shortDateLabel}
                </text>

                {/* Area Hit Target Interaktif */}
                <rect
                  x={hitX}
                  y={padTop}
                  width={Math.max(24, hitWidth)}
                  height={plotHeight + padBottom}
                  fill="transparent"
                  style={{ cursor: 'pointer', outline: 'none' }}
                  tabIndex={0}
                  role="button"
                  aria-label={`Data tanggal ${formatTanggalIndonesia(item.date)}: Kas diterima ${formatRupiah(item.cashIn)}, Penjualan kredit ${formatRupiah(item.creditSales)}, Pengeluaran ${formatRupiah(item.expense)}`}
                  onMouseEnter={() => setHoveredIdx(idx)}
                  onMouseLeave={() => setHoveredIdx(null)}
                  onFocus={() => setHoveredIdx(idx)}
                  onBlur={() => setHoveredIdx(null)}
                  onClick={() => setHoveredIdx(idx)}
                />
              </g>
            );
          })}
        </svg>
      </div>
    </div>
  );
}
