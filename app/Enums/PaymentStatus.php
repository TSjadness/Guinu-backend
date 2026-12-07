<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Approved = 'approved';
    case Refused = 'refused';
    case Expired = 'expired';
    case Canceled = 'canceled';
    case Refunded = 'refunded';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pendente',
            self::Processing => 'Em processamento',
            self::Approved => 'Aprovado',
            self::Refused => 'Recusado',
            self::Expired => 'Expirado',
            self::Canceled => 'Cancelado',
            self::Refunded => 'Estornado',
        };
    }

    public function isFinal(): bool
    {
        return match ($this) {
            self::Approved, self::Refused, self::Expired, self::Refunded => true,
            default => false,
        };
    }
}
