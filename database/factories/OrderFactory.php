<?php

namespace Database\Factories;

use App\Enums\Channel;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\ShippingMethod;
use App\Models\Customer;
use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    public function definition(): array
    {
        $customer = Customer::factory()->make();

        return [
            'number' => strtoupper(fake()->unique()->bothify('GN-######')),
            'channel' => Channel::Retail->value,
            'status' => OrderStatus::AwaitingPayment->value,
            'customer_name' => $customer->name,
            'customer_email' => $customer->email,
            'customer_cpf' => null,
            'customer_phone' => $customer->phone,
            'ship_recipient' => $customer->name,
            'ship_zip_code' => fake()->numerify('########'),
            'ship_street' => fake()->streetName(),
            'ship_number' => (string) fake()->buildingNumber(),
            'ship_district' => fake()->word(),
            'ship_city' => fake()->city(),
            'ship_state' => fake()->randomElement(['SP', 'RJ', 'MG', 'RS', 'PR']),
            'subtotal_cents' => 9900,
            'discount_cents' => 0,
            'payment_discount_cents' => 0,
            'shipping_cents' => 1500,
            'interest_cents' => 0,
            'total_cents' => 11400,
            'shipping_method' => ShippingMethod::Pac->value,
            'shipping_deadline_days' => 7,
            'payment_method' => PaymentMethod::Pix->value,
            'installments' => 1,
            'idempotency_key' => Str::uuid()->toString(),
            'is_test' => false,
            'is_exchange_replacement' => false,
        ];
    }

    public function forCustomer(Customer $customer): static
    {
        return $this->state(fn () => [
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
            'customer_email' => $customer->email,
            'customer_phone' => $customer->phone,
        ]);
    }

    public function paid(): static
    {
        return $this->state(fn () => [
            'status' => OrderStatus::PaymentApproved->value,
            'paid_at' => now(),
        ]);
    }

    public function canceled(): static
    {
        return $this->state(fn () => [
            'status' => OrderStatus::Canceled->value,
            'canceled_at' => now(),
            'cancel_reason' => 'Teste',
        ]);
    }
}
