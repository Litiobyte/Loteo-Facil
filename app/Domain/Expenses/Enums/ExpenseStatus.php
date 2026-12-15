<?php

namespace App\Domain\Expenses\Enums;

enum ExpenseStatus: string
{
    case Registered = 'registered';
    case Distributed = 'distributed';
    case Paid = 'paid';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return match ($this) {
            self::Registered => 'Registrado',
            self::Distributed => 'Distribuido',
            self::Paid => 'Pagado',
            self::Cancelled => 'Cancelado',
        };
    }
}
