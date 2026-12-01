<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class CheckDuplicateIncomeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'min:0'],
            'customer_name' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'date.required' => 'Tanggal transaksi wajib diisi untuk pemeriksaan duplikasi.',
            'date.date' => 'Format tanggal transaksi tidak valid.',
            'amount.required' => 'Nominal transaksi wajib diisi untuk pemeriksaan duplikasi.',
            'amount.numeric' => 'Nominal transaksi harus berupa angka.',
            'amount.min' => 'Nominal transaksi tidak boleh bernilai negatif.',
        ];
    }
}
