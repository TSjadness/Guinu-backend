<?php

namespace App\Enums;

enum ReturnType: string
{
    case Cancellation = 'cancellation';
    case Return = 'return';
    case Exchange = 'exchange';

    public function label(): string
    {
        return match ($this) {
            self::Cancellation => 'Cancelamento',
            self::Return => 'Devolução',
            self::Exchange => 'Troca',
        };
    }
}
