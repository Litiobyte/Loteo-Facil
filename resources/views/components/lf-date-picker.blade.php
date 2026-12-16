{{-- Selector de fecha única para vistas Livewire fuera de Filament forms.
    Mismo motor Alpine (lfDatePicker) que los componentes Filament. --}}

@props([
    'statePath',                 // propiedad Livewire (ej. 'paymentDate')
    'displayFormat' => 'DD/MM/YYYY',
    'minDate' => null,
    'maxDate' => null,
    'disabledDates' => [],
    'shortcuts' => [],
    'placeholder' => null,
    'live' => true,
])

@php
    $id = $attributes->id ?? 'lf-date-picker-' . uniqid();
    $binding = $live ? '$wire.entangle(' . json_encode($statePath) . ').live' : '$wire.entangle(' . json_encode($statePath) . ')';
@endphp

<div
    {{ $attributes->merge(['class' => 'lf-dp-standalone']) }}
    x-data="lfDatePicker({
        mode: 'single',
        locale: {{ json_encode(app()->getLocale()) }},
        displayFormat: {{ json_encode($displayFormat) }},
        minDate: {{ json_encode($minDate) }},
        maxDate: {{ json_encode($maxDate) }},
        disabledDates: {{ json_encode($disabledDates) }},
        closeOnSelect: true,
        shortcuts: {{ json_encode($shortcuts) }},
        labels: {{ json_encode(trans('datepickers')) }},
        state: {{ $binding }},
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
            inputmode="numeric"
            placeholder="{{ $placeholder }}"
            aria-haspopup="dialog"
            aria-controls="{{ $id }}-panel"
            x-bind:aria-expanded="isPanelOpen.toString()"
            x-bind:aria-invalid="inputInvalid ? 'true' : null"
            x-bind:class="{ 'lf-dp-input-invalid': inputInvalid }"
            :value="displayText"
            x-on:input="onEditInput($event)"
            x-on:blur="commitEdit()"
            x-on:keydown.enter.prevent="commitEdit()"
            x-on:keydown.arrow-down.prevent="openPanel(true)"
            x-on:click="openPanel()"
        />
        <button
            type="button"
            class="lf-dp-standalone-clear"
            x-show="stateIso"
            x-cloak
            aria-label="{{ __('datepickers.reset') }}"
            x-on:click.stop="clearState()"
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
        class="lf-dp-panel"
    >
        @include('filament.forms.components.lf-datepicker-panel', [
            'mode' => 'single',
            'shortcuts' => $shortcuts,
            'presets' => [],
            'labels' => trans('datepickers'),
        ])
    </div>
</div>
