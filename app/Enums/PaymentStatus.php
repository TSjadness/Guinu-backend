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

    /**
     * Mapeia um status da API do Mercado Pago para o status interno.
     *
     * Estados MP: approved, pending, in_process, rejected, cancelled,
     * refunded, charged_back, in_mediation, authorized.
     */
    public static function fromMercadoPago(string $mpStatus): self
    {
        return match ($mpStatus) {
            'approved', 'authorized' => self::Approved,
            'in_process', 'in_mediation' => self::Processing,
            'rejected' => self::Refused,
            'cancelled', 'charged_back' => self::Canceled,
            'refunded' => self::Refunded,
            default => self::Pending,
        };
    }
}
