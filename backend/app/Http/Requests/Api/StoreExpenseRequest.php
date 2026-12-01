<?php

namespace App\Http\Requests\Api;

use App\Models\ExpenseCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreExpenseRequest extends FormRequest
{
    private const DEFAULT_CATEGORIES = [
        'BBM Becak',
        'Servis Kendaraan',
        'Penggantian Oli',
        'Perbaikan Ban',
        'Pembelian Pasokan Air',
        'Lainnya',
    ];

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $validCategories = ExpenseCategory::pluck('name')->toArray();
        if (empty($validCategories)) {
            $validCategories = self::DEFAULT_CATEGORIES;
        }

        return [
            'date' => ['required', 'date'],
            'category' => ['required', 'string', Rule::in($validCategories)],
            'amount' => ['required', 'numeric', 'min:1'],
            'description' => ['nullable', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'date.required' => 'Tanggal pengeluaran wajib diisi.',
            'date.date' => 'Format tanggal pengeluaran tidak valid.',
            'category.required' => 'Kategori pengeluaran operasional wajib dipilih.',
            'category.in' => 'Kategori pengeluaran yang dipilih tidak valid.',
            'amount.required' => 'Nominal pengeluaran wajib diisi.',
            'amount.numeric' => 'Nominal pengeluaran harus berupa angka.',
            'amount.min' => 'Nominal pengeluaran minimal Rp1.',
        ];
    }
}
