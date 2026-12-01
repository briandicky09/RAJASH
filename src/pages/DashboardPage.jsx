import React, { useState, useEffect, useCallback, useMemo, useRef } from 'react';
import { Link } from 'react-router-dom';
import {
  ArrowDownLeft,
  ArrowUpRight,
  Wallet,
  Notebook,
  Plus,
  ArrowRight,
  Info,
  Drop,
  DownloadSimple,
  CaretDown,
  FilePdf,
  FileXls
} from '@phosphor-icons/react';
import PageContainer from '../components/layout/PageContainer';
import SummaryCard from '../components/common/SummaryCard';
import FinancialBarChart from '../components/common/FinancialBarChart';
import ReceivableReminderCard from '../components/common/ReceivableReminderCard';
import DataTable from '../components/common/DataTable';
import StatusBadge from '../components/common/StatusBadge';
import LoadingState from '../components/common/LoadingState';
import ErrorState from '../components/common/ErrorState';
import EmptyState from '../components/common/EmptyState';
import { useAuth } from '../context/AuthContext';
import { useToast } from '../context/ToastContext';
import { fetchDashboardData } from '../services/financeService';
import {
  formatRupiah,
  formatTanggalIndonesia,
  formatBulanIndonesia,
  formatRentangMinggu
} from '../utils/formatters';
import {
  downloadFinancialReportPdf,
  downloadFinancialReportExcel
} from '../utils/reportExporter';

