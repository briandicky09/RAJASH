<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreReceivablePaymentRequest;
use App\Models\Receivable;
use App\Models\ReceivablePayment;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ReceivableController extends Controller
{
    public function index(Request $request)
    {
        $likeOp = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
        $query = Receivable::with('payments')
            ->select([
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
            ]);

        if ($request->filled('status') && $request->status !== 'ALL') {
            $query->where('status', $request->status);
        }

        if ($request->filled('start_date')) {
            $query->whereDate('transaction_date', '>=', $request->start_date);
        }

        if ($request->filled('end_date')) {
            $query->whereDate('transaction_date', '<=', $request->end_date);
        }

        if ($request->filled('data_source') && $request->data_source !== 'ALL') {
            $query->where('data_source', $request->data_source);
        }

        if ($request->filled('search')) {
            $escaped = addcslashes((string) $request->search, '\\%_');
            $pattern = "%{$escaped}%";
            $query->where(function ($q) use ($pattern, $likeOp) {
                $q->whereRaw("customer_name {$likeOp} ? ESCAPE '\\'", [$pattern])
                  ->orWhereRaw("description {$likeOp} ? ESCAPE '\\'", [$pattern]);
            });
        }

        $receivables = $query->orderBy('transaction_date', 'desc')
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json([
            'data' => $receivables,
        ], 200);
    }

    public function show($id)
    {
        $receivable = Receivable::with('payments', 'income')->findOrFail($id);

        return response()->json([
            'data' => $receivable,
        ], 200);
    }

    public function storePayment(StoreReceivablePaymentRequest $request, $id)
    {
        $validated = $request->validated();
        $amount = (float) $validated['amount'];

        $dateFormatted = Carbon::parse($validated['payment_date'])->format('Ymd');
        $randomSuffix = strtoupper(Str::random(4));
        $paymentId = 'PAY-' . $dateFormatted . '-' . $randomSuffix;

        try {
            DB::beginTransaction();

            $receivable = Receivable::whereKey($id)->lockForUpdate()->first();
            if (!$receivable) {
                DB::rollBack();

                return response()->json([
                    'message' => 'Data piutang tidak ditemukan di database.',
                ], 404);
            }

            $remaining = (float) $receivable->remaining_amount;
            if ($amount > $remaining) {
                DB::rollBack();

                throw ValidationException::withMessages([
                    'amount' => ["Nominal pembayaran (Rp " . number_format($amount, 0, ',', '.') . ") melebihi sisa piutang (Rp " . number_format($remaining, 0, ',', '.') . ")."],
                ]);
            }

            ReceivablePayment::create([
                'id' => $paymentId,
                'receivable_id' => $receivable->id,
                'payment_date' => $validated['payment_date'],
                'date' => $validated['payment_date'],
                'amount' => $amount,
                'note' => $validated['note'] ?? null,
            ]);

            $newRemaining = max(0, round($remaining - $amount, 2));
            $isLunas = $newRemaining <= 0.01;
            if ($isLunas) {
                $newRemaining = 0.0;
            }
            $newPaid = (float) $receivable->paid_amount + $amount;

            $receivable->update([
                'paid_amount' => $newPaid,
                'remaining_amount' => $newRemaining,
                'status' => $isLunas ? 'Lunas' : 'Belum Lunas',
            ]);

            // Perbarui status pemasukan jika terkait
            if ($isLunas && $receivable->income) {
                $receivable->income->update(['status' => 'Lunas']);
            }

            DB::commit();

            return response()->json([
                'message' => 'Pembayaran piutang berhasil dicatat',
                'data' => $receivable->fresh('payments'),
            ], 201);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            try {
                DB::rollBack();
            } catch (\Throwable) {
                // Abaikan error rollback bila transaksi belum terbuka
            }
            error_log('[RAJASH PAYMENT ERROR] ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());

            return response()->json([
                'message' => 'Gagal mencatat pembayaran piutang: ' . $e->getMessage(),
            ], 500);
        }
    }
}
