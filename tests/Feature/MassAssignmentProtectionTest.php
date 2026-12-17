<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Tests\TestCase;

/**
 * Garante que colunas sensíveis (escalonamento de privilégio, ownership e valores
 * financeiros) não são atribuíveis em massa via fill()/create() — defesa contra
 * um futuro Model::create($request->all()) (B1 da auditoria). Caminhos legítimos
 * continuam gravando essas colunas via forceFill()/forceCreate() e atribuição direta.
 */
class MassAssignmentProtectionTest extends TestCase
{
    public function test_user_privilege_columns_are_not_mass_assignable(): void
    {
        $user = (new User)->fill([
            'name' => 'Intruso',
            'role' => 'admin',
            'permissions' => ['orders' => ['view', 'edit', 'delete']],
            'status' => 'active',
            'is_demo' => true,
        ]);

        $this->assertSame('Intruso', $user->name);
        $this->assertNull($user->role);
        $this->assertNull($user->permissions);
        $this->assertNull($user->status);
        $this->assertNull($user->is_demo);
    }

    public function test_customer_integrity_columns_are_not_mass_assignable(): void
    {
        $customer = (new Customer)->fill([
            'name' => 'Fulano',
            'type' => 'wholesale',
            'status' => 'active',
            'stats_total_spent_cents' => 999_999,
            'anonymized_at' => now(),
        ]);

        $this->assertSame('Fulano', $customer->name);
        $this->assertNull($customer->type);
        $this->assertNull($customer->status);
        $this->assertNull($customer->stats_total_spent_cents);
        $this->assertNull($customer->anonymized_at);
    }

    public function test_order_financial_columns_are_not_mass_assignable(): void
    {
        $order = (new Order)->fill([
            'customer_name' => 'Fulano',
            'customer_id' => 'spoofed-owner',
            'status' => 'payment_approved',
            'total_cents' => 1,
            'subtotal_cents' => 1,
            'paid_at' => now(),
        ]);

        $this->assertSame('Fulano', $order->customer_name);
        $this->assertNull($order->customer_id);
        $this->assertNull($order->status);
        $this->assertNull($order->total_cents);
        $this->assertNull($order->subtotal_cents);
        $this->assertNull($order->paid_at);
    }

    public function test_payment_financial_columns_are_not_mass_assignable(): void
    {
        $payment = (new Payment)->fill([
            'card_last4' => '4242',
            'order_id' => 'spoofed-order',
            'status' => 'approved',
            'amount_cents' => 1,
            'approved_at' => now(),
            'gateway_id' => 'spoofed',
        ]);

        $this->assertSame('4242', $payment->card_last4);
        $this->assertNull($payment->order_id);
        $this->assertNull($payment->status);
        $this->assertNull($payment->amount_cents);
        $this->assertNull($payment->approved_at);
        $this->assertNull($payment->gateway_id);
    }
}
