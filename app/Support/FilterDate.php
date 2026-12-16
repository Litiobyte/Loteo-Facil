<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Normaliza los valores de un rango de fechas que provienen de los
 * DatePickers de Filament. En Filament 5 el estado se deshidrata como
 * "Y-m-d H:i:s" (medianoche local); comparar una columna de fecha contra
 * ese string excluye el día del límite. Este helper reduce cada límite a
 * "Y-m-d" y devuelve null si el valor está vacío o es inválido.
 */
class FilterDate
{
    public static function normalise(mixed $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        try {
            return Carbon::parse((string) $value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
