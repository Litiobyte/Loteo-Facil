<?php

namespace App\Domain\Collections\Enums;

enum CollectionConfirmationStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Rejected = 'rejected';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pending => 'Por confirmar',
            self::Confirmed => 'Confirmado',
            self::Rejected => 'Rechazado',
        };
    }
}
