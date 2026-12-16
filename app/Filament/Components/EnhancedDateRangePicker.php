<?php

namespace App\Filament\Components;

use Closure;
use DateTimeInterface;
use Filament\Forms\Components\Concerns\CanBeReadOnly;
use Filament\Forms\Components\Concerns\HasAffixes;
use Filament\Forms\Components\Concerns\HasExtraInputAttributes;
use Filament\Forms\Components\Concerns\HasPlaceholder;
use Filament\Forms\Components\Contracts\HasAffixes as HasAffixesContract;
use Filament\Forms\Components\Field;
use Filament\Support\Enums\VerticalAlignment;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Js;
use Illuminate\View\ComponentAttributeBag;

/**
 * Selector de rango de fechas reutilizable de Loteo Fácil.
 *
 * Estado: ['from' => ?'Y-m-d', 'to' => ?'Y-m-d'] (fechas puras, sin zona
 * horaria). El panel muestra dos meses lado a lado, presets configurables y
 * acciones Reset / Cancelar / Aplicar: el estado solo se confirma al aplicar
 * (o inmediatamente si autoApply() está activo).
 */
class EnhancedDateRangePicker extends Field implements HasAffixesContract
{
    use CanBeReadOnly;
    use HasAffixes;
    use HasExtraInputAttributes;
    use HasPlaceholder;

    /**
     * @var array<string | array{label: string, from: ?string, to: ?string}> | Closure
     */
    protected array|Closure $presets = [];

    protected bool|Closure $shouldAutoApply = false;

    protected string|Closure|null $minDate = null;

    protected string|Closure|null $maxDate = null;

    protected string|Closure $displayFormat = 'd/m/Y';

    protected function setUp(): void
    {
        parent::setUp();

        $this->suffixIcon(Heroicon::CalendarDays, isInline: true);

        $this->rule(static function (EnhancedDateRangePicker $component): Closure {
            return static function (string $attribute, mixed $value, Closure $fail) use ($component): void {
                if ($value === null) {
                    return;
                }

                if (! is_array($value)) {
                    $fail(__('datepickers.invalid_range'));

                    return;
                }

                $minDate = $component->getMinDate();
                $maxDate = $component->getMaxDate();

                foreach (['from', 'to'] as $key) {
                    $date = $value[$key] ?? null;

                    if (blank($date)) {
                        continue;
                    }

                    if (! is_string($date) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                        $fail(__('datepickers.invalid_date'));

                        return;
                    }

                    if (filled($minDate) && $date < $minDate) {
                        $fail(__('datepickers.invalid_date'));

                        return;
                    }

                    if (filled($maxDate) && $date > $maxDate) {
                        $fail(__('datepickers.invalid_date'));

                        return;
                    }
                }

                $from = $value['from'] ?? null;
                $to = $value['to'] ?? null;

                if (filled($from) && filled($to) && $from > $to) {
                    $fail(__('datepickers.invalid_range'));
                }
            };
        });
    }

    /**
     * Presets de la instancia: nombres ('this_month', ...) o pares con
     * etiqueta y fechas propias ('Y-m-d'). Resolución server-side.
     *
     * @param  array<string | array{label: string, from: ?string, to: ?string}> | Closure  $presets
     */
    public function presets(array|Closure $presets): static
    {
        $this->presets = $presets;

        return $this;
    }

    /**
     * @return list<array{label: string, from: ?string, to: ?string}>
     */
    public function getResolvedPresets(): array
    {
        return DateShortcuts::resolveRange($this->evaluate($this->presets));
    }

    public function autoApply(bool|Closure $condition = true): static
    {
        $this->shouldAutoApply = $condition;

        return $this;
    }

    public function shouldAutoApply(): bool
    {
        return (bool) $this->evaluate($this->shouldAutoApply);
    }

    public function minDate(DateTimeInterface|string|Closure|null $date): static
    {
        $this->minDate = $date;

        return $this;
    }

    public function maxDate(DateTimeInterface|string|Closure|null $date): static
    {
        $this->maxDate = $date;

        return $this;
    }

    public function getMinDate(): ?string
    {
        return $this->resolveDateLimit($this->evaluate($this->minDate));
    }

    public function getMaxDate(): ?string
    {
        return $this->resolveDateLimit($this->evaluate($this->maxDate));
    }

    private function resolveDateLimit(mixed $date): ?string
    {
        if (blank($date)) {
            return null;
        }

        if (! $date instanceof DateTimeInterface) {
            $date = Carbon::parse(
                $date,
                Carbon::hasRelativeKeywords((string) $date) ? config('app.timezone') : 'UTC',
            );
        }

        return Carbon::instance($date)->toDateString();
    }

    public function displayFormat(string|Closure|null $format): static
    {
        $this->displayFormat = $format ?? 'd/m/Y';

        return $this;
    }

