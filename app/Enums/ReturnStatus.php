<?php

namespace App\Enums;

enum ReturnStatus: string
{
    case Requested = 'requested';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Received = 'received';
    case Completed = 'completed';

    public function label(): string
    {
        return match ($this) {
            self::Requested => 'Em análise',
            self::Approved => 'Aprovada',
            self::Rejected => 'Recusada',
            self::Received => 'Produto recebido',
            self::Completed => 'Concluída',
        };
    }
}
