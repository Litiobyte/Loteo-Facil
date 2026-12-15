<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

class ChileanNumber
{
    public static function format(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $value = (string) $value;
        if (! preg_match('/^(-?)(\d+)(?:\.(\d+))?$/D', $value, $parts)) {
            return $value;
        }

        $integer = preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $parts[2]);
        $fraction = rtrim($parts[3] ?? '', '0');

        return $parts[1].$integer.($fraction !== '' ? ','.$fraction : '');
    }

    /**
     * Formatea una superficie expresada en m² como hectáreas (máximo 4 decimales, sin ceros finales).
     *
     * Ejemplo: 5000 m² → "0,5 ha".
     */
    public static function formatHectares(mixed $squareMeters): ?string
    {
        if ($squareMeters === null || $squareMeters === '') {
            return null;
        }

        $hectares = (string) BigDecimal::of((string) $squareMeters)->dividedBy(10000, 4, RoundingMode::HalfUp);

        return self::format($hectares).' ha';
    }

    public static function normalize(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $value = (string) $value;
        if (! preg_match('/^-?(?:\d+|\d{1,3}(?:\.\d{3})+)(?:,\d+)?$/D', $value)) {
            return $value;
        }

        return str_replace(['.', ','], ['', '.'], $value);
    }
}
