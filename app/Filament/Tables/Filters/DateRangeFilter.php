<?php

namespace App\Filament\Tables\Filters;

use App\Filament\Components\EnhancedDateRangePicker;
use Closure;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\Indicator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Filtro de tabla por rango de fechas basado en EnhancedDateRangePicker.
 *
 * Mantiene el nombre del filtro y normaliza el estado legacy persistido
 * (['from', 'until'] o ['from', 'to'] plano) hacia ['range' => ['from', 'to']],
 * por lo que los filtros guardados por los usuarios siguen funcionando.
 */
class DateRangeFilter extends Filter
{
    protected string|Closure|null $column = null;

    /**
     * @var array<string | array{label: string, from: ?string, to: ?string}> | Closure
     */
    protected array|Closure $presets = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->form([
            EnhancedDateRangePicker::make('range')
                ->label(function (): string {
                    return (string) $this->getLabel();
                })
                ->presets(function () {
                    return $this->evaluate($this->presets);
                })
                ->live(false),
        ]);

        $this->modifyQueryUsing(function (Builder $query, array $data): Builder {
            $range = $this->normalizeRange($data);

            if ($range === null) {
                return $query;
            }

            [$from, $to] = $range;
            $column = $this->getColumn();

            if ($column === null) {
                return $query;
            }

            // whereDate mantiene los límites inclusivos aunque la columna sea
            // datetime y el motor compare como texto (SQLite).
            return $query
                ->when(filled($from), fn (Builder $query): Builder => $query->whereDate($column, '>=', $from))
                ->when(filled($to), fn (Builder $query): Builder => $query->whereDate($column, '<=', $to));
        });

        $this->indicateUsing(function (array $data): array {
            $range = $this->normalizeRange($data);

            if ($range === null) {
                return [];
            }

            [$from, $to] = $range;

            if (filled($from) && filled($to)) {
                return [Indicator::make("{$from} — {$to}")->removeField('range')];
            }

            if (filled($from)) {
                return [Indicator::make(__('datepickers.start_date').": {$from}")->removeField('range')];
            }

            if (filled($to)) {
                return [Indicator::make(__('datepickers.end_date').": {$to}")->removeField('range')];
            }

            return [];
        });
    }

    /**
     * Columna de fecha sobre la que se aplica el rango.
     */
    public function column(string|Closure|null $column): static
    {
        $this->column = $column;

        return $this;
    }

    public function getColumn(): ?string
    {
        $column = $this->evaluate($this->column);

        return filled($column) ? (string) $column : null;
    }

    /**
     * @param  array<string | array{label: string, from: ?string, to: ?string}> | Closure  $presets
     */
    public function presets(array|Closure $presets): static
    {
        $this->presets = $presets;

        return $this;
    }

    /**
     * Extrae el rango del estado del filtro, aceptando el formato nuevo
     * (['range' => [...]]) y los formatos legacy persistidos.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: ?string, 1: ?string} | null
     */
    private function normalizeRange(array $data): ?array
    {
        $candidates = [
            $data['range'] ?? null,
            [
                'from' => $data['from'] ?? null,
                'to' => $data['until'] ?? $data['to'] ?? null,
            ],
        ];

        foreach ($candidates as $candidate) {
            if (! is_array($candidate)) {
                continue;
            }

            $from = $this->normalizeDate($candidate['from'] ?? null);
            $to = $this->normalizeDate($candidate['to'] ?? $candidate['until'] ?? null);

            if (blank($from) && blank($to)) {
                continue;
            }

            return [$from, $to];
        }

        return null;
    }

    /**
     * Acepta 'Y-m-d' y variantes con hora (estado legacy de los pickers de
     * Filament); devuelve null si el valor está vacío o es inválido.
     */
    private function normalizeDate(mixed $value): ?string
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
