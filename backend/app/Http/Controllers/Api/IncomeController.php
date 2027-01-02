<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\CheckDuplicateIncomeRequest;
use App\Http\Requests\Api\StoreIncomeRequest;
use App\Models\Income;
use App\Models\Receivable;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class IncomeController extends Controller
{
    public function index(Request $request)
    {
        $likeOp = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
        $query = DB::table('incomes')->select([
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
        ]);

        if ($request->filled('start_date')) {
            $query->whereDate('date', '>=', $request->start_date);
        }

        if ($request->filled('end_date')) {
            $query->whereDate('date', '<=', $request->end_date);
        }

        if ($request->filled('payment_method') && $request->payment_method !== 'ALL') {
            $query->where('payment_method', $request->payment_method);
        }

        if ($request->filled('data_source') && $request->data_source !== 'ALL') {
            $query->where('data_source', $request->data_source);
        }

        if ($request->filled('search')) {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], (string) $request->search);
            $pattern = "%{$escaped}%";
            $query->where(function ($q) use ($pattern, $likeOp) {
                $q->whereRaw("id {$likeOp} ? ESCAPE '!'", [$pattern])
                  ->orWhereRaw("customer_name {$likeOp} ? ESCAPE '!'", [$pattern])
                  ->orWhereRaw("raw_customer_name {$likeOp} ? ESCAPE '!'", [$pattern])
                  ->orWhereRaw("description {$likeOp} ? ESCAPE '!'", [$pattern])
                  ->orWhereRaw("water_type {$likeOp} ? ESCAPE '!'", [$pattern]);
            });
        }

        $rows = $query->orderBy('date', 'desc')
            ->orderBy('created_at', 'desc')
            ->get();

        $incomes = [];
        foreach ($rows as $row) {
            $ro = (float) ($row->ro_quantity ?? 0);
            $bs = (float) ($row->bs_quantity ?? 0);
            $wt = $row->water_type;
            if (empty($wt) || $wt === 'Air Mineral' || $wt === 'Air RO') {
                if ($ro > 0 && $bs > 0) {
                    $wt = 'Campuran (RO + Biasa)';
                } elseif ($ro > 0) {
                    $wt = 'Air RO';
                } elseif ($bs > 0) {
                    $wt = 'Air Biasa (BS)';
                } else {
                    $wt = $wt ?: 'Air Biasa (BS)';
                }
            }
            $qty = ($ro + $bs) > 0 ? ($ro + $bs) : (float) ($row->quantity ?? 0);

            $incomes[] = [
                'id' => $row->id,
                'date' => substr((string) $row->date, 0, 10),
                'customer_name' => $row->customer_name,
                'water_type' => $wt,
                'ro_quantity' => $ro,
                'bs_quantity' => $bs,
                'ro_price' => (float) ($row->ro_price ?? 0),
                'bs_price' => (float) ($row->bs_price ?? 0),
                'quantity' => $qty,
                'unit_price' => (float) ($row->unit_price ?? 0),
                'amount' => (float) ($row->amount ?? 0),
                'payment_method' => $row->payment_method,
                'status' => $row->status,
                'description' => $row->description,
                'created_at' => $row->created_at,
            ];
        }

        return response()->json([
            'data' => $incomes,
        ], 200);
    }

    public function checkDuplicate(CheckDuplicateIncomeRequest $request)
    {
        $validated = $request->validated();

        $date = Carbon::parse($validated['date'])->format('Y-m-d');
        $customerName = trim($validated['customer_name'] ?? '');
        $amount = (float) $validated['amount'];

        $query = Income::whereDate('date', $date)
            ->where('amount', $amount);

        if (!empty($customerName)) {
            $likeOp = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $customerName);
            $pattern = "%{$escaped}%";
            $query->where(function ($q) use ($pattern, $likeOp) {
                $q->whereRaw("customer_name {$likeOp} ? ESCAPE '!'", [$pattern])
                  ->orWhereRaw("raw_customer_name {$likeOp} ? ESCAPE '!'", [$pattern]);
            });
        }

        $matches = $query->limit(5)->get();

        return response()->json([
            'data' => [
                'isDuplicate' => $matches->isNotEmpty(),
                'matches' => $matches,
            ],
        ], 200);
    }

    public function store(StoreIncomeRequest $request)
    {
        $validated = $request->validated();

        $dateFormatted = Carbon::parse($validated['date'])->format('Ymd');
        $nextOrderNum = $this->generateNextOrderNumber();
        $incomeId = 'OR-' . $nextOrderNum;

        $paymentMethod = $validated['payment_method'];
        $status = ($paymentMethod === 'Tunai') ? 'Lunas' : 'Belum Lunas';

        $customerName = !empty($validated['customer_name']) ? trim($validated['customer_name']) : 'Pelanggan Depot Langsung';
        $waterType = $validated['water_type'] ?? 'Air Mineral';
        $roQty = (float) ($validated['ro_quantity'] ?? 0);
        $bsQty = (float) ($validated['bs_quantity'] ?? 0);
        $totalQty = (float) ($validated['quantity'] ?? ($roQty + $bsQty));

        if ($roQty <= 0 && $bsQty <= 0 && $totalQty > 0) {
            if (str_contains((string) $waterType, 'RO')) {
                $roQty = $totalQty;
            } else {
                $bsQty = $totalQty;
            }
        }

        $userDesc = trim((string) ($validated['description'] ?? ''));
        $statusText = $paymentMethod === 'Tunai' ? 'Sudah Bayar' : 'Piutang Tempo';
        $defaultDetail = 'RO: ' . (int) $roQty . ', BS: ' . (int) $bsQty . ' • ' . $statusText;
        $finalDescription = $userDesc !== ''
            ? (str_starts_with($userDesc, $incomeId) ? $userDesc : "{$incomeId} • {$userDesc}")
            : "{$incomeId} • {$defaultDetail}";

        $income = DB::transaction(function () use (
            $incomeId,
            $validated,
            $customerName,
            $waterType,
            $roQty,
            $bsQty,
            $totalQty,
            $paymentMethod,
            $status,
            $finalDescription,
            $dateFormatted,
            $nextOrderNum
        ) {
            $income = Income::create([
                'id' => $incomeId,
                'date' => $validated['date'],
                'customer_name' => $customerName,
                'raw_customer_name' => $customerName,
                'water_type' => $waterType,
                'ro_quantity' => $roQty,
                'bs_quantity' => $bsQty,
                'ro_price' => $validated['ro_price'] ?? 5000.00,
                'bs_price' => $validated['bs_price'] ?? 4000.00,
                'quantity' => $totalQty > 0 ? $totalQty : 1,
                'unit_price' => $validated['unit_price'] ?? ($totalQty > 0 ? $validated['amount'] / $totalQty : 0),
                'amount' => $validated['amount'],
                'payment_method' => $paymentMethod,
                'status' => $status,
                'description' => $finalDescription,
                'data_source' => 'application',
                'raw_reference' => $incomeId,
            ]);

            // Otomatis buat entitas piutang jika Kredit
            if ($paymentMethod === 'Kredit' && $income->amount > 0) {
                $receivableId = 'RCV-' . $dateFormatted . '-' . $nextOrderNum;
                Receivable::create([
                    'id' => $receivableId,
                    'income_id' => $income->id,
                    'customer_name' => $income->customer_name,
                    'transaction_date' => $income->date,
                    'date' => $income->date,
                    'total_amount' => $income->amount,
                    'paid_amount' => 0,
                    'remaining_amount' => $income->amount,
                    'status' => 'Belum Lunas',
                    'description' => $income->description,
                    'data_source' => 'application',
                ]);
            }

            return $income;
        });

        return response()->json([
            'message' => 'Pemasukan berhasil dicatat',
            'data' => $income,
        ], 201);
    }

    private function generateNextOrderNumber(): int
    {
        $existingIds = DB::table('incomes')
            ->where('id', 'like', 'OR-%')
            ->pluck('id');

        $maxNumber = 0;
        foreach ($existingIds as $id) {
            if (preg_match('/^OR-(\d+)$/', (string) $id, $matches)) {
                $num = (int) $matches[1];
                if ($num > $maxNumber) {
                    $maxNumber = $num;
                }
            }
        }

        $next = $maxNumber + 1;
        while (DB::table('incomes')->where('id', 'OR-' . $next)->exists()) {
            $next++;
        }

        return $next;
    }

    public function destroy($id)
    {
        DB::transaction(function () use ($id) {
            $income = Income::findOrFail($id);

            if ($income->receivable) {
                $income->receivable->delete();
            }

            $income->delete();
        });

        return response()->json([
            'message' => 'Pemasukan berhasil dihapus',
            'data' => null,
        ], 200);
    }
}
