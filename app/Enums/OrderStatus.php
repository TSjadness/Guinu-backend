<?php

namespace App\Enums;

enum OrderStatus: string
{
    case AwaitingPayment = 'awaiting_payment';
    case PaymentApproved = 'payment_approved';
    case InPreparation = 'in_preparation';
    case ReadyToShip = 'ready_to_ship';
    case Shipped = 'shipped';
    case Delivered = 'delivered';
    case Canceled = 'canceled';
    case Returned = 'returned';

    public function label(): string
    {
        return match ($this) {
            self::AwaitingPayment => 'Aguardando pagamento',
            self::PaymentApproved => 'Pagamento aprovado',
            self::InPreparation => 'Em preparação',
            self::ReadyToShip => 'Pronto para envio',
            self::Shipped => 'Enviado',
            self::Delivered => 'Entregue',
            self::Canceled => 'Cancelado',
            self::Returned => 'Devolvido',
        };
    }

    /** @return array<OrderStatus> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::AwaitingPayment => [self::PaymentApproved, self::Canceled],
            self::PaymentApproved => [self::InPreparation, self::Canceled],
            self::InPreparation => [self::ReadyToShip, self::PaymentApproved],
            self::ReadyToShip => [self::Shipped, self::InPreparation],
            self::Shipped => [self::Delivered, self::Returned],
            self::Delivered => [self::Returned],
            self::Canceled, self::Returned => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedTransitions(), strict: true);
    }

    public function isFinal(): bool
    {
        return match ($this) {
            self::Canceled, self::Returned => true,
            default => false,
        };
    }
}
