<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class StoreReceivablePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'min:1'],
            'payment_date' => ['required', 'date'],
            'note' => ['nullable', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'amount.required' => 'Nominal pembayaran piutang wajib diisi.',
            'amount.numeric' => 'Nominal pembayaran piutang harus berupa angka.',
            'amount.min' => 'Nominal pembayaran piutang minimal Rp1.',
            'payment_date.required' => 'Tanggal pembayaran piutang wajib diisi.',
            'payment_date.date' => 'Format tanggal pembayaran piutang tidak valid.',
        ];
    }
}
