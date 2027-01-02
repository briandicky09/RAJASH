<?php

namespace Tests\Feature;

use App\Models\Income;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class IncomeSearchEscapeTest extends TestCase
{
    use RefreshDatabase;

    public function test_income_search_and_duplicate_check_escape_like_wildcards(): void
    {
        $user = User::factory()->create(['username' => 'tester_income_like']);
        Sanctum::actingAs($user);

        Income::create([
            'id' => 'OR-9001',
            'date' => '2026-12-30',
            'customer_name' => 'Depot 50%_Asli',
            'raw_customer_name' => 'Depot 50%_Asli',
            'water_type' => 'Air RO',
            'ro_quantity' => 5,
            'bs_quantity' => 0,
            'ro_price' => 5000,
            'bs_price' => 0,
            'quantity' => 5,
            'unit_price' => 5000,
            'amount' => 25000,
            'payment_method' => 'Tunai',
            'status' => 'Lunas',
            'description' => 'Transaksi literal wildcard',
            'data_source' => 'application',
        ]);

        Income::create([
            'id' => 'OR-9002',
            'date' => '2026-12-30',
            'customer_name' => 'Depot Reguler Biasa',
            'raw_customer_name' => 'Depot Reguler Biasa',
            'water_type' => 'Air RO',
            'ro_quantity' => 5,
            'bs_quantity' => 0,
            'ro_price' => 5000,
            'bs_price' => 0,
            'quantity' => 5,
            'unit_price' => 5000,
            'amount' => 25000,
            'payment_method' => 'Tunai',
            'status' => 'Lunas',
            'description' => 'Transaksi normal',
            'data_source' => 'application',
        ]);

        $this->getJson('/api/v1/incomes?search='.urlencode('50%_'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', 'OR-9001');

        $this->getJson('/api/v1/incomes?search='.urlencode('%%%%'))
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->postJson('/api/v1/incomes/check-duplicate', [
            'date' => '2026-12-30',
            'customer_name' => '%%%%',
            'amount' => 25000,
        ])
            ->assertOk()
            ->assertJsonPath('data.isDuplicate', false)
            ->assertJsonCount(0, 'data.matches');

        $this->postJson('/api/v1/incomes/check-duplicate', [
            'date' => '2026-12-30',
            'customer_name' => '50%_',
            'amount' => 25000,
        ])
            ->assertOk()
            ->assertJsonPath('data.isDuplicate', true)
            ->assertJsonCount(1, 'data.matches');
    }
}
