import { formatRupiah, formatTanggalIndonesia } from './formatters';

const PERIOD_TITLES = {
  daily: 'Harian',
  weekly: 'Mingguan',
  monthly: 'Bulanan'
};

function escapeHtml(value) {
  return String(value ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

function buildFileSlug(periodType, periodLabel) {
  const safeType = PERIOD_TITLES[periodType] || 'Periode';
  const safePeriod = String(periodLabel || '')
    .replace(/[^a-zA-Z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '')
    .slice(0, 48);
  return `${safeType}-${safePeriod || 'RAJASH'}`;
}

function formatDownloadTimestamp() {
  const now = new Date();
  const y = now.getFullYear();
  const m = String(now.getMonth() + 1).padStart(2, '0');
  const d = String(now.getDate()).padStart(2, '0');
  const hh = String(now.getHours()).padStart(2, '0');
  const mm = String(now.getMinutes()).padStart(2, '0');
  return `${formatTanggalIndonesia(`${y}-${m}-${d}`)}, ${hh}:${mm} WIB`;
}

/**
 * Ekspor laporan keuangan rapi ke format PDF (.pdf) menggunakan jsPDF + jspdf-autotable
 */
export async function downloadFinancialReportPdf({
  periodType,
  periodLabel,
  periodRangeText,
  summary,
  waterBreakdown,
  expenseBreakdown,
  ledgerRows,
  ownerName = 'Dedy Darmansyah'
}) {
  const [{ jsPDF }, { default: autoTable }] = await Promise.all([
    import('jspdf'),
    import('jspdf-autotable')
  ]);

  const doc = new jsPDF({ orientation: 'portrait', unit: 'mm', format: 'a4' });
  const pageWidth = doc.internal.pageSize.getWidth();
  const downloadedAt = formatDownloadTimestamp();
  const periodTypeLabel = PERIOD_TITLES[periodType] || 'Bulanan';

  // Header Banner Branded Navy
  doc.setFillColor(12, 23, 84);
  doc.rect(0, 0, pageWidth, 28, 'F');
  doc.setTextColor(255, 255, 255);
  doc.setFont('helvetica', 'bold');
  doc.setFontSize(15);
  doc.text('LAPORAN KEUANGAN USAHA - RAJASH', 14, 12.5);
  doc.setFont('helvetica', 'normal');
  doc.setFontSize(9.5);
  doc.text('Depot Air Minum Isi Ulang RAJASH · Ulee Kareng, Banda Aceh', 14, 19.5);

  // Kotak Metadata Periode
  doc.setFillColor(248, 250, 252);
  doc.setDrawColor(226, 232, 240);
  doc.roundedRect(14, 33, pageWidth - 28, 20, 2, 2, 'FD');

  doc.setTextColor(30, 41, 59);
  doc.setFontSize(8.5);
  doc.setFont('helvetica', 'bold');
  doc.text('Jenis Periode:', 18, 40);
  doc.text('Periode Laporan:', 18, 46.5);
  doc.text('Pemilik Usaha:', 112, 40);
  doc.text('Waktu Unduh:', 112, 46.5);

  doc.setFont('helvetica', 'normal');
  doc.text(periodTypeLabel, 48, 40);
  doc.text(String(periodRangeText || periodLabel || '-'), 48, 46.5);
  doc.text(String(ownerName || 'Dedy Darmansyah'), 138, 40);
  doc.text(downloadedAt, 138, 46.5);

  // Section 1: Ringkasan Keuangan Periode
  let cursorY = 61;
  doc.setTextColor(12, 23, 84);
  doc.setFont('helvetica', 'bold');
  doc.setFontSize(10.5);
  doc.text('1. Ringkasan Keuangan Periode', 14, cursorY);

  const summaryRows = [
    ['Penjualan Tunai', formatRupiah(summary.cashSales)],
    ['Pelunasan / Cicilan Piutang Diterima', formatRupiah(summary.receivablePaymentsReceived)],
    ['Total Kas Masuk Aktual', formatRupiah(summary.actualCashReceived)],
    ['Penjualan Kredit / Tempo (Piutang Baru)', formatRupiah(summary.creditSales)],
    ['Total Nilai Penjualan (Tunai + Kredit)', formatRupiah(summary.totalSalesTransaction)],
    ['Total Pengeluaran Operasional', formatRupiah(summary.totalExpenses)],
    ['Laba Bersih Kas (Kas Masuk - Pengeluaran)', formatRupiah(summary.netCashProfit)],
    ['Laba Basis Transaksi (Total Penjualan - Pengeluaran)', formatRupiah(summary.netTransactionProfit)],
    ['Total Piutang Aktif Belum Lunas', formatRupiah(summary.totalUnpaidReceivables)]
  ];

  const highlightedRows = new Set([2, 5, 6, 8]);

  autoTable(doc, {
    startY: cursorY + 3,
    head: [['Indikator Keuangan', 'Nominal']],
    body: summaryRows,
    theme: 'grid',
    margin: { left: 14, right: 14 },
    styles: {
      fontSize: 8.5,
      cellPadding: 2.8,
      textColor: [30, 41, 59],
      lineColor: [226, 232, 240]
    },
    headStyles: {
      fillColor: [12, 23, 84],
      textColor: [255, 255, 255],
      fontStyle: 'bold'
    },
    columnStyles: {
      0: { cellWidth: 'auto' },
      1: { halign: 'right', cellWidth: 48 }
    },
    didParseCell: (hookData) => {
      if (hookData.section === 'body' && highlightedRows.has(hookData.row.index)) {
        hookData.cell.styles.fontStyle = 'bold';
        hookData.cell.styles.fillColor = [239, 246, 255];
      }
    }
  });

  // Section 2: Penjualan Berdasarkan Jenis Air
  cursorY = doc.lastAutoTable.finalY + 8;
  doc.setTextColor(12, 23, 84);
  doc.setFont('helvetica', 'bold');
  doc.setFontSize(10.5);
  doc.text('2. Penjualan Berdasarkan Jenis Air', 14, cursorY);

  const totalGalon = Number(waterBreakdown.mineralGalonCount || 0) + Number(waterBreakdown.roGalonCount || 0);
  const totalWaterSales = Number(waterBreakdown.mineralSales || 0) + Number(waterBreakdown.roSales || 0);

  autoTable(doc, {
    startY: cursorY + 3,
    head: [['Jenis Air', 'Jumlah Galon', 'Total Penjualan']],
    body: [
      ['Air Mineral', `${waterBreakdown.mineralGalonCount || 0} galon`, formatRupiah(waterBreakdown.mineralSales)],
      ['Air RO', `${waterBreakdown.roGalonCount || 0} galon`, formatRupiah(waterBreakdown.roSales)],
      ['Total Penjualan Air', `${totalGalon} galon`, formatRupiah(totalWaterSales)]
    ],
    theme: 'grid',
    margin: { left: 14, right: 14 },
    styles: {
      fontSize: 8.5,
      cellPadding: 2.8,
      textColor: [30, 41, 59],
      lineColor: [226, 232, 240]
    },
    headStyles: {
      fillColor: [12, 23, 84],
      textColor: [255, 255, 255],
      fontStyle: 'bold'
    },
    columnStyles: {
      1: { halign: 'right', cellWidth: 38 },
      2: { halign: 'right', cellWidth: 48 }
    },
    didParseCell: (hookData) => {
      if (hookData.section === 'body' && hookData.row.index === 2) {
        hookData.cell.styles.fontStyle = 'bold';
        hookData.cell.styles.fillColor = [239, 246, 255];
      }
    }
  });

  // Section 3: Rincian Pengeluaran Operasional per Kategori
  cursorY = doc.lastAutoTable.finalY + 8;
  doc.setTextColor(12, 23, 84);
  doc.setFont('helvetica', 'bold');
  doc.setFontSize(10.5);
  doc.text('3. Rincian Pengeluaran Operasional per Kategori', 14, cursorY);

  const expenseRows =
    expenseBreakdown && expenseBreakdown.length > 0
      ? [
          ...expenseBreakdown.map((item) => [item.category, `${item.percentage}%`, formatRupiah(item.amount)]),
          ['Total Pengeluaran Operasional', '100%', formatRupiah(summary.totalExpenses)]
        ]
      : [['Tidak ada catatan pengeluaran pada periode ini', '-', formatRupiah(0)]];

  autoTable(doc, {
    startY: cursorY + 3,
    head: [['Kategori Pengeluaran', 'Persentase', 'Nominal']],
    body: expenseRows,
    theme: 'grid',
    margin: { left: 14, right: 14 },
    styles: {
      fontSize: 8.5,
      cellPadding: 2.8,
      textColor: [30, 41, 59],
      lineColor: [226, 232, 240]
    },
    headStyles: {
      fillColor: [12, 23, 84],
      textColor: [255, 255, 255],
      fontStyle: 'bold'
    },
    columnStyles: {
      1: { halign: 'right', cellWidth: 30 },
      2: { halign: 'right', cellWidth: 48 }
    },
    didParseCell: (hookData) => {
      if (
        hookData.section === 'body' &&
        expenseBreakdown?.length > 0 &&
        hookData.row.index === expenseRows.length - 1
      ) {
        hookData.cell.styles.fontStyle = 'bold';
        hookData.cell.styles.fillColor = [239, 246, 255];
      }
    }
  });

  // Section 4: Rincian Transaksi & Buku Kas Periode
  cursorY = doc.lastAutoTable.finalY + 8;
  if (cursorY > 250) {
    doc.addPage();
    cursorY = 18;
  }

  doc.setTextColor(12, 23, 84);
  doc.setFont('helvetica', 'bold');
  doc.setFontSize(10.5);
  doc.text('4. Rincian Transaksi & Buku Kas Periode', 14, cursorY);

  const txRows =
    ledgerRows && ledgerRows.length > 0
      ? ledgerRows.map((row, idx) => [
          String(idx + 1),
          formatTanggalIndonesia(row.date, { shortMonth: true }),
          row.category || '-',
          row.description || '-',
          row.status || '-',
          formatRupiah(row.amount)
        ])
      : [['-', '-', 'Tidak ada transaksi pada periode ini', '-', '-', formatRupiah(0)]];

  autoTable(doc, {
    startY: cursorY + 3,
    head: [['No', 'Tanggal', 'Jenis Transaksi', 'Keterangan', 'Arus Kas', 'Nominal']],
    body: txRows,
    theme: 'striped',
    margin: { left: 14, right: 14, bottom: 18 },
    styles: {
      fontSize: 8,
      cellPadding: 2.4,
      textColor: [30, 41, 59],
      lineColor: [226, 232, 240],
      overflow: 'linebreak'
    },
    headStyles: {
      fillColor: [12, 23, 84],
      textColor: [255, 255, 255],
      fontStyle: 'bold'
    },
    columnStyles: {
      0: { halign: 'center', cellWidth: 10 },
      1: { cellWidth: 24 },
      2: { cellWidth: 36 },
      3: { cellWidth: 'auto' },
      4: { cellWidth: 25 },
      5: { halign: 'right', cellWidth: 28 }
    }
  });

  // Footer Halaman
  const totalPages = doc.getNumberOfPages();
  for (let i = 1; i <= totalPages; i += 1) {
    doc.setPage(i);
    const pageHeight = doc.internal.pageSize.getHeight();
    doc.setDrawColor(226, 232, 240);
    doc.line(14, pageHeight - 12, pageWidth - 14, pageHeight - 12);
    doc.setFont('helvetica', 'normal');
    doc.setFontSize(8);
    doc.setTextColor(100, 116, 139);
    doc.text('Dicetak otomatis dari Sistem Keuangan RAJASH', 14, pageHeight - 7);
    doc.text(`Halaman ${i} dari ${totalPages}`, pageWidth - 14, pageHeight - 7, { align: 'right' });
  }

  doc.save(`Laporan-Keuangan-RAJASH-${buildFileSlug(periodType, periodLabel)}.pdf`);
}

/**
 * Ekspor laporan keuangan rapi ke format Excel (.xls) menggunakan HTML table spreadsheet
 */
export function downloadFinancialReportExcel({
  periodType,
  periodLabel,
  periodRangeText,
  summary,
  waterBreakdown,
  expenseBreakdown,
  ledgerRows,
  ownerName = 'Dedy Darmansyah'
}) {
  const periodTypeLabel = PERIOD_TITLES[periodType] || 'Bulanan';
  const downloadedAt = formatDownloadTimestamp();
  const totalGalon = Number(waterBreakdown.mineralGalonCount || 0) + Number(waterBreakdown.roGalonCount || 0);
  const totalWaterSales = Number(waterBreakdown.mineralSales || 0) + Number(waterBreakdown.roSales || 0);

  const summaryItems = [
    { label: 'Penjualan Tunai', value: summary.cashSales, highlight: false },
    { label: 'Pelunasan / Cicilan Piutang Diterima', value: summary.receivablePaymentsReceived, highlight: false },
    { label: 'Total Kas Masuk Aktual', value: summary.actualCashReceived, highlight: true },
    { label: 'Penjualan Kredit / Tempo (Piutang Baru)', value: summary.creditSales, highlight: false },
    { label: 'Total Nilai Penjualan (Tunai + Kredit)', value: summary.totalSalesTransaction, highlight: false },
    { label: 'Total Pengeluaran Operasional', value: summary.totalExpenses, highlight: true },
    { label: 'Laba Bersih Kas (Kas Masuk - Pengeluaran)', value: summary.netCashProfit, highlight: true },
    { label: 'Laba Basis Transaksi (Total Penjualan - Pengeluaran)', value: summary.netTransactionProfit, highlight: false },
    { label: 'Total Piutang Aktif Belum Lunas', value: summary.totalUnpaidReceivables, highlight: true }
  ];

  const expenseRowsHtml =
    expenseBreakdown && expenseBreakdown.length > 0
      ? `${expenseBreakdown
          .map(
            (item, idx) => `
          <tr style="background:${idx % 2 === 1 ? '#F8FAFC' : '#FFFFFF'};">
            <td colspan="3">${escapeHtml(item.category)}</td>
            <td align="right">${escapeHtml(item.percentage)}%</td>
            <td colspan="2" align="right">${escapeHtml(formatRupiah(item.amount))}</td>
          </tr>`
          )
          .join('')}
        <tr style="background:#EFF6FF;font-weight:bold;">
          <td colspan="3">Total Pengeluaran Operasional</td>
          <td align="right">100%</td>
          <td colspan="2" align="right">${escapeHtml(formatRupiah(summary.totalExpenses))}</td>
        </tr>`
      : `<tr><td colspan="6" align="center">Tidak ada pengeluaran pada periode ini.</td></tr>`;

  const ledgerRowsHtml =
    ledgerRows && ledgerRows.length > 0
      ? ledgerRows
          .map(
            (row, idx) => `
        <tr style="background:${idx % 2 === 1 ? '#F8FAFC' : '#FFFFFF'};">
          <td align="center">${idx + 1}</td>
          <td>${escapeHtml(formatTanggalIndonesia(row.date))}</td>
          <td>${escapeHtml(row.category || '-')}</td>
          <td>${escapeHtml(row.description || '-')}</td>
          <td>${escapeHtml(row.status || '-')}</td>
          <td align="right">${escapeHtml(formatRupiah(row.amount))}</td>
        </tr>`
          )
          .join('')
      : `<tr><td colspan="6" align="center">Tidak ada transaksi pada periode ini.</td></tr>`;

  const html = `
<html xmlns:o="urn:schemas-microsoft-com:office:office"
      xmlns:x="urn:schemas-microsoft-com:office:excel"
      xmlns="http://www.w3.org/TR/REC-html40">
<head>
  <meta charset="UTF-8" />
  <style>
    body { font-family: Calibri, Arial, sans-serif; font-size: 11pt; color: #1E293B; }
    table { border-collapse: collapse; width: 100%; }
    th, td { border: 1px solid #CBD5E1; padding: 6px 8px; vertical-align: middle; }
    .title-bar { background: #0C1754; color: #FFFFFF; font-size: 14pt; font-weight: bold; border: 1px solid #0C1754; }
    .sub-bar { background: #1E3A8A; color: #E2E8F0; font-size: 10pt; border: 1px solid #1E3A8A; }
    .section-head { background: #0C1754; color: #FFFFFF; font-weight: bold; font-size: 11pt; text-align: left; }
    .col-head { background: #E2E8F0; color: #0F172A; font-weight: bold; }
  </style>
</head>
<body>
  <table>
    <tr><td colspan="6" class="title-bar">LAPORAN KEUANGAN USAHA - RAJASH</td></tr>
    <tr><td colspan="6" class="sub-bar">Depot Air Minum Isi Ulang RAJASH · Ulee Kareng, Banda Aceh</td></tr>
    <tr>
      <td><strong>Jenis Periode</strong></td>
      <td colspan="2">${escapeHtml(periodTypeLabel)}</td>
      <td><strong>Pemilik Usaha</strong></td>
      <td colspan="2">${escapeHtml(ownerName)}</td>
    </tr>
    <tr>
      <td><strong>Periode Laporan</strong></td>
      <td colspan="2">${escapeHtml(periodRangeText || periodLabel || '-')}</td>
      <td><strong>Waktu Unduh</strong></td>
      <td colspan="2">${escapeHtml(downloadedAt)}</td>
    </tr>
    <tr><td colspan="6" style="border:none;height:10px;"></td></tr>

    <tr><td colspan="6" class="section-head">1. Ringkasan Keuangan Periode</td></tr>
    <tr class="col-head">
      <td colspan="4">Indikator Keuangan</td>
      <td colspan="2" align="right">Nominal</td>
    </tr>
    ${summaryItems
      .map(
        (item) => `
      <tr style="background:${item.highlight ? '#EFF6FF' : '#FFFFFF'};font-weight:${item.highlight ? 'bold' : 'normal'};">
        <td colspan="4">${escapeHtml(item.label)}</td>
        <td colspan="2" align="right">${escapeHtml(formatRupiah(item.value))}</td>
      </tr>`
      )
      .join('')}
    <tr><td colspan="6" style="border:none;height:10px;"></td></tr>

    <tr><td colspan="6" class="section-head">2. Penjualan Berdasarkan Jenis Air</td></tr>
    <tr class="col-head">
      <td colspan="3">Jenis Air</td>
      <td align="right">Jumlah Galon</td>
      <td colspan="2" align="right">Total Penjualan</td>
    </tr>
    <tr>
      <td colspan="3">Air Mineral</td>
      <td align="right">${escapeHtml(waterBreakdown.mineralGalonCount || 0)} galon</td>
      <td colspan="2" align="right">${escapeHtml(formatRupiah(waterBreakdown.mineralSales))}</td>
    </tr>
    <tr>
      <td colspan="3">Air RO</td>
      <td align="right">${escapeHtml(waterBreakdown.roGalonCount || 0)} galon</td>
      <td colspan="2" align="right">${escapeHtml(formatRupiah(waterBreakdown.roSales))}</td>
    </tr>
    <tr style="background:#EFF6FF;font-weight:bold;">
      <td colspan="3">Total Penjualan Air</td>
      <td align="right">${escapeHtml(totalGalon)} galon</td>
      <td colspan="2" align="right">${escapeHtml(formatRupiah(totalWaterSales))}</td>
    </tr>
    <tr><td colspan="6" style="border:none;height:10px;"></td></tr>

    <tr><td colspan="6" class="section-head">3. Rincian Pengeluaran Operasional per Kategori</td></tr>
    <tr class="col-head">
      <td colspan="3">Kategori Pengeluaran</td>
      <td align="right">Persentase</td>
      <td colspan="2" align="right">Nominal</td>
    </tr>
    ${expenseRowsHtml}
    <tr><td colspan="6" style="border:none;height:10px;"></td></tr>

    <tr><td colspan="6" class="section-head">4. Rincian Transaksi &amp; Buku Kas Periode</td></tr>
    <tr class="col-head">
      <td align="center">No</td>
      <td>Tanggal</td>
      <td>Jenis Transaksi</td>
      <td>Keterangan</td>
      <td>Arus Kas</td>
      <td align="right">Nominal</td>
    </tr>
    ${ledgerRowsHtml}
  </table>
</body>
</html>`.trim();

  const blob = new Blob([`\uFEFF${html}`], { type: 'application/vnd.ms-excel;charset=utf-8;' });
  const url = URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url;
  link.download = `Laporan-Keuangan-RAJASH-${buildFileSlug(periodType, periodLabel)}.xls`;
  document.body.appendChild(link);
  link.click();
  document.body.removeChild(link);
  URL.revokeObjectURL(url);
}
