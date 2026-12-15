<?php

namespace Tests\Feature\Admin;

use App\Models\Expense;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinanceTest extends TestCase
{
    use RefreshDatabase;

    private function adminToken(): string
    {
        return User::factory()->admin()->create()->createToken('api')->plainTextToken;
    }

    public function test_finance_overview_reflects_approved_payment(): void
    {
        $order = Order::factory()->paid()->create(['channel' => 'retail']);
        Payment::factory()->approved()->create([
            'order_id' => $order->id,
            'amount_cents' => 20000,
            'fee_cents' => 500,
        ]);

        $this->withToken($this->adminToken())->getJson('/api/v1/admin/finance?range=30')
            ->assertOk()
            ->assertJsonPath('data.kpis.grossCents.value', 20000)
            ->assertJsonPath('data.kpis.feesCents.value', 500)
            ->assertJsonPath('data.kpis.netRevenueCents.value', 20000)
            ->assertJsonPath('data.paidOrders', 1)
            ->assertJsonPath('data.byChannel.retail', 20000)
            ->assertJsonPath('data.byMethod.0.grossCents', 20000)
            ->assertJsonPath('data.byMethod.0.count', 1);
    }

    public function test_refund_reduces_net_revenue(): void
    {
        $order = Order::factory()->paid()->create();
        Payment::factory()->approved()->create([
            'order_id' => $order->id,
            'amount_cents' => 20000,
            'fee_cents' => 0,
            'status' => 'refunded',
            'refunded_at' => now(),
            'refunded_cents' => 5000,
        ]);

        $res = $this->withToken($this->adminToken())->getJson('/api/v1/admin/finance?range=30')
            ->assertOk()
            ->assertJsonPath('data.kpis.refundsCents.value', 5000)
            ->assertJsonPath('data.kpis.netRevenueCents.value', 15000);

        $kinds = collect($res->json('data.ledger'))->pluck('kind');
        $this->assertTrue($kinds->contains('refund'));
    }

    public function test_expense_counts_in_kpi_and_ledger(): void
    {
        Expense::factory()->create([
            'description' => 'Anúncios',
            'category' => 'Marketing',
            'amount_cents' => 3000,
            'date' => now()->toDateString(),
        ]);

        $res = $this->withToken($this->adminToken())->getJson('/api/v1/admin/finance?range=30')
            ->assertOk()
            ->assertJsonPath('data.kpis.expensesCents.value', 3000)
            ->assertJsonPath('data.byCategory.0.category', 'Marketing')
            ->assertJsonPath('data.byCategory.0.amountCents', 3000);

        $expenseEntry = collect($res->json('data.ledger'))->firstWhere('kind', 'expense');
        $this->assertNotNull($expenseEntry);
        $this->assertSame(-3000, $expenseEntry['amountCents']);
    }

    public function test_expenses_crud(): void
    {
        $token = $this->adminToken();

        $id = $this->withToken($token)->postJson('/api/v1/admin/expenses', [
            'description' => 'Embalagens',
            'category' => 'Embalagens',
            'amountCents' => 4500,
            'date' => now()->toDateString(),
        ])->assertCreated()->json('data.id');

        $this->withToken($token)->getJson('/api/v1/admin/expenses')
            ->assertOk()
            ->assertJsonPath('data.0.amountCents', 4500);

        $this->withToken($token)->putJson("/api/v1/admin/expenses/{$id}", ['amountCents' => 5000])
            ->assertOk()
            ->assertJsonPath('data.amountCents', 5000);

        $this->withToken($token)->deleteJson("/api/v1/admin/expenses/{$id}")->assertNoContent();
        $this->assertDatabaseMissing('expenses', ['id' => $id]);
    }

    public function test_requires_finance_permission(): void
    {
        $token = User::factory()->staff()->create(['permissions' => []])->createToken('api')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/admin/finance')->assertForbidden();
    }
}
