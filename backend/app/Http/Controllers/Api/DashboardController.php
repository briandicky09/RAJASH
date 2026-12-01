<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\Income;
use App\Models\Receivable;
use App\Models\ReceivablePayment;
use Carbon\Carbon;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $periodType = $request->query('period_type', 'monthly');
        $month = $request->query('month', Carbon::now()->format('Y-m'));
        $date = $request->query('date', Carbon::now()->format('Y-m-d'));
        $dataSource = $request->query('data_source');

        $startDate = null;
        $endDate = null;

        if ($periodType === 'daily') {
            $startDate = Carbon::parse($date)->format('Y-m-d');
            $endDate = $startDate;
        } elseif ($periodType === 'weekly') {
            $refDate = Carbon::parse($date);
            $startDate = $refDate->copy()->startOfWeek(Carbon::MONDAY)->format('Y-m-d');
            $endDate = $refDate->copy()->endOfWeek(Carbon::SUNDAY)->format('Y-m-d');
        } elseif ($periodType === 'monthly') {
            $monthStart = Carbon::createFromFormat('Y-m', $month)->startOfMonth();
            $startDate = $monthStart->format('Y-m-d');
            $endDate = $monthStart->copy()->endOfMonth()->format('Y-m-d');
        }

        // Filter periode terpadu ('daily', 'weekly', 'monthly', 'all') + data_source
        $applyPeriod = function ($query, $dateCol = 'date') use ($periodType, $startDate, $endDate, $dataSource) {
            if ($periodType === 'daily' && $startDate) {
                $query->whereDate($dateCol, $startDate);
            } elseif (in_array($periodType, ['weekly', 'monthly'], true) && $startDate && $endDate) {
                $query->whereDate($dateCol, '>=', $startDate)
                    ->whereDate($dateCol, '<=', $endDate);
            }

            if ($dataSource && $dataSource !== 'ALL') {
                $query->where('data_source', $dataSource);
            }

            return $query;
        };

        $periodIncomes = $applyPeriod(Income::query())
            ->orderBy('date', 'desc')
            ->orderBy('created_at', 'desc')
            ->get();

        $periodExpenses = $applyPeriod(Expense::query())
            ->orderBy('date', 'desc')
            ->orderBy('created_at', 'desc')
            ->get();

        $paymentsQuery = ReceivablePayment::with('receivable');
        if ($periodType === 'daily' && $startDate) {
            $paymentsQuery->whereDate('payment_date', $startDate);
        } elseif (in_array($periodType, ['weekly', 'monthly'], true) && $startDate && $endDate) {
            $paymentsQuery->whereDate('payment_date', '>=', $startDate)
                ->whereDate('payment_date', '<=', $endDate);
        }
        if ($dataSource && $dataSource !== 'ALL') {
            $paymentsQuery->whereHas('receivable', function ($q) use ($dataSource) {
                $q->where('data_source', $dataSource);
            });
        }
        $rawPayments = $paymentsQuery->orderBy('payment_date', 'desc')->get();

        $periodReceivablePayments = $rawPayments->map(function ($pay) {
            $payDate = Carbon::parse($pay->payment_date)->format('Y-m-d');
            return [
                'id' => $pay->id,
                'date' => $payDate,
                'payment_date' => $payDate,
                'customer_name' => $pay->receivable?->customer_name ?? 'Pelanggan Piutang',
                'receivable_id' => $pay->receivable_id,
                'amount' => (float) $pay->amount,
                'note' => $pay->note,
            ];
        })->values();

        // Ringkasan Keuangan Periode Terpilih
        $cashSales = (float) $periodIncomes->where('payment_method', 'Tunai')->sum('amount');
        $creditSales = (float) $periodIncomes->where('payment_method', 'Kredit')->sum('amount');
        $totalSalesTransaction = $cashSales + $creditSales;
        $receivablePaymentsReceived = (float) $periodReceivablePayments->sum('amount');
        $actualCashReceived = $cashSales + $receivablePaymentsReceived;
        $totalExpenses = (float) $periodExpenses->sum('amount');
        $netCashProfit = $actualCashReceived - $totalExpenses;
        $netTransactionProfit = $totalSalesTransaction - $totalExpenses;

        // Rincian penjualan berdasarkan jenis air (Air Mineral vs Air RO)
        $mineralSales = 0.0;
        $roSales = 0.0;
        $mineralGalonCount = 0.0;
        $roGalonCount = 0.0;

        foreach ($periodIncomes as $inc) {
            $roQty = (float) ($inc->ro_quantity ?? 0);
            $bsQty = (float) ($inc->bs_quantity ?? 0);

            if ($roQty > 0 || $bsQty > 0) {
                $roSales += $roQty * (float) ($inc->ro_price ?? 5000);
                $roGalonCount += $roQty;
                $mineralSales += $bsQty * (float) ($inc->bs_price ?? 4000);
                $mineralGalonCount += $bsQty;
            } else {
                if (str_contains((string) $inc->water_type, 'RO')) {
                    $roSales += (float) $inc->amount;
                    $roGalonCount += (float) $inc->quantity;
                } else {
                    $mineralSales += (float) $inc->amount;
                    $mineralGalonCount += (float) $inc->quantity;
                }
            }
        }

        // Piutang aktif (keseluruhan yang belum lunas) & piutang periode berjalan
        $allActiveReceivablesQuery = Receivable::where('status', 'Belum Lunas')
            ->where('remaining_amount', '>', 0)
            ->orderBy('transaction_date', 'asc');

        if ($dataSource && $dataSource !== 'ALL') {
            $allActiveReceivablesQuery->where('data_source', $dataSource);
        }
        $allActiveReceivables = $allActiveReceivablesQuery->get();

        $totalUnpaidReceivables = (float) $allActiveReceivables->sum('remaining_amount');
        $activeReceivablesCount = $allActiveReceivables->count();

        $periodUnpaidQuery = Receivable::where('status', 'Belum Lunas')
            ->where('remaining_amount', '>', 0);
        if ($periodType === 'daily' && $startDate) {
            $periodUnpaidQuery->whereDate('transaction_date', $startDate);
        } elseif (in_array($periodType, ['weekly', 'monthly'], true) && $startDate && $endDate) {
            $periodUnpaidQuery->whereDate('transaction_date', '>=', $startDate)
                ->whereDate('transaction_date', '<=', $endDate);
        }
        if ($dataSource && $dataSource !== 'ALL') {
            $periodUnpaidQuery->where('data_source', $dataSource);
        }
        $periodUnpaidReceivables = (float) $periodUnpaidQuery->sum('remaining_amount');

        $summary = [
            'cashSales' => $cashSales,
            'creditSales' => $creditSales,
            'totalSalesTransaction' => $totalSalesTransaction,
            'receivablePaymentsReceived' => $receivablePaymentsReceived,
            'actualCashReceived' => $actualCashReceived,
            'totalExpenses' => $totalExpenses,
            'netCashProfit' => $netCashProfit,
            'netTransactionProfit' => $netTransactionProfit,
            'totalUnpaidReceivables' => $totalUnpaidReceivables,
            'activeReceivablesCount' => $activeReceivablesCount,
            'periodUnpaidReceivables' => $periodUnpaidReceivables,
            'incomeCount' => $periodIncomes->count(),
            'expenseCount' => $periodExpenses->count(),
            'waterBreakdown' => [
                'mineralSales' => $mineralSales,
                'roSales' => $roSales,
                'mineralGalonCount' => $mineralGalonCount,
                'roGalonCount' => $roGalonCount,
            ],
        ];

        // Summary Khusus Hari Ini / Tanggal Acuan
        $refDay = Carbon::parse($date)->format('Y-m-d');
        $todayIncomesQuery = Income::whereDate('date', $refDay);
        $todayExpensesQuery = Expense::whereDate('date', $refDay);
        $todayPaymentsQuery = ReceivablePayment::whereDate('payment_date', $refDay);

        if ($dataSource && $dataSource !== 'ALL') {
            $todayIncomesQuery->where('data_source', $dataSource);
            $todayExpensesQuery->where('data_source', $dataSource);
            $todayPaymentsQuery->whereHas('receivable', function ($q) use ($dataSource) {
                $q->where('data_source', $dataSource);
            });
        }

        $todayIncomes = $todayIncomesQuery->get();
        $todayExpenses = $todayExpensesQuery->get();
        $todayPayments = (float) $todayPaymentsQuery->sum('amount');

        $todayCashSales = (float) $todayIncomes->where('payment_method', 'Tunai')->sum('amount');
        $todayCreditSales = (float) $todayIncomes->where('payment_method', 'Kredit')->sum('amount');
        $todayTotalExpenses = (float) $todayExpenses->sum('amount');
        $todayActualCash = $todayCashSales + $todayPayments;

        $todaySummary = [
            'cashSales' => $todayCashSales,
            'creditSales' => $todayCreditSales,
            'totalSalesTransaction' => $todayCashSales + $todayCreditSales,
            'receivablePaymentsReceived' => $todayPayments,
            'actualCashReceived' => $todayActualCash,
            'totalExpenses' => $todayTotalExpenses,
            'netCashProfit' => $todayActualCash - $todayTotalExpenses,
            'netTransactionProfit' => ($todayCashSales + $todayCreditSales) - $todayTotalExpenses,
            'totalUnpaidReceivables' => $totalUnpaidReceivables,
            'activeReceivablesCount' => $activeReceivablesCount,
            'incomeCount' => $todayIncomes->count(),
            'expenseCount' => $todayExpenses->count(),
        ];

        // Rincian Pengeluaran Operasional per Kategori
        $expenseByCategoryMap = [];
        foreach ($periodExpenses as $exp) {
            $cat = $exp->category ?: 'Lainnya';
            $expenseByCategoryMap[$cat] = ($expenseByCategoryMap[$cat] ?? 0.0) + (float) $exp->amount;
        }

        $expenseBreakdown = [];
        foreach ($expenseByCategoryMap as $category => $amount) {
            $percentage = $totalExpenses > 0 ? (int) round(($amount / $totalExpenses) * 100) : 0;
            $expenseBreakdown[] = [
                'category' => $category,
                'amount' => $amount,
                'percentage' => $percentage,
            ];
        }
        usort($expenseBreakdown, fn($a, $b) => $b['amount'] <=> $a['amount']);

        // Transaksi Terbaru (kompatibilitas balik)
        $recentIncomes = $periodIncomes->take(6)->map(function ($inc) {
            return [
                'id' => $inc->id,
                'date' => Carbon::parse($inc->date)->format('Y-m-d'),
                'description' => ($inc->customer_name ? "{$inc->customer_name} - " : '') . ($inc->description ?: $inc->water_type),
                'type' => 'Pemasukan',
                'subType' => $inc->water_type ?: $inc->payment_method,
                'amount' => (float) $inc->amount,
                'status' => $inc->payment_method === 'Tunai' ? 'Tunai Diterima' : ($inc->status === 'Lunas' ? 'Kredit Lunas' : 'Piutang Kredit'),
                'created_at' => $inc->created_at?->toISOString() ?? Carbon::parse($inc->date)->format('Y-m-d'),
            ];
        });

        $recentExpenses = $periodExpenses->take(6)->map(function ($exp) {
            return [
                'id' => $exp->id,
                'date' => Carbon::parse($exp->date)->format('Y-m-d'),
                'description' => "{$exp->category} - " . ($exp->description ?: 'Biaya operasional'),
                'type' => 'Pengeluaran',
                'subType' => $exp->category,
                'amount' => (float) $exp->amount,
                'status' => 'Tercatat',
                'created_at' => $exp->created_at?->toISOString() ?? Carbon::parse($exp->date)->format('Y-m-d'),
            ];
        });

        $combinedTransactions = $recentIncomes->concat($recentExpenses)
            ->sort(function ($a, $b) {
                if ($b['date'] !== $a['date']) {
                    return strcmp($b['date'], $a['date']);
                }
                return strcmp($b['created_at'], $a['created_at']);
            })
            ->values()
            ->slice(0, 6);

        // Chart Series (Mingguan menampilkan Senin-Minggu jika ada transaksi di rentang minggu)
        $dateSet = [];
        $hasPeriodActivity = $periodIncomes->isNotEmpty()
            || $periodExpenses->isNotEmpty()
            || $periodReceivablePayments->isNotEmpty();

        if ($periodType === 'weekly' && $startDate && $endDate && $hasPeriodActivity) {
            $cursor = Carbon::parse($startDate);
            $last = Carbon::parse($endDate);
            while ($cursor->lte($last)) {
                $dateSet[$cursor->format('Y-m-d')] = true;
                $cursor->addDay();
            }
        } else {
            foreach ($periodIncomes as $i) {
                $dateSet[Carbon::parse($i->date)->format('Y-m-d')] = true;
            }
            foreach ($periodExpenses as $e) {
                $dateSet[Carbon::parse($e->date)->format('Y-m-d')] = true;
            }
            foreach ($periodReceivablePayments as $p) {
                $dateSet[$p['date']] = true;
            }
            ksort($dateSet);
        }

        $chartSeries = [];
        foreach (array_keys($dateSet) as $d) {
            $dayIncomes = $periodIncomes->filter(fn($i) => Carbon::parse($i->date)->format('Y-m-d') === $d);
            $dayExpenses = $periodExpenses->filter(fn($e) => Carbon::parse($e->date)->format('Y-m-d') === $d);
            $dayPayments = (float) $periodReceivablePayments->filter(fn($p) => $p['date'] === $d)->sum('amount');

            $cIn = (float) $dayIncomes->where('payment_method', 'Tunai')->sum('amount') + $dayPayments;
            $crSales = (float) $dayIncomes->where('payment_method', 'Kredit')->sum('amount');
            $totSales = (float) $dayIncomes->sum('amount');
            $exp = (float) $dayExpenses->sum('amount');

            $chartSeries[] = [
                'date' => $d,
                'cashIn' => $cIn,
                'creditSales' => $crSales,
                'totalSales' => $totSales,
                'expense' => $exp,
            ];
        }

        $serializedIncomes = $periodIncomes->map(function ($inc) {
            return [
                'id' => $inc->id,
                'date' => Carbon::parse($inc->date)->format('Y-m-d'),
                'customer_name' => $inc->customer_name,
                'water_type' => $inc->water_type,
                'quantity' => (float) $inc->quantity,
                'unit_price' => (float) $inc->unit_price,
                'amount' => (float) $inc->amount,
                'payment_method' => $inc->payment_method,
                'status' => $inc->status,
                'description' => $inc->description,
                'created_at' => $inc->created_at?->toISOString() ?? Carbon::parse($inc->date)->format('Y-m-d'),
            ];
        })->values();

        $serializedExpenses = $periodExpenses->map(function ($exp) {
            return [
                'id' => $exp->id,
                'date' => Carbon::parse($exp->date)->format('Y-m-d'),
                'category' => $exp->category,
                'amount' => (float) $exp->amount,
                'description' => $exp->description,
                'created_at' => $exp->created_at?->toISOString() ?? Carbon::parse($exp->date)->format('Y-m-d'),
            ];
        })->values();

        return response()->json([
            'data' => [
                'summary' => $summary,
                'todaySummary' => $todaySummary,
                'periodRange' => [
                    'start' => $startDate,
                    'end' => $endDate,
                ],
                'periodIncomes' => $serializedIncomes,
                'periodExpenses' => $serializedExpenses,
                'periodReceivablePayments' => $periodReceivablePayments,
                'expenseBreakdown' => $expenseBreakdown,
                'recentTransactions' => $combinedTransactions,
                'outstandingReceivables' => $allActiveReceivables->slice(0, 5)->values(),
                'allActiveReceivables' => $allActiveReceivables,
                'chartSeries' => $chartSeries,
            ],
        ], 200);
    }
}
