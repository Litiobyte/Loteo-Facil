<?php

namespace App\Filament\Components;

use Closure;
use DateTimeInterface;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker as BaseDatePicker;
use Filament\Support\Enums\VerticalAlignment;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Js;
use Illuminate\View\ComponentAttributeBag;

/**
 * Selector de fecha única reutilizable de Loteo Fácil.
 *
 * Extiende el DatePicker de Filament para conservar su API de validación
 * (min/max, required, rules, casts) y reemplaza la UI nativa/flatpickr por un
 * calendario propio con atajos de contexto, formateo DD/MM/YYYY y estado
 * interno 'Y-m-d' (sin desplazamientos por zona horaria ni componentes de hora).
 */
class EnhancedDatePicker extends BaseDatePicker
{
    /**
     * @var array<string | array{label: string, value: string | null}> | Closure
     */
    protected array|Closure $shortcuts = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->closeOnDateSelection(true);
        $this->defaultDateDisplayFormat('d/m/Y');
        $this->shortcuts(['today']);
        $this->suffixIcon(Heroicon::Calendar, isInline: true);

        $this->suffixActions([
            Action::make('clear')
                ->icon(Heroicon::XMark)
                ->color('gray')
                ->label(__('datepickers.reset'))
                ->alpineClickHandler('clearState()')
                ->visible(static fn (EnhancedDatePicker $component): bool => (! $component->isRequired())
                    && (! $component->isDisabled())
                    && (! $component->isReadOnly())),
        ]);
    }

    /**
     * Los pickers de Loteo Fácil nunca usan el input nativo del navegador:
     * la API de configuración existente (->native()) se conserva como no-op.
     */
    public function isNative(): bool
    {
        return false;
    }

    /**
     * Estado interno y de persistencia: fecha pura, sin componente de hora.
     */
    public function getInternalFormat(): string
    {
        return 'Y-m-d';
    }

    public function getMaxDate(): ?string
    {
        return $this->resolveDateLimit($this->evaluate($this->maxDate));
    }

    public function getMinDate(): ?string
    {
        return $this->resolveDateLimit($this->evaluate($this->minDate));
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

    /**
     * Atajos de la instancia: nombres ('today', ...) o pares con etiqueta y
     * valor propios. Los nombres se resuelven server-side vía DateShortcuts.
     *
     * @param  array<string | array{label: string, value: string | null}> | Closure  $shortcuts
     */
    public function shortcuts(array|Closure $shortcuts): static
    {
        $this->shortcuts = $shortcuts;

        return $this;
    }

    /**
     * @return list<array{label: string, value: ?string}>
     */
    public function getResolvedShortcuts(): array
    {
        return DateShortcuts::resolveSingle($this->evaluate($this->shortcuts));
    }

    /**
     * @return array<string>
     */
    private function getNormalizedDisabledDates(): array
    {
        $dates = [];

        foreach ($this->getDisabledDates() as $date) {
            if ($date instanceof DateTimeInterface) {
                $dates[] = Carbon::instance($date)->toDateString();

                continue;
            }

            if (is_string($date) && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                $dates[] = Carbon::parse($date)->toDateString();

                continue;
            }

            if (filled($date)) {
                $dates[] = (string) $date;
            }
        }

        return array_values(array_unique($dates));
    }

    public function toEmbeddedHtml(): string
    {
        $disabledDates = $this->getNormalizedDisabledDates();
        $extraAttributeBag = $this->getExtraAttributeBag();
        $id = $this->getId();
        $isAutofocused = $this->isAutofocused();
        $isDisabled = $this->isDisabled();
        $isReadOnly = $this->isReadOnly();
        $isRequired = $this->isRequired();
        $maxDate = $this->getMaxDate();
        $minDate = $this->getMinDate();
        $placeholder = $this->getPlaceholder();
        $statePath = $this->getStatePath();
        $livewireKey = $this->getLivewireKey();

        $triggerAttributes = (new ComponentAttributeBag)
            ->merge($this->getExtraInputAttributeBag()->all(), escape: false)
            ->merge($this->getAccessibilityAttributes(), escape: false)
            ->merge([
                'aria-controls' => $id.'-panel',
                'aria-haspopup' => 'dialog',
                'autocomplete' => 'off',
                'autofocus' => $isAutofocused,
                'disabled' => $isDisabled,
                'id' => $id,
                'inputmode' => 'numeric',
                'placeholder' => filled($placeholder) ? e($placeholder) : null,
                'readonly' => $isReadOnly,
                'required' => $isRequired && (! $isDisabled) && (! $isReadOnly),
                'type' => 'text',
                ':value' => 'displayText',
                'x-bind:aria-expanded' => 'isPanelOpen.toString()',
                'x-bind:aria-invalid' => 'inputInvalid ? "true" : null',
                'x-bind:class' => '{ "lf-dp-input-invalid": inputInvalid }',
                'x-on:input' => 'onEditInput($event)',
                'x-on:blur' => 'commitEdit()',
                'x-on:keydown.enter.prevent' => 'commitEdit()',
                'x-on:keydown.arrow-down.prevent' => 'openPanel(true)',
                'x-on:click' => '(! (isDisabledFlag || isReadOnlyFlag)) && openPanel()',
            ], escape: false)
            ->class([
                'fi-input',
                'fi-fo-date-time-picker-trigger',
                'fi-fo-date-time-picker-display-text-input',
                'lf-dp-input-invalid' => 'inputInvalid',
            ]);

        $stateBinding = $this->applyStateBindingModifiers("\$entangle('{$statePath}')");

        $pickerConfig = Js::from([
            'mode' => 'single',
            'locale' => $this->getLocale(),
            'displayFormat' => convert_date_format($this->getDisplayFormat())->to('day.js'),
            'minDate' => $minDate,
            'maxDate' => $maxDate,
            'disabledDates' => $disabledDates,
            'firstDayOfWeek' => $this->getFirstDayOfWeek(),
            'closeOnSelect' => $this->shouldCloseOnDateSelection(),
            'isAutofocused' => $isAutofocused && (! $isDisabled) && (! $isReadOnly),
            'shortcuts' => $this->getResolvedShortcuts(),
            'labels' => trans('datepickers'),
            'isDisabledFlag' => $isDisabled,
            'isReadOnlyFlag' => $isReadOnly,
        ]).'';

        $wrapperAttributes = $extraAttributeBag
            ->merge([
                'wire:ignore' => '',
                'wire:key' => $livewireKey.'.'.substr(md5(serialize([$disabledDates, $isDisabled, $isReadOnly, $maxDate, $minDate])), 0, 64),
                'x-data' => "lfDatePicker({ ...{$pickerConfig}, state: \$wire.{$stateBinding} })",
                'x-on:click.outside' => 'isPanelOpen && close(false)',
                'x-on:keydown.escape.stop.prevent' => 'if (isPanelOpen) { close(true) }',
                'x-on:livewire:navigating.window' => 'close(false)',
            ], escape: false)
            ->class(['fi-fo-date-time-picker', 'lf-dp']);

        $panelHtml = view('filament.forms.components.lf-datepicker-panel', [
            'mode' => 'single',
            'panelId' => $id.'-panel',
            'shortcuts' => $this->getResolvedShortcuts(),
            'presets' => [],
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
            class="lf-dp-panel"
        >
            <?= $panelHtml ?>
        </div>

        <?php $slotHtml = ob_get_clean();

        return $this->wrapEmbeddedHtml(
            $this->wrapInputHtml($slotHtml, alpineValid: '(! inputInvalid)', attributes: $wrapperAttributes),
            inlineLabelVerticalAlignment: VerticalAlignment::Center,
        );
    }
}