    public function getDisplayFormat(): string
    {
        return $this->evaluate($this->displayFormat);
    }

    public function toEmbeddedHtml(): string
    {
        $extraAttributeBag = $this->getExtraAttributeBag();
        $id = $this->getId();
        $isDisabled = $this->isDisabled();
        $isReadOnly = $this->isReadOnly();
        $maxDate = $this->getMaxDate();
        $minDate = $this->getMinDate();
        $placeholder = $this->getPlaceholder();
        $statePath = $this->getStatePath();
        $livewireKey = $this->getLivewireKey();

        $fromPath = "{$statePath}.from";
        $toPath = "{$statePath}.to";

        $triggerAttributes = (new ComponentAttributeBag)
            ->merge($this->getExtraInputAttributeBag()->all(), escape: false)
            ->merge($this->getAccessibilityAttributes(), escape: false)
            ->merge([
                'aria-controls' => $id.'-panel',
                'aria-haspopup' => 'dialog',
                'autocomplete' => 'off',
                'disabled' => $isDisabled,
                'id' => $id,
                'placeholder' => filled($placeholder) ? e($placeholder) : __('datepickers.select_dates'),
                'readonly' => true,
                'type' => 'text',
                ':value' => 'rangeText',
                'x-bind:aria-expanded' => 'isPanelOpen.toString()',
                'x-bind:class' => '{ "lf-dp-input-empty": ! rangeText }',
                'x-on:click' => '(! (isDisabledFlag || isReadOnlyFlag)) && openPanel()',
                'x-on:keydown.arrow-down.prevent' => 'openPanel(true)',
                'x-on:keydown.enter.prevent' => '(! (isDisabledFlag || isReadOnlyFlag)) && openPanel(true)',
            ], escape: false)
            ->class(['fi-input', 'fi-fo-date-time-picker-trigger', 'lf-dp-range-input']);

        $fromBinding = $this->applyStateBindingModifiers("\$entangle('{$fromPath}')");
        $toBinding = $this->applyStateBindingModifiers("\$entangle('{$toPath}')");

        $pickerConfig = Js::from([
            'mode' => 'range',
            'locale' => config('app.locale'),
            'displayFormat' => convert_date_format($this->getDisplayFormat())->to('day.js'),
            'minDate' => $minDate,
            'maxDate' => $maxDate,
            'disabledDates' => [],
            'firstDayOfWeek' => 1,
            'closeOnSelect' => false,
            'autoApply' => $this->shouldAutoApply(),
            'isAutofocused' => false,
            'presets' => $this->getResolvedPresets(),
            'labels' => trans('datepickers'),
            'isDisabledFlag' => $isDisabled,
            'isReadOnlyFlag' => $isReadOnly,
        ]).'';

        $wrapperAttributes = $extraAttributeBag
            ->merge([
                'wire:ignore' => '',
                'wire:key' => $livewireKey.'.'.substr(md5(serialize([$isDisabled, $isReadOnly, $maxDate, $minDate])), 0, 64),
                'x-data' => "lfDatePicker({ ...{$pickerConfig}, from: \$wire.{$fromBinding}, to: \$wire.{$toBinding} })",
                'x-on:click.outside' => 'isPanelOpen && close(false)',
                'x-on:keydown.escape.stop.prevent' => 'if (isPanelOpen) { close(true) }',
                'x-on:livewire:navigating.window' => 'close(false)',
            ], escape: false)
            ->class(['fi-fo-date-time-picker', 'lf-dp', 'lf-dp-range']);

        $panelHtml = view('filament.forms.components.lf-datepicker-panel', [
            'mode' => 'range',
            'panelId' => $id.'-panel',
            'shortcuts' => [],
            'presets' => $this->getResolvedPresets(),
            'labels' => trans('datepickers'),
        ])->toHtml();

        ob_start(); ?>

        <div hidden data-field-accessibility <?= (new ComponentAttributeBag($this->getAccessibilityAttributes()))->toHtml() ?>></div>

        <input
            x-ref="input"
            wire:key="<?= e($livewireKey) ?>.display-text"
            <?= $triggerAttributes->toHtml() ?>
        />

        <div
            x-ref="panel"
            id="<?= e($id) ?>-panel"
            role="dialog"
            aria-label="<?= e(__('datepickers.select_dates')) ?>"
            x-cloak
            x-show="isPanelOpen"
            x-bind:class="{ 'lf-dp-panel-up': openUp }"
            wire:key="<?= e($livewireKey) ?>.panel"
            class="lf-dp-panel lf-dp-panel-range"
        >
            <?= $panelHtml ?>
        </div>

        <?php $slotHtml = ob_get_clean();

        return $this->wrapEmbeddedHtml(
            $this->wrapInputHtml($slotHtml, attributes: $wrapperAttributes),
            inlineLabelVerticalAlignment: VerticalAlignment::Center,
        );
    }
}
