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

        $periodIncomes = $applyPeriod(
            Income::select([
                'id',
                'date',
                'customer_name',
                'water_type',
                'ro_quantity',
                'bs_quantity',
                'ro_price',
                'bs_price',
                'quantity',
                'unit_price',
                'amount',
                'payment_method',
                'status',
                'description',
                'created_at',
            ])
        )
            ->orderBy('date', 'desc')
            ->orderBy('created_at', 'desc')
            ->get();

        $periodExpenses = $applyPeriod(
            Expense::select([
                'id',
                'date',
                'category',
                'amount',
                'description',
                'created_at',
            ])
        )
            ->orderBy('date', 'desc')
            ->orderBy('created_at', 'desc')
            ->get();

        $paymentsQuery = ReceivablePayment::with('receivable:id,customer_name,data_source')
            ->select(['id', 'receivable_id', 'payment_date', 'amount', 'note']);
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
            $payDate = substr((string) $pay->getRawOriginal('payment_date'), 0, 10)
                ?: Carbon::parse($pay->payment_date)->format('Y-m-d');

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

        // Ringkasan Keuangan Periode Terpilih + Agregasi Harian Sekaligus (O(N))
        $cashSales = 0.0;
        $creditSales = 0.0;
        $mineralSales = 0.0;
        $roSales = 0.0;
        $mineralGalonCount = 0.0;
        $roGalonCount = 0.0;

        $dailyCashSales = [];
        $dailyCreditSales = [];
        $dailyTotalSales = [];
        $dailyExpenses = [];
        $dailyPayments = [];
        $dateSet = [];

        $serializedIncomes = [];
        foreach ($periodIncomes as $inc) {
            $d = substr((string) $inc->getRawOriginal('date'), 0, 10)
                ?: Carbon::parse($inc->date)->format('Y-m-d');
            $amt = (float) $inc->amount;
            $qty = (float) $inc->quantity;
            $roQty = (float) ($inc->ro_quantity ?? 0);
            $bsQty = (float) ($inc->bs_quantity ?? 0);

            if ($inc->payment_method === 'Tunai') {
                $cashSales += $amt;
                $dailyCashSales[$d] = ($dailyCashSales[$d] ?? 0.0) + $amt;
            } elseif ($inc->payment_method === 'Kredit') {
                $creditSales += $amt;
                $dailyCreditSales[$d] = ($dailyCreditSales[$d] ?? 0.0) + $amt;
            }
            $dailyTotalSales[$d] = ($dailyTotalSales[$d] ?? 0.0) + $amt;
            $dateSet[$d] = true;

            if ($roQty > 0 || $bsQty > 0) {
                $roSales += $roQty * (float) ($inc->ro_price ?? 5000);
                $roGalonCount += $roQty;
                $mineralSales += $bsQty * (float) ($inc->bs_price ?? 4000);
                $mineralGalonCount += $bsQty;
            } else {
                if (str_contains((string) $inc->water_type, 'RO')) {
                    $roSales += $amt;
                    $roGalonCount += $qty;
                } else {
                    $mineralSales += $amt;
                    $mineralGalonCount += $qty;
                }
            }

            $serializedIncomes[] = [
                'id' => $inc->id,
                'date' => $d,
                'customer_name' => $inc->customer_name,
                'water_type' => $inc->water_type,
                'quantity' => $qty,
                'unit_price' => (float) $inc->unit_price,
                'amount' => $amt,
                'payment_method' => $inc->payment_method,
                'status' => $inc->status,
                'description' => $inc->description,
                'created_at' => $inc->created_at?->toISOString() ?? $d,
            ];
        }

        $totalSalesTransaction = $cashSales + $creditSales;
        $receivablePaymentsReceived = 0.0;
        foreach ($periodReceivablePayments as $pay) {
            $amt = (float) $pay['amount'];
            $d = $pay['date'];
            $receivablePaymentsReceived += $amt;
            $dailyPayments[$d] = ($dailyPayments[$d] ?? 0.0) + $amt;
            $dateSet[$d] = true;
        }

        $actualCashReceived = $cashSales + $receivablePaymentsReceived;

        $totalExpenses = 0.0;
        $expenseByCategoryMap = [];
        $serializedExpenses = [];
        foreach ($periodExpenses as $exp) {
            $d = substr((string) $exp->getRawOriginal('date'), 0, 10)
                ?: Carbon::parse($exp->date)->format('Y-m-d');
            $amt = (float) $exp->amount;
            $totalExpenses += $amt;
            $dailyExpenses[$d] = ($dailyExpenses[$d] ?? 0.0) + $amt;
            $dateSet[$d] = true;

            $cat = $exp->category ?: 'Lainnya';
            $expenseByCategoryMap[$cat] = ($expenseByCategoryMap[$cat] ?? 0.0) + $amt;

            $serializedExpenses[] = [
                'id' => $exp->id,
                'date' => $d,
                'category' => $exp->category,
                'amount' => $amt,
                'description' => $exp->description,
                'created_at' => $exp->created_at?->toISOString() ?? $d,
            ];
        }

        $netCashProfit = $actualCashReceived - $totalExpenses;
        $netTransactionProfit = $totalSalesTransaction - $totalExpenses;

        // Piutang aktif (keseluruhan yang belum lunas) — hitung periodUnpaidReceivables dari hasil query yang sama
        $allActiveReceivablesQuery = Receivable::select([
            'id',
            'income_id',
            'customer_name',
            'transaction_date',
            'date',
            'total_amount',
            'paid_amount',
            'remaining_amount',
            'status',
            'description',
            'created_at',
        ])
            ->where('status', 'Belum Lunas')
            ->where('remaining_amount', '>', 0)
            ->orderBy('transaction_date', 'asc');

        if ($dataSource && $dataSource !== 'ALL') {
            $allActiveReceivablesQuery->where('data_source', $dataSource);
        }
        $allActiveReceivables = $allActiveReceivablesQuery->get();

        $totalUnpaidReceivables = (float) $allActiveReceivables->sum('remaining_amount');
        $activeReceivablesCount = $allActiveReceivables->count();

        if ($periodType === 'daily' && $startDate) {
            $periodUnpaidReceivables = (float) $allActiveReceivables
                ->filter(fn ($r) => substr((string) $r->getRawOriginal('transaction_date'), 0, 10) === $startDate)
                ->sum('remaining_amount');
        } elseif (in_array($periodType, ['weekly', 'monthly'], true) && $startDate && $endDate) {
            $periodUnpaidReceivables = (float) $allActiveReceivables
                ->filter(function ($r) use ($startDate, $endDate) {
                    $txDate = substr((string) $r->getRawOriginal('transaction_date'), 0, 10);
                    return $txDate >= $startDate && $txDate <= $endDate;
                })
                ->sum('remaining_amount');
        } else {
            $periodUnpaidReceivables = $totalUnpaidReceivables;
        }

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
            'incomeCount' => count($serializedIncomes),
            'expenseCount' => count($serializedExpenses),
            'waterBreakdown' => [
                'mineralSales' => $mineralSales,
                'roSales' => $roSales,
                'mineralGalonCount' => $mineralGalonCount,
                'roGalonCount' => $roGalonCount,
            ],
        ];

        // Summary Khusus Hari Ini / Tanggal Acuan (gunakan data memori bila refDay berada dalam periode terpilih)
        $refDay = Carbon::parse($date)->format('Y-m-d');
        $refDayInsidePeriod = ($periodType === 'all')
            || ($periodType === 'daily' && $startDate === $refDay)
            || (in_array($periodType, ['weekly', 'monthly'], true) && $startDate && $endDate && $refDay >= $startDate && $refDay <= $endDate);

        if ($refDayInsidePeriod) {
            $todayCashSales = $dailyCashSales[$refDay] ?? 0.0;
            $todayCreditSales = $dailyCreditSales[$refDay] ?? 0.0;
            $todayTotalExpenses = $dailyExpenses[$refDay] ?? 0.0;
            $todayPayments = $dailyPayments[$refDay] ?? 0.0;
            $todayIncomeCount = count(array_filter($serializedIncomes, fn ($inc) => $inc['date'] === $refDay));
            $todayExpenseCount = count(array_filter($serializedExpenses, fn ($exp) => $exp['date'] === $refDay));
        } else {
            $todayIncomesQuery = Income::select(['payment_method', 'amount'])->whereDate('date', $refDay);
            $todayExpensesQuery = Expense::select(['amount'])->whereDate('date', $refDay);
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
            $todayIncomeCount = $todayIncomes->count();
            $todayExpenseCount = $todayExpenses->count();
        }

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
            'incomeCount' => $todayIncomeCount,
            'expenseCount' => $todayExpenseCount,
        ];

        $expenseBreakdown = [];
        foreach ($expenseByCategoryMap as $category => $amount) {
            $percentage = $totalExpenses > 0 ? (int) round(($amount / $totalExpenses) * 100) : 0;
            $expenseBreakdown[] = [
                'category' => $category,
                'amount' => $amount,
                'percentage' => $percentage,
            ];
        }
        usort($expenseBreakdown, fn ($a, $b) => $b['amount'] <=> $a['amount']);

        // Transaksi Terbaru (kompatibilitas balik)
        $recentIncomes = $periodIncomes->take(6)->map(function ($inc) {
            $d = substr((string) $inc->getRawOriginal('date'), 0, 10)
                ?: Carbon::parse($inc->date)->format('Y-m-d');

            return [
                'id' => $inc->id,
                'date' => $d,
                'description' => ($inc->customer_name ? "{$inc->customer_name} - " : '') . ($inc->description ?: $inc->water_type),
                'type' => 'Pemasukan',
                'subType' => $inc->water_type ?: $inc->payment_method,
                'amount' => (float) $inc->amount,
                'status' => $inc->payment_method === 'Tunai' ? 'Tunai Diterima' : ($inc->status === 'Lunas' ? 'Kredit Lunas' : 'Piutang Kredit'),
                'created_at' => $inc->created_at?->toISOString() ?? $d,
            ];
        });

        $recentExpenses = $periodExpenses->take(6)->map(function ($exp) {
            $d = substr((string) $exp->getRawOriginal('date'), 0, 10)
                ?: Carbon::parse($exp->date)->format('Y-m-d');

            return [
                'id' => $exp->id,
                'date' => $d,
                'description' => "{$exp->category} - " . ($exp->description ?: 'Biaya operasional'),
                'type' => 'Pengeluaran',
                'subType' => $exp->category,
                'amount' => (float) $exp->amount,
                'status' => 'Tercatat',
                'created_at' => $exp->created_at?->toISOString() ?? $d,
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
        $hasPeriodActivity = ! empty($serializedIncomes)
            || ! empty($serializedExpenses)
            || $periodReceivablePayments->isNotEmpty();

        if ($periodType === 'weekly' && $startDate && $endDate && $hasPeriodActivity) {
            $dateKeys = [];
            $cursor = Carbon::parse($startDate);
            $last = Carbon::parse($endDate);
            while ($cursor->lte($last)) {
                $dateKeys[] = $cursor->format('Y-m-d');
                $cursor->addDay();
            }
        } else {
            $dateKeys = array_keys($dateSet);
            sort($dateKeys);
        }

        $chartSeries = [];
        foreach ($dateKeys as $d) {
            $cIn = ($dailyCashSales[$d] ?? 0.0) + ($dailyPayments[$d] ?? 0.0);
            $crSales = $dailyCreditSales[$d] ?? 0.0;
            $totSales = $dailyTotalSales[$d] ?? 0.0;
            $exp = $dailyExpenses[$d] ?? 0.0;

            $chartSeries[] = [
                'date' => $d,
                'cashIn' => $cIn,
                'creditSales' => $crSales,
                'totalSales' => $totSales,
                'expense' => $exp,
            ];
        }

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
