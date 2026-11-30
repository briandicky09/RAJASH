<?php

require __DIR__ . '/../vendor/autoload.php';

$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

$expenseCsvPath = __DIR__ . '/../storage/app/import/pengeluaran_exact.csv';
$incomeCsvPath = __DIR__ . '/../storage/app/import/pemasukan_exact.csv';

if (!file_exists($expenseCsvPath) || !file_exists($incomeCsvPath)) {
    fwrite(STDERR, "Exact CSV files not found in storage/app/import/.\n");
    exit(1);
}

/**
 * Parse semicolon-delimited CSV file with exact header verification.
 */
function loadExactCsv(string $path, array $expectedHeader): array
{
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (!$lines || count($lines) < 2) {
        throw new RuntimeException("CSV empty or invalid: {$path}");
    }

    // Strip UTF-8 BOM if present
    $lines[0] = ltrim($lines[0], "\xEF\xBB\xBF");
    $headerCols = explode(';', $lines[0]);
    if ($headerCols !== $expectedHeader) {
        throw new RuntimeException(
            "Unexpected header in {$path}: " . implode(';', $headerCols) .
            ' | Expected: ' . implode(';', $expectedHeader)
        );
    }

    $rows = [];
    for ($i = 1; $i < count($lines); $i++) {
        $cols = explode(';', $lines[$i]);
        if (count($cols) !== count($expectedHeader)) {
            throw new RuntimeException("Column mismatch in {$path} at line " . ($i + 1));
        }
        $rows[] = array_combine($expectedHeader, $cols);
    }

    return $rows;
}

$rawExpenses = loadExactCsv($expenseCsvPath, [
    'id_pengeluaran',
    'tanggal_pengeluaran',
    'jenis_pengeluaran',
    'kategori',
    'jumlah_rp',
]);

$rawIncomes = loadExactCsv($incomeCsvPath, [
    'id_pemesanan',
    'tanggal_pemesanan',
    'id_pelanggan',
    'nama_pelanggan',
    'ro_jumlah',
    'bs_jumlah',
    'total',
    'keterangan',
]);

// Build validated DB payloads in memory before touching database
$expensePayloads = [];
$seenExpenseIds = [];
$expensePerDaySeq = [];
$expenseCategoriesMap = [];
$expenseTotalAmount = 0.0;

foreach ($rawExpenses as $idx => $row) {
    $id = trim($row['id_pengeluaran']);
    if ($id === '' || isset($seenExpenseIds[$id])) {
        throw new RuntimeException("Invalid or duplicate expense ID at index {$idx}: {$id}");
    }
    $seenExpenseIds[$id] = true;

    $dateStr = trim($row['tanggal_pengeluaran']);
    $dateObj = Carbon::createFromFormat('d/m/Y', $dateStr);
    if (!$dateObj || $dateObj->format('d/m/Y') !== $dateStr) {
        throw new RuntimeException("Invalid expense date at {$id}: {$dateStr}");
    }
    $dateYmd = $dateObj->format('Y-m-d');

    $jenis = trim($row['jenis_pengeluaran']);
    $kategori = trim($row['kategori']);
    if ($kategori === '' || !is_numeric($row['jumlah_rp'])) {
        throw new RuntimeException("Invalid category or amount at {$id}");
    }
    $amount = round((float) $row['jumlah_rp'], 2);

    $seq = $expensePerDaySeq[$dateYmd] ?? 0;
    $expensePerDaySeq[$dateYmd] = $seq + 1;
    $ts = Carbon::createFromFormat('Y-m-d H:i:s', "{$dateYmd} 08:00:00")->addSeconds($seq)->format('Y-m-d H:i:s');

    $expenseCategoriesMap[$kategori] = true;
    $expenseTotalAmount += $amount;

    $expensePayloads[] = [
        'id' => $id,
        'date' => $dateYmd,
        'category' => $kategori,
        'raw_jenis' => $jenis,
        'amount' => $amount,
        'description' => $jenis,
        'data_source' => 'real',
        'raw_reference' => $id,
        'created_at' => $ts,
        'updated_at' => $ts,
    ];
}

$incomePayloads = [];
$receivablePayloads = [];
$seenIncomeIds = [];
$incomePerDaySeq = [];
$incomeTotalAmount = 0.0;
$receivableTotalAmount = 0.0;

