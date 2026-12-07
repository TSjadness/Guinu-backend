<?php

namespace Tests\Unit;

use App\Enums\OrderStatus;
use App\Exceptions\DomainException;
use PHPUnit\Framework\TestCase;

class DomainExceptionTest extends TestCase
{
    public function test_http_status_mapping(): void
    {
        $this->assertSame(422, DomainException::validation('err')->httpStatus());
        $this->assertSame(401, DomainException::unauthenticated()->httpStatus());
        $this->assertSame(403, DomainException::forbidden('no')->httpStatus());
        $this->assertSame(404, DomainException::notFound()->httpStatus());
        $this->assertSame(409, DomainException::conflict('dup')->httpStatus());
        $this->assertSame(409, DomainException::invalidTransition('a', 'b')->httpStatus());
        $this->assertSame(409, DomainException::outOfStock('no stock')->httpStatus());
        $this->assertSame(422, DomainException::businessRule('rule')->httpStatus());
        $this->assertSame(403, DomainException::readOnly()->httpStatus());
        $this->assertSame(501, DomainException::notImplemented()->httpStatus());
    }

    public function test_to_array_basic(): void
    {
        $e = DomainException::notFound('Produto não encontrado.');
        $arr = $e->toArray();

        $this->assertSame('NOT_FOUND', $arr['code']);
        $this->assertSame('Produto não encontrado.', $arr['message']);
        $this->assertArrayNotHasKey('errors', $arr);
        $this->assertArrayNotHasKey('details', $arr);
    }

    public function test_to_array_with_field_errors(): void
    {
        $e = DomainException::validation('Dados inválidos.', [
            'email' => 'Informe um e-mail válido.',
            'customer.cpf' => 'CPF inválido.',
        ]);
        $arr = $e->toArray();

        $this->assertSame('VALIDATION', $arr['code']); // from toArray()
        $this->assertSame(['Informe um e-mail válido.'], $arr['errors']['email']);
        $this->assertSame('Informe um e-mail válido.', $arr['details']['fieldErrors']['email']);
        $this->assertSame('CPF inválido.', $arr['details']['fieldErrors']['customer.cpf']);
    }

    public function test_invalid_transition_message(): void
    {
        $e = DomainException::invalidTransition('awaiting_payment', 'shipped');

        $this->assertStringContainsString('awaiting_payment', $e->getMessage());
        $this->assertStringContainsString('shipped', $e->getMessage());
    }

    public function test_order_status_can_transition_to(): void
    {
        $status = OrderStatus::AwaitingPayment;

        $this->assertTrue($status->canTransitionTo(OrderStatus::PaymentApproved));
        $this->assertTrue($status->canTransitionTo(OrderStatus::Canceled));
        $this->assertFalse($status->canTransitionTo(OrderStatus::Shipped));
        $this->assertFalse($status->canTransitionTo(OrderStatus::Delivered));
    }
}
