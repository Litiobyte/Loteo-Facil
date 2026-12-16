<?php

namespace App\Filament\Components;

use Illuminate\Support\Carbon;

/**
 * Resolución server-side de atajos (single) y presets (rango) para los
 * componentes EnhancedDatePicker y EnhancedDateRangePicker. Determinista y
 * testeable: el motor JS solo recibe fechas ya resueltas en formato Y-m-d.
 */
class DateShortcuts
{
    public const PAYMENT_DATE = ['today', 'yesterday', '7_days_ago'];

    public const EXPENSE_DATE = ['today', 'yesterday', 'start_of_month'];

    public const DISBURSEMENT_DATE = ['today', 'yesterday', 'start_of_month'];

    public const DUE_DATE = ['today', 'in_15_days', 'in_30_days', 'end_of_month'];

    public const FINANCIAL_REPORTS = ['this_month', 'this_quarter', 'this_year'];

    public const DASHBOARD_FILTERS = ['last_30_days', 'last_12_months', 'last_24_months'];

    public const TRANSACTION_HISTORY = ['this_month', 'previous_month', 'custom'];

    public const ACCOUNT_STATEMENTS = ['this_month', 'this_quarter', 'this_year'];

    /**
     * Resuelve un atajo de fecha única a 'Y-m-d'.
     */
    public static function single(string $shortcut, ?Carbon $now = null): ?string
    {
        $now ??= Carbon::today();

        $date = match ($shortcut) {
            'today' => $now->copy(),
            'yesterday' => $now->copy()->subDay(),
            'tomorrow' => $now->copy()->addDay(),
            '7_days_ago' => $now->copy()->subDays(7),
            'in_15_days' => $now->copy()->addDays(15),
            'in_30_days' => $now->copy()->addDays(30),
            'start_of_month' => $now->copy()->startOfMonth(),
            'end_of_month' => $now->copy()->endOfMonth(),
            'end_of_previous_month' => $now->copy()->subMonthNoOverflow()->endOfMonth(),
            default => null,
        };

        return $date?->toDateString();
    }

    /**
     * Resuelve un preset de rango a ['from' => ?'Y-m-d', 'to' => ?'Y-m-d'].
     * 'custom' se resuelve con extremos nulos (el usuario define el rango).
     */
    public static function range(string $preset, ?Carbon $now = null): array
    {
        $now ??= Carbon::today();

        $from = null;
        $to = null;

        switch ($preset) {
            case 'today':
                $from = $to = $now->copy();
                break;
            case 'yesterday':
                $from = $to = $now->copy()->subDay();
                break;
            case 'last_7_days':
                $from = $now->copy()->subDays(6);
                $to = $now->copy();
                break;
            case 'last_30_days':
                $from = $now->copy()->subDays(29);
                $to = $now->copy();
                break;
            case 'last_90_days':
                $from = $now->copy()->subDays(89);
                $to = $now->copy();
                break;
            case 'this_month':
                $from = $now->copy()->startOfMonth();
                $to = $now->copy()->endOfMonth();
                break;
            case 'previous_month':
                $from = $now->copy()->subMonthNoOverflow()->startOfMonth();
                $to = $now->copy()->subMonthNoOverflow()->endOfMonth();
                break;
            case 'this_quarter':
                $from = $now->copy()->startOfQuarter();
                $to = $now->copy()->endOfQuarter();
                break;
            case 'previous_quarter':
                $previous = $now->copy()->subQuarter();
                $from = $previous->startOfQuarter();
                $to = $previous->endOfQuarter();
                break;
            case 'this_year':
                $from = $now->copy()->startOfYear();
                $to = $now->copy()->endOfYear();
                break;
            case 'previous_year':
                $from = $now->copy()->subYear()->startOfYear();
                $to = $now->copy()->subYear()->endOfYear();
                break;
            case 'last_12_months':
                $from = $now->copy()->subMonthsNoOverflow(11)->startOfMonth();
                $to = $now->copy()->endOfMonth();
                break;
            case 'last_24_months':
                $from = $now->copy()->subMonthsNoOverflow(23)->startOfMonth();
                $to = $now->copy()->endOfMonth();
                break;
            case 'custom':
            default:
                break;
        }

        return [
            'from' => $from?->toDateString(),
            'to' => $to?->toDateString(),
        ];
    }

    /**
     * Normaliza una configuración de atajos de instancia a la lista de nombres
     * conocida. Acepta strings ('today') o pares ['label' => ..., 'value' => ...].
     *
     * @param  array<mixed>  $shortcuts
     * @return list<array{label: string, value: ?string}>
     */
    public static function resolveSingle(array $shortcuts): array
    {
        $resolved = [];

        foreach ($shortcuts as $shortcut) {
            if (is_string($shortcut)) {
                $label = __("datepickers.{$shortcut}");

                $resolved[] = [
                    'label' => $label,
                    'value' => static::single($shortcut),
                ];

                continue;
            }

            if (is_array($shortcut)) {
                $value = $shortcut['value'] ?? null;

                if (is_string($value) && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                    $value = static::single($value);
                }

                $resolved[] = [
                    'label' => (string) ($shortcut['label'] ?? ''),
                    'value' => $value,
                ];
            }
        }

        return $resolved;
    }

    /**
     * Igual que resolveSingle pero para presets de rango.
     *
     * @param  array<mixed>  $presets
     * @return list<array{label: string, from: ?string, to: ?string}>
     */
    public static function resolveRange(array $presets): array
    {
        $resolved = [];

        foreach ($presets as $preset) {
            if (is_string($preset)) {
                $dates = static::range($preset);

                $resolved[] = [
                    'label' => __("datepickers.{$preset}"),
                    'from' => $dates['from'],
                    'to' => $dates['to'],
                ];

                continue;
            }

            if (is_array($preset)) {
                $from = $preset['from'] ?? null;
                $to = $preset['to'] ?? null;

                if (is_string($from) && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
                    $from = static::range($from)['from'];
                }

                if (is_string($to) && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
                    $to = static::range($to)['to'];
                }

                $resolved[] = [
                    'label' => (string) ($preset['label'] ?? ''),
                    'from' => $from,
                    'to' => $to,
                ];
            }
        }

        return $resolved;
    }
}
