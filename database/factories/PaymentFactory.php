<?php

namespace Database\Factories;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'method' => PaymentMethod::Pix->value,
            'status' => PaymentStatus::Pending->value,
            'amount_cents' => fake()->numberBetween(5000, 50000),
            'installments' => 1,
            'fee_cents' => 0,
            'pix_code' => 'GUINU-DEMO-PIX-TEST-SEM-VALOR',
            'pix_expires_at' => now()->addMinutes(30),
            'idempotency_key' => 'pay:'.Str::uuid(),
        ];
    }

    public function approved(): static
    {
        return $this->state(fn () => [
            'status' => PaymentStatus::Approved->value,
            'approved_at' => now(),
        ]);
    }

    public function card(?string $last4 = '1234'): static
    {
        return $this->state(fn () => [
            'method' => PaymentMethod::CreditCard->value,
            'pix_code' => null,
            'pix_expires_at' => null,
            'card_brand' => 'visa',
            'card_last4' => $last4,
            'card_holder_name' => 'Test User',
        ]);
    }
}
