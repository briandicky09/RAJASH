<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreExpenseRequest;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ExpenseController extends Controller
{
    public function categories()
    {
        $categories = ExpenseCategory::orderBy('id', 'asc')->get();
        return response()->json([
            'data' => $categories,
        ], 200);
    }

    public function index(Request $request)
    {
        $likeOp = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
        $query = DB::table('expenses')->select([
            'id',
            'date',
            'category',
            'amount',
            'description',
            'created_at',
        ]);

        if ($request->filled('start_date')) {
            $query->whereDate('date', '>=', $request->start_date);
        }

        if ($request->filled('end_date')) {
            $query->whereDate('date', '<=', $request->end_date);
        }

        if ($request->filled('category') && $request->category !== 'ALL') {
            $query->where('category', $request->category);
        }

        if ($request->filled('data_source') && $request->data_source !== 'ALL') {
            $query->where('data_source', $request->data_source);
        }

        if ($request->filled('search')) {
            $escaped = addcslashes((string) $request->search, '\\%_');
            $pattern = "%{$escaped}%";
            $query->where(function ($q) use ($pattern, $likeOp) {
                $q->whereRaw("category {$likeOp} ? ESCAPE '\\'", [$pattern])
                  ->orWhereRaw("description {$likeOp} ? ESCAPE '\\'", [$pattern])
                  ->orWhereRaw("raw_jenis {$likeOp} ? ESCAPE '\\'", [$pattern]);
            });
        }

        $rows = $query->orderBy('date', 'desc')
            ->orderBy('created_at', 'desc')
            ->get();

        $expenses = [];
        foreach ($rows as $row) {
            $expenses[] = [
                'id' => $row->id,
                'date' => substr((string) $row->date, 0, 10),
                'category' => $row->category,
                'amount' => (float) ($row->amount ?? 0),
                'description' => $row->description,
                'created_at' => $row->created_at,
            ];
        }

        return response()->json([
            'data' => $expenses,
        ], 200);
    }

    public function store(StoreExpenseRequest $request)
    {
        $validated = $request->validated();

        $dateFormatted = Carbon::parse($validated['date'])->format('Ymd');
        $randomSuffix = strtoupper(Str::random(4));
        $expenseId = 'EXP-' . $dateFormatted . '-' . $randomSuffix;

        $expense = Expense::create([
            'id' => $expenseId,
            'date' => $validated['date'],
            'category' => $validated['category'],
            'raw_jenis' => $validated['category'],
            'amount' => $validated['amount'],
            'description' => $validated['description'] ?? null,
            'data_source' => 'application',
        ]);

        return response()->json([
            'message' => 'Pengeluaran operasional berhasil dicatat',
            'data' => $expense,
        ], 201);
    }

    public function destroy($id)
    {
        $expense = Expense::findOrFail($id);
        $expense->delete();

        return response()->json([
            'message' => 'Pengeluaran berhasil dihapus',
            'data' => null,
        ], 200);
    }
}