export default function DashboardPage() {
  const { user } = useAuth();
  const { showToast } = useToast();

  const [periodType, setPeriodType] = useState('monthly'); // 'daily' | 'weekly' | 'monthly'
  const [selectedDate, setSelectedDate] = useState('2026-11-10');
  const [selectedMonth, setSelectedMonth] = useState('2026-11');
  const [activeLedgerTab, setActiveLedgerTab] = useState('ALL');

  const [data, setData] = useState(null);
  const [isLoading, setIsLoading] = useState(true);
  const [error, setError] = useState('');

  const [exportMenuOpen, setExportMenuOpen] = useState(false);
  const [isExporting, setIsExporting] = useState(false);
  const exportMenuRef = useRef(null);

  const loadDashboard = useCallback(async () => {
    setIsLoading(true);
    setError('');
    try {
      const result = await fetchDashboardData({
        periodType,
        date: selectedDate,
        month: selectedMonth
      });
      setData(result);
    } catch (err) {
      setError(err.message || 'Gagal memuat ringkasan dan rekapitulasi dashboard.');
    } finally {
      setIsLoading(false);
    }
  }, [periodType, selectedDate, selectedMonth]);

  useEffect(() => {
    loadDashboard();
  }, [loadDashboard]);

  useEffect(() => {
    const handleReset = () => loadDashboard();
    window.addEventListener('rajash:data-reset', handleReset);
    return () => window.removeEventListener('rajash:data-reset', handleReset);
  }, [loadDashboard]);

  useEffect(() => {
    if (!exportMenuOpen) return undefined;

    const handleClickOutside = (e) => {
      if (exportMenuRef.current && !exportMenuRef.current.contains(e.target)) {
        setExportMenuOpen(false);
      }
    };
    const handleEscape = (e) => {
      if (e.key === 'Escape') {
        setExportMenuOpen(false);
      }
    };

    document.addEventListener('mousedown', handleClickOutside);
    document.addEventListener('keydown', handleEscape);
    return () => {
      document.removeEventListener('mousedown', handleClickOutside);
      document.removeEventListener('keydown', handleEscape);
    };
  }, [exportMenuOpen]);

  const periodRangeText = useMemo(() => {
    if (periodType === 'daily') {
      return formatTanggalIndonesia(selectedDate);
    }
    if (periodType === 'weekly') {
      return formatRentangMinggu(selectedDate);
    }
    return formatBulanIndonesia(selectedMonth);
  }, [periodType, selectedDate, selectedMonth]);

  const periodDisplayLabel = useMemo(() => {
    if (periodType === 'daily') return `Rekap Harian: ${periodRangeText}`;
    if (periodType === 'weekly') return `Rekap Mingguan: ${periodRangeText}`;
    return `Rekap Bulanan: ${periodRangeText}`;
  }, [periodType, periodRangeText]);

  const summary = data?.summary || {
    actualCashReceived: 0,
    totalSalesTransaction: 0,
    cashSales: 0,
    creditSales: 0,
    receivablePaymentsReceived: 0,
    totalExpenses: 0,
    netCashProfit: 0,
    netTransactionProfit: 0,
    totalUnpaidReceivables: 0,
    activeReceivablesCount: 0,
    periodUnpaidReceivables: 0,
    incomeCount: 0,
    expenseCount: 0,
    waterBreakdown: {
      mineralSales: 0,
      roSales: 0,
      mineralGalonCount: 0,
      roGalonCount: 0
    }
  };

  const waterBreakdown = summary.waterBreakdown || {
    mineralSales: 0,
    roSales: 0,
    mineralGalonCount: 0,
    roGalonCount: 0
  };

  const allLedgerRows = useMemo(() => {
    if (!data) return [];

    const incomeRows = (data.periodIncomes || []).map((inc) => ({
      id: inc.id,
      date: inc.date,
      category: `Penjualan ${inc.water_type || 'Galon'} (${inc.payment_method})`,
      description: `${inc.customer_name || 'Pelanggan'} - ${inc.quantity || 1} galon @ ${formatRupiah(inc.unit_price || 6000)}`,
      amount: inc.amount,
      status: inc.payment_method === 'Tunai' ? 'Kas Masuk' : 'Piutang Tempo',
      rowType: 'INCOME'
    }));

    const paymentRows = (data.periodReceivablePayments || []).map((pay) => ({
      id: pay.id,
      date: pay.date || pay.payment_date,
      category: 'Pelunasan / Cicilan Piutang',
      description: `${pay.customer_name} - ${pay.note || 'Pelunasan piutang pelanggan'}`,
      amount: pay.amount,
      status: 'Kas Masuk',
      rowType: 'RECEIVABLE_PAY'
    }));

    const expenseRows = (data.periodExpenses || []).map((exp) => ({
      id: exp.id,
      date: exp.date,
      category: `Biaya: ${exp.category}`,
      description: exp.description || exp.category,
      amount: exp.amount,
      status: 'Kas Keluar',
      rowType: 'EXPENSE'
    }));

    return [...incomeRows, ...paymentRows, ...expenseRows].sort((a, b) =>
      String(b.date).localeCompare(String(a.date))
    );
  }, [data]);

  const filteredLedgerRows = useMemo(() => {
    if (activeLedgerTab === 'ALL') return allLedgerRows;
    return allLedgerRows.filter((row) => row.rowType === activeLedgerTab);
  }, [allLedgerRows, activeLedgerTab]);

  const handleDownloadReport = async (format) => {
    if (!data || isExporting) return;
    setExportMenuOpen(false);
    setIsExporting(true);

    const payload = {
      periodType,
      periodLabel: periodType === 'monthly' ? selectedMonth : selectedDate,
      periodRangeText,
      summary,
      waterBreakdown,
      expenseBreakdown: data?.expenseBreakdown || [],
      ledgerRows: allLedgerRows,
      ownerName: user?.name || 'Dedy Darmansyah'
    };

    try {
      if (format === 'pdf') {
        await downloadFinancialReportPdf(payload);
        showToast({
          title: 'Laporan PDF Diunduh',
          message: `Laporan ${periodDisplayLabel} berhasil disimpan dalam format PDF.`,
          type: 'success'
        });
      } else {
        downloadFinancialReportExcel(payload);
        showToast({
          title: 'Laporan Excel Diunduh',
          message: `Laporan ${periodDisplayLabel} berhasil disimpan dalam format Excel (.xls).`,
          type: 'success'
        });
      }
    } catch (err) {
      showToast({
        title: 'Gagal Mengunduh Laporan',
        message: err?.message || 'Terjadi kendala saat menyiapkan file laporan.',
        type: 'error'
      });
    } finally {
      setIsExporting(false);
    }
  };

  const ledgerColumns = [
    {
      key: 'date',
      header: 'Tanggal',
      render: (row) => (
        <span style={{ whiteSpace: 'nowrap' }}>{formatTanggalIndonesia(row.date)}</span>
      )
    },
    {
      key: 'category',
      header: 'Jenis Transaksi',
      render: (row) => <span className="fw-semibold">{row.category}</span>
    },
    {
      key: 'description',
      header: 'Keterangan',
      render: (row) => (
        <span style={{ color: 'var(--rj-text-secondary)' }}>{row.description}</span>
      )
    },
    {
      key: 'amount',
      header: 'Nominal',
      align: 'right',
      isNumeric: true,
      render: (row) => <span className="fw-semibold">{formatRupiah(row.amount)}</span>
    },
    {
      key: 'status',
      header: 'Arus Kas',
      render: (row) => (
        <StatusBadge
          status={row.status}
          variant={
            row.status === 'Kas Masuk'
              ? 'success'
              : row.status === 'Piutang Tempo'
                ? 'warning'
                : 'neutral'
          }
        />
      )
    }
  ];

  return (
    <PageContainer
      title="Dashboard & Rekapitulasi Keuangan"
      subtitle="Ringkasan pemasukan kas, penjualan per jenis air, pengeluaran operasional, pemantauan piutang, dan unduh laporan."
      headerActions={
        <div className="d-flex flex-wrap align-items-center gap-2">
          {/* Segmented Filter Harian | Mingguan | Bulanan */}
          <div
            className="d-inline-flex flex-wrap p-1"
            role="group"
            aria-label="Filter periode rekapitulasi"
            style={{
              backgroundColor: 'var(--rj-white)',
              border: '1px solid var(--rj-border)',
              borderRadius: '10px'
            }}
          >
            {[
              { id: 'daily', label: 'Harian' },
              { id: 'weekly', label: 'Mingguan' },
              { id: 'monthly', label: 'Bulanan' }
            ].map((item) => (
              <button
                key={item.id}
                type="button"
                onClick={() => setPeriodType(item.id)}
                className={
                  periodType === item.id
                    ? 'btn-rj-primary py-1 px-2 px-sm-3'
                    : 'btn-rj-ghost py-1 px-2 px-sm-3'
                }
                style={{ fontSize: '0.8rem' }}
              >
                {item.label}
              </button>
            ))}
          </div>

          {periodType === 'monthly' ? (
            <input
              type="month"
              value={selectedMonth}
              onChange={(e) => setSelectedMonth(e.target.value || '2026-11')}
              aria-label="Pilih bulan rekapitulasi"
              className="rj-form-control"
              style={{
                width: 'auto',
                maxWidth: '100%',
                minWidth: 0,
                fontSize: '0.825rem',
                padding: '0.45rem 0.75rem'
              }}
            />
          ) : (
            <input
              type="date"
              value={selectedDate}
              onChange={(e) => setSelectedDate(e.target.value || '2026-11-10')}
              aria-label={
                periodType === 'weekly'
                  ? 'Pilih tanggal acuan minggu rekapitulasi'
                  : 'Pilih tanggal rekap harian'
              }
              className="rj-form-control"
              style={{
                width: 'auto',
                maxWidth: '100%',
                minWidth: 0,
                fontSize: '0.825rem',
                padding: '0.45rem 0.75rem'
              }}
            />
          )}

          {/* Tombol Dropdown Unduh Laporan PDF & Excel */}
          <div className="position-relative" ref={exportMenuRef}>
            <button
              type="button"
              onClick={() => setExportMenuOpen((prev) => !prev)}
              disabled={isLoading || isExporting || !data}
              className="btn-rj-secondary"
              aria-haspopup="menu"
              aria-expanded={exportMenuOpen}
            >
              <DownloadSimple size={16} weight="bold" />
              <span>{isExporting ? 'Menyiapkan...' : 'Unduh Laporan'}</span>
              <CaretDown size={13} weight="bold" />
            </button>

            {exportMenuOpen && (
              <div
                role="menu"
                className="position-absolute end-0 mt-2 p-1"
                style={{
                  minWidth: '220px',
                  backgroundColor: 'var(--rj-white)',
                  border: '1px solid var(--rj-border)',
                  borderRadius: '12px',
                  boxShadow: 'var(--rj-shadow-lg)',
                  zIndex: 1050
                }}
              >
                <button
                  type="button"
                  role="menuitem"
                  onClick={() => handleDownloadReport('pdf')}
                  className="btn-rj-ghost w-100 justify-content-start py-2 px-3"
                  style={{ fontSize: '0.84rem', borderRadius: '8px' }}
                >
                  <FilePdf size={18} weight="duotone" style={{ color: '#DC2626', flexShrink: 0 }} />
                  <span>Unduh Laporan PDF (.pdf)</span>
                </button>
                <button
                  type="button"
                  role="menuitem"
                  onClick={() => handleDownloadReport('excel')}
                  className="btn-rj-ghost w-100 justify-content-start py-2 px-3"
                  style={{ fontSize: '0.84rem', borderRadius: '8px' }}
                >
                  <FileXls size={18} weight="duotone" style={{ color: '#16A34A', flexShrink: 0 }} />
                  <span>Unduh Laporan Excel (.xls)</span>
                </button>
              </div>
            )}
          </div>

          <Link to="/pemasukan" className="btn-rj-primary">
            <Plus size={16} weight="bold" />
            <span>Catat Pemasukan</span>
          </Link>
        </div>
      }
    >
      {isLoading ? (
        <LoadingState rows={5} showCards={true} />
      ) : error ? (
        <ErrorState message={error} onRetry={loadDashboard} />
      ) : (
        <div className="d-flex flex-column gap-4">
          {/* Penjelasan Periode Aktif & Transparansi Logika Keuangan (BR-02 & BR-04) */}
          <div
            className="rj-card p-3 d-flex align-items-start gap-2"
            style={{
              backgroundColor: 'var(--rj-primary-subtle)',
              borderColor: 'var(--rj-primary-border)',
              fontSize: '0.8125rem'
            }}
          >
            <Info
              size={18}
              weight="fill"
              style={{ color: 'var(--rj-primary)', flexShrink: 0, marginTop: '2px' }}
            />
            <div>
              <strong style={{ color: 'var(--rj-text-primary)' }}>{periodDisplayLabel}:</strong>{' '}
              <span style={{ color: 'var(--rj-text-secondary)' }}>
                Sesuai aturan <strong>BR-02 &amp; BR-04</strong>, uang kas masuk dihitung dari{' '}
                <strong>penjualan tunai</strong> ditambah <strong>pelunasan piutang yang diterima</strong>.
                Penjualan kredit dicatat sebagai piutang dan belum masuk kas sebelum dilunasi.
              </span>
            </div>
          </div>

          {/* 4 Summary Cards Utama */}
          <section aria-label="Metrik utama keuangan">
            <div className="row g-3">
              <div className="col-12 col-sm-6 col-xl-3">
                <SummaryCard
                  label="Total Kas Masuk Aktual"
                  amount={summary.actualCashReceived}
                  icon={ArrowDownLeft}
                  highlightPrimary={true}
                  subDetail={`Tunai: ${formatRupiah(summary.cashSales)}`}
                  periodNote={`+ Pelunasan Piutang: ${formatRupiah(summary.receivablePaymentsReceived)}`}
                />
              </div>

              <div className="col-12 col-sm-6 col-xl-3">
                <SummaryCard
                  label="Total Pengeluaran"
                  amount={summary.totalExpenses}
                  icon={ArrowUpRight}
                  subDetail={`${summary.expenseCount || 0} catatan biaya`}
                  periodNote={periodDisplayLabel}
                />
              </div>

              <div className="col-12 col-sm-6 col-xl-3">
                <SummaryCard
                  label="Keuntungan Bersih Kas"
                  amount={summary.netCashProfit}
                  icon={Wallet}
                  subDetail={`Laba Basis Transaksi: ${formatRupiah(summary.netTransactionProfit)}`}
                  periodNote="Kas Masuk Aktual - Total Pengeluaran"
                />
              </div>

              <div className="col-12 col-sm-6 col-xl-3">
                <SummaryCard
                  label="Total Piutang Aktif"
                  amount={summary.totalUnpaidReceivables}
                  icon={Notebook}
                  subDetail={`${summary.activeReceivablesCount} pelanggan belum lunas`}
                  periodNote={`Piutang baru periode ini: ${formatRupiah(summary.creditSales)}`}
                />
              </div>
            </div>
          </section>

          {/* Pengingat Piutang di Dalam Aplikasi */}
          <section aria-label="Pengingat piutang">
            <ReceivableReminderCard
              activeReceivables={data?.allActiveReceivables || []}
              compact={true}
            />
          </section>

          {/* Row 1: Grafik Tren Arus Kas & Piutang Belum Lunas */}
          <div className="row g-4">
            <div className="col-12 col-lg-7">
              <div className="rj-card h-100 p-3 p-md-4">
                <div className="mb-3">
                  <h3 className="mb-0" style={{ fontSize: '1.05rem', fontWeight: 700 }}>
                    Grafik Tren Arus Kas
                  </h3>
                  <p
                    className="mb-0 mt-1"
                    style={{ fontSize: '0.82rem', color: 'var(--rj-text-secondary)' }}
                  >
                    Perbandingan kas diterima, penjualan kredit, dan pengeluaran ({periodDisplayLabel}).
                  </p>
                </div>

                <FinancialBarChart series={data?.chartSeries || []} />
              </div>
            </div>

            <div className="col-12 col-lg-5">
              <div className="rj-card h-100 p-3 p-md-4 d-flex flex-column justify-content-between">
                <div>
                  <div className="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                    <div style={{ minWidth: 0, flex: '1 1 180px' }}>
                      <h3 className="mb-0" style={{ fontSize: '1.05rem', fontWeight: 700 }}>
                        Piutang Belum Lunas
                      </h3>
                      <p
                        className="mb-0 mt-1"
                        style={{ fontSize: '0.82rem', color: 'var(--rj-text-secondary)' }}
                      >
                        Daftar pelanggan yang masih memiliki sisa tagihan kredit.
                      </p>
                    </div>
                    <Link
                      to="/piutang"
                      className="btn-rj-secondary py-1 px-2 text-decoration-none flex-shrink-0"
                      style={{ fontSize: '0.78rem' }}
                    >
                      <span>Kelola Piutang</span>
                      <ArrowRight size={13} weight="bold" />
                    </Link>
                  </div>

                  {!data?.outstandingReceivables ||
                  data.outstandingReceivables.length === 0 ? (
                    <EmptyState
                      title="Tidak Ada Piutang Aktif"
                      description="Seluruh tagihan pelanggan saat ini telah lunas."
                    />
                  ) : (
                    <div className="d-flex flex-column gap-2">
                      {data.outstandingReceivables.map((item) => (
                        <div
                          key={item.id}
                          className="p-3 d-flex flex-wrap align-items-center justify-content-between gap-2"
                          style={{
                            backgroundColor: 'var(--rj-pale-blue)',
                            border: '1px solid var(--rj-border)',
                            borderRadius: '10px'
                          }}
                        >
                          <div style={{ minWidth: 0, flex: '1 1 140px' }}>
                            <div
                              className="fw-semibold text-truncate"
                              style={{ fontSize: '0.875rem', color: 'var(--rj-text-primary)' }}
                            >
                              {item.customer_name}
                            </div>
                            <div
                              style={{
                                fontSize: '0.75rem',
                                color: 'var(--rj-text-secondary)'
                              }}
                            >
                              Transaksi {formatTanggalIndonesia(item.transaction_date)}
                            </div>
                          </div>

                          <div className="text-sm-end flex-shrink-0">
                            <div
                              className="font-tabular fw-bold"
                              style={{ fontSize: '0.885rem', color: 'var(--rj-text-primary)' }}
                            >
                              {formatRupiah(item.remaining_amount)}
                            </div>
                            <StatusBadge status={item.status} />
                          </div>
                        </div>
                      ))}
                    </div>
                  )}
                </div>

                <div
                  className="mt-3 pt-3 d-flex flex-wrap align-items-center justify-content-between gap-2"
                  style={{ borderTop: '1px solid var(--rj-border)', fontSize: '0.82rem' }}
                >
                  <span style={{ color: 'var(--rj-text-secondary)' }}>
                    Total Sisa Piutang Belum Lunas:
                  </span>
                  <strong className="font-tabular" style={{ fontSize: '0.925rem' }}>
                    {formatRupiah(summary.totalUnpaidReceivables)}
                  </strong>
                </div>
              </div>
            </div>
          </div>

          {/* Row 2: Penjualan per Jenis Air & Rincian Pengeluaran Operasional */}
          <div className="row g-4">
            <div className="col-12 col-lg-5">
              <div className="rj-card h-100 p-3 p-md-4 d-flex flex-column justify-content-between">
                <div>
                  <h3 className="mb-1" style={{ fontSize: '1.05rem', fontWeight: 700 }}>
                    Penjualan Berdasarkan Jenis Air
                  </h3>
                  <p
                    className="mb-3"
                    style={{ fontSize: '0.82rem', color: 'var(--rj-text-secondary)' }}
                  >
                    Rincian kuantitas galon dan omzet penjualan ({periodRangeText}).
                  </p>

                  <div className="row g-2 mb-3">
                    <div className="col-12 col-sm-6">
                      <div
                        className="p-3 h-100"
                        style={{
                          backgroundColor: 'var(--rj-bg)',
                          border: '1px solid var(--rj-border)',
                          borderRadius: '10px'
                        }}
                      >
                        <div className="d-flex align-items-center gap-1 mb-1">
                          <Drop size={15} style={{ color: 'var(--rj-primary)' }} weight="fill" />
                          <span style={{ fontSize: '0.78rem', fontWeight: 600 }}>Air Mineral</span>
                        </div>
                        <div
                          className="font-tabular fw-bold"
                          style={{ fontSize: '1.05rem', overflowWrap: 'anywhere' }}
                        >
                          {formatRupiah(waterBreakdown.mineralSales)}
                        </div>
                        <div style={{ fontSize: '0.74rem', color: 'var(--rj-text-secondary)' }}>
                          {waterBreakdown.mineralGalonCount || 0} galon terjual
                        </div>
                      </div>
                    </div>

                    <div className="col-12 col-sm-6">
                      <div
                        className="p-3 h-100"
                        style={{
                          backgroundColor: 'var(--rj-bg)',
                          border: '1px solid var(--rj-border)',
                          borderRadius: '10px'
                        }}
                      >
                        <div className="d-flex align-items-center gap-1 mb-1">
                          <Drop size={15} style={{ color: '#1D4ED8' }} weight="fill" />
                          <span style={{ fontSize: '0.78rem', fontWeight: 600 }}>Air RO</span>
                        </div>
                        <div
                          className="font-tabular fw-bold"
                          style={{ fontSize: '1.05rem', overflowWrap: 'anywhere' }}
                        >
                          {formatRupiah(waterBreakdown.roSales)}
                        </div>
                        <div style={{ fontSize: '0.74rem', color: 'var(--rj-text-secondary)' }}>
                          {waterBreakdown.roGalonCount || 0} galon terjual
                        </div>
                      </div>
                    </div>
                  </div>
                </div>

                <div
                  className="pt-3 d-flex flex-column gap-1"
                  style={{ borderTop: '1px solid var(--rj-border)', fontSize: '0.8rem' }}
                >
                  <div className="d-flex justify-content-between align-items-center gap-2">
                    <span style={{ color: 'var(--rj-text-secondary)' }}>Penjualan Tunai:</span>
                    <span className="font-tabular fw-semibold">{formatRupiah(summary.cashSales)}</span>
                  </div>
                  <div className="d-flex justify-content-between align-items-center gap-2">
                    <span style={{ color: 'var(--rj-text-secondary)' }}>Penjualan Kredit (Tempo):</span>
                    <span className="font-tabular fw-semibold">{formatRupiah(summary.creditSales)}</span>
                  </div>
                  <div
                    className="d-flex justify-content-between align-items-center gap-2 pt-2 mt-1"
                    style={{ borderTop: '1px dashed var(--rj-border)' }}
                  >
                    <span className="fw-semibold" style={{ color: 'var(--rj-text-primary)' }}>
                      Total Omzet Transaksi:
                    </span>
                    <strong className="font-tabular" style={{ fontSize: '0.94rem' }}>
                      {formatRupiah(summary.totalSalesTransaction)}
                    </strong>
                  </div>
                </div>
              </div>
            </div>

            <div className="col-12 col-lg-7">
              <div className="rj-card h-100 p-3 p-md-4 d-flex flex-column justify-content-between">
                <div>
                  <h3 className="mb-1" style={{ fontSize: '1.05rem', fontWeight: 700 }}>
                    Rincian Pengeluaran Operasional
                  </h3>
                  <p
                    className="mb-3"
                    style={{ fontSize: '0.82rem', color: 'var(--rj-text-secondary)' }}
                  >
                    Komposisi biaya operasional per kategori pada periode {periodRangeText}.
                  </p>

                  {!data?.expenseBreakdown || data.expenseBreakdown.length === 0 ? (
                    <div
                      className="p-4 text-center"
                      style={{
                        backgroundColor: 'var(--rj-bg)',
                        border: '1px solid var(--rj-border)',
                        borderRadius: '10px',
                        fontSize: '0.82rem',
                        color: 'var(--rj-text-secondary)'
                      }}
                    >
                      Tidak ada pengeluaran pada periode ini.
                    </div>
                  ) : (
                    <div className="d-flex flex-column gap-2">
                      {data.expenseBreakdown.map((item) => (
                        <div
                          key={item.category}
                          className="p-2 px-3"
                          style={{
                            backgroundColor: 'var(--rj-white)',
                            border: '1px solid var(--rj-border)',
                            borderRadius: '10px',
                            fontSize: '0.82rem'
                          }}
                        >
                          <div className="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-1">
                            <span className="fw-semibold" style={{ color: 'var(--rj-text-primary)' }}>
                              {item.category}
                            </span>
                            <div className="d-flex align-items-center gap-2 font-tabular ms-auto">
                              <span style={{ color: 'var(--rj-text-secondary)' }}>
                                ({item.percentage}%)
                              </span>
                              <span className="fw-bold">{formatRupiah(item.amount)}</span>
                            </div>
                          </div>
                          <div
                            style={{
                              height: '5px',
                              borderRadius: '999px',
                              backgroundColor: 'var(--rj-bg)',
                              overflow: 'hidden'
                            }}
                          >
                            <div
                              style={{
                                width: `${Math.min(100, Math.max(2, Number(item.percentage || 0)))}%`,
                                height: '100%',
                                backgroundColor: 'var(--rj-primary)',
                                borderRadius: '999px'
                              }}
                            />
                          </div>
                        </div>
                      ))}
                    </div>
                  )}
                </div>

                <div
                  className="mt-3 pt-3 d-flex flex-wrap justify-content-between align-items-center gap-2"
                  style={{ borderTop: '1px solid var(--rj-border)', fontSize: '0.82rem' }}
                >
                  <span style={{ color: 'var(--rj-text-secondary)' }}>Total Biaya Operasional:</span>
                  <strong className="font-tabular" style={{ fontSize: '0.95rem' }}>
                    {formatRupiah(summary.totalExpenses)}
                  </strong>
                </div>
              </div>
            </div>
          </div>

          {/* Tabel Buku Kas & Rincian Transaksi Periode */}
          <section aria-label="Daftar transaksi periode">
            <div className="rj-card">
              <div
                className="p-3 p-md-4 d-flex flex-wrap align-items-center justify-content-between gap-3"
                style={{ borderBottom: '1px solid var(--rj-border)' }}
              >
                <div>
                  <h3 className="mb-0" style={{ fontSize: '1.05rem', fontWeight: 700 }}>
                    Daftar Transaksi Periode ({periodDisplayLabel})
                  </h3>
                  <p
                    className="mb-0 mt-1"
                    style={{ fontSize: '0.82rem', color: 'var(--rj-text-secondary)' }}
                  >
                    Rincian penjualan galon, pelunasan piutang, dan pengeluaran operasional pada periode terpilih.
                  </p>
                </div>

                <div className="d-flex flex-wrap align-items-center gap-2">
                  <div
                    className="d-inline-flex flex-wrap gap-1 p-1"
                    style={{
                      backgroundColor: 'var(--rj-bg)',
                      border: '1px solid var(--rj-border)',
                      borderRadius: '8px'
                    }}
                  >
                    {[
                      { id: 'ALL', label: 'Semua' },
                      { id: 'INCOME', label: 'Penjualan' },
                      { id: 'RECEIVABLE_PAY', label: 'Pelunasan Piutang' },
                      { id: 'EXPENSE', label: 'Pengeluaran' }
                    ].map((tab) => (
                      <button
                        key={tab.id}
                        type="button"
                        onClick={() => setActiveLedgerTab(tab.id)}
                        className={
                          activeLedgerTab === tab.id
                            ? 'btn-rj-primary py-1 px-2'
                            : 'btn-rj-ghost py-1 px-2'
                        }
                        style={{ fontSize: '0.76rem' }}
                      >
                        {tab.label}
                      </button>
                    ))}
                  </div>

                  <div className="d-flex gap-2">
                    <Link
                      to="/pemasukan"
                      className="btn-rj-secondary py-1 px-2"
                      style={{ fontSize: '0.78rem' }}
                    >
                      Pemasukan
                    </Link>
                    <Link
                      to="/pengeluaran"
                      className="btn-rj-secondary py-1 px-2"
                      style={{ fontSize: '0.78rem' }}
                    >
                      Pengeluaran
                    </Link>
                  </div>
                </div>
              </div>

              <DataTable
                columns={ledgerColumns}
                data={filteredLedgerRows}
                emptyTitle="Tidak Ada Transaksi pada Periode Ini"
                emptyDescription="Pilih tanggal, minggu, atau bulan lain untuk melihat rincian transaksi."
                renderMobileCard={(row) => (
                  <div>
                    <div className="d-flex justify-content-between align-items-start gap-2 mb-1">
                      <span style={{ fontSize: '0.75rem', color: 'var(--rj-text-secondary)' }}>
                        {formatTanggalIndonesia(row.date)}
                      </span>
                      <StatusBadge
                        status={row.status}
                        variant={
                          row.status === 'Kas Masuk'
                            ? 'success'
                            : row.status === 'Piutang Tempo'
                              ? 'warning'
                              : 'neutral'
                        }
                      />
                    </div>
                    <div className="fw-semibold" style={{ fontSize: '0.875rem' }}>
                      {row.category}
                    </div>
                    <div
                      className="mb-2"
                      style={{ fontSize: '0.8rem', color: 'var(--rj-text-secondary)' }}
                    >
                      {row.description}
                    </div>
                    <div
                      className="d-flex justify-content-between align-items-center pt-2"
                      style={{ borderTop: '1px solid var(--rj-border-subtle)' }}
                    >
                      <span style={{ fontSize: '0.75rem', color: 'var(--rj-text-secondary)' }}>
                        Nominal
                      </span>
                      <span className="font-tabular fw-bold" style={{ fontSize: '0.9rem' }}>
                        {formatRupiah(row.amount)}
                      </span>
                    </div>
                  </div>
                )}
              />
            </div>
          </section>
        </div>
      )}
    </PageContainer>
  );
}