foreach ($rawIncomes as $idx => $row) {
    $id = trim($row['id_pemesanan']);
    if ($id === '' || isset($seenIncomeIds[$id])) {
        throw new RuntimeException("Invalid or duplicate income ID at index {$idx}: {$id}");
    }
    $seenIncomeIds[$id] = true;

    $dateStr = trim($row['tanggal_pemesanan']);
    $dateObj = Carbon::createFromFormat('d/m/Y', $dateStr);
    if (!$dateObj || $dateObj->format('d/m/Y') !== $dateStr) {
        throw new RuntimeException("Invalid income date at {$id}: {$dateStr}");
    }
    $dateYmd = $dateObj->format('Y-m-d');

    $idPelanggan = trim($row['id_pelanggan']);
    $namaPelanggan = trim($row['nama_pelanggan']);
    $roQty = (int) trim($row['ro_jumlah']);
    $bsQty = (int) trim($row['bs_jumlah']);
    $totalQty = $roQty + $bsQty;

    if (!is_numeric($row['total'])) {
        throw new RuntimeException("Invalid income amount at {$id}: {$row['total']}");
    }
    $amount = round((float) $row['total'], 2);

    $keterangan = trim($row['keterangan']);
    if (!in_array($keterangan, ['Sudah Bayar', 'Belum Bayar'], true)) {
        throw new RuntimeException("Unexpected keterangan at {$id}: {$keterangan}");
    }

    $waterType = ($roQty > 0 && $bsQty > 0)
        ? 'Campuran (RO + Biasa)'
        : ($roQty > 0 ? 'Air RO' : ($bsQty > 0 ? 'Air Biasa (BS)' : '-'));

    $unitPrice = $totalQty > 0 ? round($amount / $totalQty, 2) : 0.00;
    $paymentMethod = $keterangan === 'Belum Bayar' ? 'Kredit' : 'Tunai';
    $status = $keterangan === 'Belum Bayar' ? 'Belum Lunas' : 'Lunas';

    $seq = $incomePerDaySeq[$dateYmd] ?? 0;
    $incomePerDaySeq[$dateYmd] = $seq + 1;
    $ts = Carbon::createFromFormat('Y-m-d H:i:s', "{$dateYmd} 08:00:00")->addSeconds($seq)->format('Y-m-d H:i:s');

    $description = "{$id} ({$idPelanggan}) • RO: {$roQty}, BS: {$bsQty} • {$keterangan}";

    $incomeTotalAmount += $amount;

    $incomePayloads[] = [
        'id' => $id,
        'date' => $dateYmd,
        'customer_name' => $namaPelanggan,
        'raw_customer_name' => $namaPelanggan,
        'water_type' => $waterType,
        'ro_quantity' => $roQty,
        'bs_quantity' => $bsQty,
        'ro_price' => 5000.00,
        'bs_price' => 4000.00,
        'quantity' => $totalQty,
        'unit_price' => $unitPrice,
        'amount' => $amount,
        'payment_method' => $paymentMethod,
        'status' => $status,
        'description' => $description,
        'data_source' => 'real',
        'raw_reference' => $id,
        'created_at' => $ts,
        'updated_at' => $ts,
    ];

    if ($keterangan === 'Belum Bayar' && $amount > 0) {
        $receivableTotalAmount += $amount;
        $receivablePayloads[] = [
            'id' => 'RCV-' . $id,
            'income_id' => $id,
            'customer_name' => $namaPelanggan,
            'transaction_date' => $dateYmd,
            'date' => $dateYmd,
            'total_amount' => $amount,
            'paid_amount' => 0.00,
            'remaining_amount' => $amount,
            'status' => 'Belum Lunas',
            'description' => "Piutang {$id} ({$idPelanggan}) • RO: {$roQty}, BS: {$bsQty}",
            'data_source' => 'real',
            'raw_reference' => $id,
            'created_at' => $ts,
            'updated_at' => $ts,
        ];
    }
}

