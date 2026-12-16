{{-- Selector de rango de fechas para vistas Livewire fuera de Filament forms.
    Mismo motor Alpine (lfDatePicker) que los componentes Filament; las
    propiedades $stateFrom / $stateTo son props Livewire independientes. --}}

@props([
    'stateFrom',                 // prop Livewire del extremo inicial (ej. 'customFrom')
    'stateTo',                   // prop Livewire del extremo final (ej. 'customTo')
    'displayFormat' => 'DD/MM/YYYY',
    'minDate' => null,
    'maxDate' => null,
    'presets' => [],
    'placeholder' => null,
    'live' => true,
])

@php
    $id = $attributes->id ?? 'lf-date-range-picker-' . uniqid();
    $bind = function (string $prop) use ($live) {
        return $live
            ? '$wire.entangle(' . json_encode($prop) . ').live'
            : '$wire.entangle(' . json_encode($prop) . ')';
    };
@endphp

<div
    {{ $attributes->merge(['class' => 'lf-dp-standalone']) }}
    x-data="lfDatePicker({
        mode: 'range',
        locale: {{ json_encode(app()->getLocale()) }},
        displayFormat: {{ json_encode($displayFormat) }},
        minDate: {{ json_encode($minDate) }},
        maxDate: {{ json_encode($maxDate) }},
        autoApply: false,
        presets: {{ json_encode($presets) }},
        labels: {{ json_encode(trans('datepickers')) }},
        from: {{ $bind($stateFrom) }},
        to: {{ $bind($stateTo) }},
    })"
    x-on:click.outside="isPanelOpen && close(false)"
    x-on:keydown.escape.stop.prevent="if (isPanelOpen) { close(true) }"
    x-on:livewire:navigating.window="close(false)"
>
    <div class="lf-dp-standalone-input">
        <input
            type="text"
            id="{{ $id }}"
            autocomplete="off"
            readonly
            placeholder="{{ $placeholder ?? __('datepickers.select_dates') }}"
            aria-haspopup="dialog"
            aria-controls="{{ $id }}-panel"
            x-bind:aria-expanded="isPanelOpen.toString()"
            x-bind:class="{ 'lf-dp-input-empty': ! rangeText }"
            :value="rangeText"
            x-on:click="openPanel()"
            x-on:keydown.arrow-down.prevent="openPanel(true)"
            x-on:keydown.enter.prevent="openPanel(true)"
        />
        <button
            type="button"
            class="lf-dp-standalone-clear"
            x-show="rangeText"
            x-cloak
            aria-label="{{ __('datepickers.reset') }}"
            x-on:click.stop="resetRange()"
        >×</button>
    </div>

    <div
        x-ref="panel"
        id="{{ $id }}-panel"
        role="dialog"
        aria-label="{{ __('datepickers.select_dates') }}"
        x-cloak
        x-show="isPanelOpen"
        x-bind:class="{ 'lf-dp-panel-up': openUp }"
        class="lf-dp-panel lf-dp-panel-range"
    >
        @include('filament.forms.components.lf-datepicker-panel', [
            'mode' => 'range',
            'shortcuts' => [],
            'presets' => $presets,
            'labels' => trans('datepickers'),
        ])
    </div>
</div>
