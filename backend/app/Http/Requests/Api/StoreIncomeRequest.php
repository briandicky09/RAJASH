<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class StoreIncomeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'date' => ['required', 'date'],
            'customer_name' => ['required_if:payment_method,Kredit', 'nullable', 'string', 'max:255'],
            'water_type' => ['nullable', 'string', 'max:100'],
            'ro_quantity' => ['nullable', 'numeric', 'min:0'],
            'bs_quantity' => ['nullable', 'numeric', 'min:0'],
            'ro_price' => ['nullable', 'numeric', 'min:0'],
            'bs_price' => ['nullable', 'numeric', 'min:0'],
            'quantity' => ['nullable', 'numeric', 'min:0'],
            'unit_price' => ['nullable', 'numeric', 'min:0'],
            'amount' => ['required', 'numeric', 'min:1'],
            'payment_method' => ['required', 'string', 'in:Tunai,Kredit'],
            'description' => ['nullable', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'date.required' => 'Tanggal pemasukan wajib diisi.',
            'date.date' => 'Format tanggal pemasukan tidak valid.',
            'customer_name.required_if' => 'Nama pelanggan wajib diisi untuk penjualan kredit/tempo.',
            'customer_name.max' => 'Nama pelanggan maksimal 255 karakter.',
            'amount.required' => 'Nominal pemasukan wajib diisi.',
            'amount.numeric' => 'Nominal pemasukan harus berupa angka.',
            'amount.min' => 'Nominal pemasukan minimal Rp1.',
            'payment_method.required' => 'Metode pembayaran wajib dipilih (Tunai atau Kredit).',
            'payment_method.in' => 'Metode pembayaran harus Tunai atau Kredit.',
        ];
    }
}
