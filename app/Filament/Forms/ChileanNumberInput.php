<?php

namespace App\Filament\Forms;

use App\Support\ChileanNumber;
use App\Support\ChileanNumberStateCast;
use Filament\Forms\Components\TextInput;
use Illuminate\Database\Eloquent\Model;

class ChileanNumberInput extends TextInput
{
    protected bool $isSurface = false;

    protected bool $allowsDecimalAmount = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->inputMode('decimal')
            ->prefix('$')
            ->stateCast(new ChileanNumberStateCast)
            ->mutateStateForValidationUsing(fn (mixed $state): ?string => $state === null || $state === '' || preg_match($this->inputPattern(), (string) $state)
                ? ChileanNumber::normalize($state)
                : 'Formato inválido')
            ->extraInputAttributes(fn (): array => $this->preservesHistoricalAmount()
                ? []
                : static::editorAttributes($this->isSurface ? 4 : ($this->allowsDecimalAmount ? 2 : 0)))
            ->readOnly(fn (): bool => $this->preservesHistoricalAmount())
            ->hint(fn (): ?string => $this->preservesHistoricalAmount() ? 'Importe histórico: solo lectura.' : null)
            ->dehydrateStateUsing(fn (mixed $state): mixed => $this->preservesHistoricalAmount()
                ? $this->getRecord()->getAttribute($this->getName())
                : $state)
            ->rules(fn (): array => $this->preservesHistoricalAmount()
                ? ['numeric']
                : ($this->isSurface
                    ? ['regex:/^-?\d+(?:\.\d{1,4})?$/D', 'numeric']
                    : ($this->allowsDecimalAmount
                        ? ['regex:/^-?\d+(?:\.\d{1,2})?$/D', 'numeric']
                        : ['regex:/^-?\d+$/D', 'numeric'])))
            ->validationMessages(['regex' => 'Ingrese un monto entero, sin decimales.']);
    }

    public function surface(): static
    {
        $this->isSurface = true;

        return $this
            ->prefix(null)
            ->validationMessages(['regex' => 'Ingrese una superficie válida, con hasta 4 decimales.']);
    }

    public function decimalAmount(): static
    {
        $this->allowsDecimalAmount = true;

        return $this
            ->validationMessages(['regex' => 'Ingrese un monto válido, con hasta 2 decimales.']);
    }

    /**
     * Shared with Alpine-only editors whose rows do not belong to a Filament schema.
     *
     * @return array<string, string>
     */
    public static function editorAttributes(int $decimalPlaces = 0): array
    {
        return [
            'x-init' => "window.ChileanNumberInput.mount(\$el, {$decimalPlaces})",
            'inputmode' => $decimalPlaces === 0 ? 'numeric' : 'decimal',
        ];
    }

    protected function inputPattern(): string
    {
        if ($this->preservesHistoricalAmount()) {
            return '/^-?(?:\d+|\d{1,3}(?:\.\d{3})+)(?:,\d+)?$/D';
        }

        $precision = $this->isSurface ? 4 : ($this->allowsDecimalAmount ? 2 : 0);

        return '/^-?(?:\d+|\d{1,3}(?:\.\d{3})+)'.($precision ? '(?:,\d{1,'.$precision.'})?' : '').'$/D';
    }

    protected function preservesHistoricalAmount(): bool
    {
        $record = $this->getRecord();

        return ! $this->isSurface
            && $record instanceof Model
            && $this->getContainer()->getOperation() === 'edit'
            && preg_match('/\.\d*[1-9]\d*$/D', (string) $record->getAttribute($this->getName())) === 1;
    }
}
