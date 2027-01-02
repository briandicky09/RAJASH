<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Receivable;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiSecurityAndReceivablesTest extends TestCase
{
    use RefreshDatabase;

    public function test_protected_endpoints_reject_unauthenticated_requests(): void
    {
        $this->getJson('/api/v1/expenses')->assertUnauthorized();
        $this->getJson('/api/v1/receivables')->assertUnauthorized();
        $this->postJson('/api/v1/receivables/RCV-1/payments', [
            'payment_date' => '2026-12-30',
            'amount' => 10000,
        ])->assertUnauthorized();
    }

    public function test_expense_and_receivable_search_escapes_like_wildcards(): void
    {
        $user = User::factory()->create(['username' => 'tester_like']);
        Sanctum::actingAs($user);

        Expense::create([
            'id' => 'EXP-LIT-1',
            'date' => '2026-12-30',
            'category' => 'Operasional',
            'raw_jenis' => 'Operasional',
            'amount' => 50000,
            'description' => 'Diskon 50%_literal',
            'data_source' => 'application',
        ]);
        Expense::create([
            'id' => 'EXP-OTHER-2',
            'date' => '2026-12-30',
            'category' => 'Listrik',
            'raw_jenis' => 'Listrik',
            'amount' => 75000,
            'description' => 'Tagihan rutin bulan Desember',
            'data_source' => 'application',
        ]);

        $this->getJson('/api/v1/expenses?search='.urlencode('50%_'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', 'EXP-LIT-1');

        $this->getJson('/api/v1/expenses?search='.urlencode('%%%%'))
            ->assertOk()
            ->assertJsonCount(0, 'data');

        Receivable::create([
            'id' => 'RCV-LIT-1',
            'customer_name' => 'Toko 100%_Asli',
            'transaction_date' => '2026-12-30',
            'date' => '2026-12-30',
            'total_amount' => 100000,
            'paid_amount' => 0,
            'remaining_amount' => 100000,
            'status' => 'Belum Lunas',
            'description' => 'Piutang uji literal',
            'data_source' => 'application',
        ]);

        $this->getJson('/api/v1/receivables?search='.urlencode('100%_'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', 'RCV-LIT-1');

        $this->getJson('/api/v1/receivables?search='.urlencode('%%%%'))
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_receivable_payment_rejects_overpayment_with_422_and_accepts_partial_payment(): void
    {
        $user = User::factory()->create(['username' => 'tester_pay']);
        Sanctum::actingAs($user);

        Receivable::create([
            'id' => 'RCV-PAY-1',
            'customer_name' => 'CV Sumber Air',
            'transaction_date' => '2026-12-30',
            'date' => '2026-12-30',
            'total_amount' => 100000,
            'paid_amount' => 0,
            'remaining_amount' => 100000,
            'status' => 'Belum Lunas',
            'data_source' => 'application',
        ]);

        $this->postJson('/api/v1/receivables/RCV-PAY-1/payments', [
            'payment_date' => '2026-12-30',
            'amount' => 120000,
        ])->assertStatus(422);

        $this->postJson('/api/v1/receivables/RCV-PAY-1/payments', [
            'payment_date' => '2026-12-30',
            'amount' => 40000,
            'note' => 'Cicilan pertama',
        ])->assertCreated()
            ->assertJsonPath('data.paid_amount', 40000)
            ->assertJsonPath('data.remaining_amount', 60000)
            ->assertJsonPath('data.status', 'Belum Lunas');

        $this->postJson('/api/v1/receivables/RCV-PAY-1/payments', [
            'payment_date' => '2026-12-30',
            'amount' => 60000,
            'note' => 'Pelunasan',
        ])->assertCreated()
            ->assertJsonPath('data.remaining_amount', 0)
            ->assertJsonPath('data.status', 'Lunas');
    }
}