$categoryDescriptions = [
    'Gaji karyawan' => 'Upah harian, mingguan, dan gaji karyawan operasional depot RAJASH.',
    'Becak' => 'Biaya BBM, perbaikan ban, sparepart, dan perawatan armada becak pengantaran.',
    'Listrik/Genset' => 'Pembelian token listrik depot dan bahan bakar/oli genset.',
    'PDAM' => 'Tagihan rutin air bersih PDAM untuk operasional depot.',
    'Peralatan & perbaikan air' => 'Tutup galon, tisu, saringan filter, pompa air, dan perbaikan instalasi air.',
    'Non-operasional' => 'Pengeluaran non-operasional (donasi, konsumsi, kegiatan sosial, dll).',
    'Lain-lain' => 'Pengeluaran operasional lain-lain depot.',
];

$now = Carbon::now()->format('Y-m-d H:i:s');
$categoryPayloads = [];
foreach (array_keys($categoryDescriptions) as $catName) {
    if (isset($expenseCategoriesMap[$catName])) {
        $categoryPayloads[] = [
            'name' => $catName,
            'description' => $categoryDescriptions[$catName],
            'is_default' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }
}
foreach (array_keys($expenseCategoriesMap) as $catName) {
    if (!isset($categoryDescriptions[$catName])) {
        $categoryPayloads[] = [
            'name' => $catName,
            'description' => "Kategori pengeluaran {$catName}.",
            'is_default' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }
}

DB::transaction(function () use (
    $categoryPayloads,
    $expensePayloads,
    $incomePayloads,
    $receivablePayloads,
    $expenseTotalAmount,
    $incomeTotalAmount,
    $now
) {
    // Delete old data in FK-safe order
    DB::table('receivable_payments')->delete();
    DB::table('receivables')->delete();
    DB::table('incomes')->delete();
    DB::table('expenses')->delete();
    DB::table('import_errors')->delete();
    DB::table('import_batches')->delete();
    DB::table('expense_categories')->delete();

    DB::table('expense_categories')->insert($categoryPayloads);

    foreach (array_chunk($expensePayloads, 250) as $chunk) {
        DB::table('expenses')->insert($chunk);
    }

    foreach (array_chunk($incomePayloads, 250) as $chunk) {
        DB::table('incomes')->insert($chunk);
    }

    foreach (array_chunk($receivablePayloads, 250) as $chunk) {
        DB::table('receivables')->insert($chunk);
    }

    DB::table('import_batches')->insert([
        [
            'id' => 'BATCH-EXACT-PEMASUKAN-CSV',
            'filename' => 'DATA_PEMASUKAN_RAJASH.csv',
            'sheet_name' => 'CSV',
            'file_type' => 'pemasukan_exact_csv',
            'data_source' => 'real',
            'total_rows' => count($incomePayloads),
            'imported_rows' => count($incomePayloads),
            'skipped_rows' => 0,
            'failed_rows' => 0,
            'total_amount' => $incomeTotalAmount,
            'status' => 'completed',
            'summary' => json_encode([
                'first_id' => $incomePayloads[0]['id'],
                'last_id' => end($incomePayloads)['id'],
                'receivables_created' => count($receivablePayloads),
            ]),
            'created_at' => $now,
            'updated_at' => $now,
        ],
        [
            'id' => 'BATCH-EXACT-PENGELUARAN-CSV',
            'filename' => 'DATA_PENGELUARAN_RAJASH.csv',
            'sheet_name' => 'CSV',
            'file_type' => 'pengeluaran_exact_csv',
            'data_source' => 'real',
            'total_rows' => count($expensePayloads),
            'imported_rows' => count($expensePayloads),
            'skipped_rows' => 0,
            'failed_rows' => 0,
            'total_amount' => $expenseTotalAmount,
            'status' => 'completed',
            'summary' => json_encode([
                'first_id' => $expensePayloads[0]['id'],
                'last_id' => end($expensePayloads)['id'],
            ]),
            'created_at' => $now,
            'updated_at' => $now,
        ],
    ]);
});

echo "Database replaced successfully.\n";
echo "Expenses inserted: " . count($expensePayloads) . " (sum: {$expenseTotalAmount})\n";
echo "Incomes inserted: " . count($incomePayloads) . " (sum: {$incomeTotalAmount})\n";
echo "Receivables inserted: " . count($receivablePayloads) . " (sum: {$receivableTotalAmount})\n";
echo "Expense categories inserted: " . count($categoryPayloads) . "\n";
