{{-- Panel de calendario compartido por EnhancedDatePicker (single) y
    EnhancedDateRangePicker (range). Se integra dentro del componente Alpine
    `lfDatePicker` registrado en filament.forms.components.lf-datepicker-assets.
    Todos los textos llegan traducidos vía $labels / $shortcuts / $presets. --}}

@props([
    'mode' => 'single',
    'panelId' => null,
    'shortcuts' => [],
    'presets' => [],
    'labels' => [],
])

@php
    $isRange = $mode === 'range';
@endphp

@if ($isRange)
    <div class="lf-dp-presets" x-show="presets.length" x-cloak>
        <template x-for="(preset, presetIndex) in presets" :key="'preset-' + presetIndex">
            <button
                type="button"
                class="lf-dp-preset"
                x-text="preset.label"
                x-bind:class="{ 'lf-dp-preset-active': activePreset === presetIndex }"
                x-on:click="applyPreset(presetIndex)"
            ></button>
        </template>
    </div>

    <div class="lf-dp-manual">
        <label class="lf-dp-manual-field">
            <span class="lf-dp-manual-label"><?= e($labels['start_date'] ?? '') ?></span>
            <input
                type="text"
                inputmode="numeric"
                autocomplete="off"
                :value="draft.from ? formatIso(draft.from) : ''"
                x-on:input="manualText.from = $event.target.value"
                x-on:blur="commitManual('from')"
                x-on:keydown.enter.prevent="commitManual('from')"
                x-bind:class="{ 'lf-dp-input-invalid': manualInvalid === 'from' }"
            />
        </label>
        <span class="lf-dp-manual-separator" aria-hidden="true">—</span>
        <label class="lf-dp-manual-field">
            <span class="lf-dp-manual-label"><?= e($labels['end_date'] ?? '') ?></span>
            <input
                type="text"
                inputmode="numeric"
                autocomplete="off"
                :value="draft.to ? formatIso(draft.to) : ''"
                x-on:input="manualText.to = $event.target.value"
                x-on:blur="commitManual('to')"
                x-on:keydown.enter.prevent="commitManual('to')"
                x-bind:class="{ 'lf-dp-input-invalid': manualInvalid === 'to' }"
            />
        </label>
    </div>
@else
    <div class="lf-dp-shortcuts" x-show="shortcuts.length" x-cloak>
        <template x-for="(shortcut, shortcutIndex) in shortcuts" :key="'shortcut-' + shortcutIndex">
            <button
                type="button"
                class="lf-dp-shortcut"
                x-text="shortcut.label"
                x-bind:disabled="! shortcut.value"
                x-on:click="applyShortcut(shortcutIndex)"
            ></button>
        </template>
    </div>
@endif

<div class="lf-dp-calendars {{ $isRange ? 'lf-dp-calendars-range' : 'lf-dp-calendars-single' }}">
    <div class="lf-dp-calendar">
        <div class="lf-dp-header">
            <button type="button" class="lf-dp-nav" aria-label="<?= e(__('datepickers.previous_year')) ?>" x-on:click="shiftMonth(-12)" x-bind:disabled="! canShiftMonth(-12)">
                <span aria-hidden="true">«</span>
            </button>
            <button type="button" class="lf-dp-nav" aria-label="<?= e(__('datepickers.previous_month')) ?>" x-on:click="shiftMonth(-1)" x-bind:disabled="! canShiftMonth(-1)">
                <span aria-hidden="true">‹</span>
            </button>
            <div class="lf-dp-header-selects">
                <select class="lf-dp-month-select" x-model.number="focusedMonthIndex" aria-label="<?= e(__('datepickers.month')) ?>">
                    <template x-for="(monthName, monthIndex) in monthNames" :key="monthIndex">
                        <option x-bind:value="monthIndex" x-text="monthName"></option>
                    </template>
                </select>
                <select class="lf-dp-year-select" x-model.number="focusedYearValue" aria-label="<?= e(__('datepickers.year')) ?>">
                    <template x-for="year in yearOptions" :key="year">
                        <option x-bind:value="year" x-text="year"></option>
                    </template>
                </select>
            </div>
            <button type="button" class="lf-dp-nav" aria-label="<?= e(__('datepickers.next_month')) ?>" x-on:click="shiftMonth(1)" x-bind:disabled="! canShiftMonth(1)">
                <span aria-hidden="true">›</span>
            </button>
            <button type="button" class="lf-dp-nav" aria-label="<?= e(__('datepickers.next_year')) ?>" x-on:click="shiftMonth(12)" x-bind:disabled="! canShiftMonth(12)">
                <span aria-hidden="true">»</span>
            </button>
        </div>

        <div
            class="lf-dp-grid"
            role="grid"
            x-on:keydown="handleGridKeydown($event)"
        >
            <div role="row" class="lf-dp-row lf-dp-row-head">
                <template x-for="(dayLabel, dayIndex) in dayLabels" :key="'head-' + dayIndex">
                    <div role="columnheader" class="lf-dp-dayhead" x-text="dayLabel"></div>
                </template>
            </div>
            <template x-for="(week, weekIndex) in weeks" :key="'week-' + focusedMonthKey + '-' + weekIndex">
                <div role="row" class="lf-dp-row">
                    <template x-for="(cell, cellIndex) in week" :key="'cell-' + focusedMonthKey + '-' + weekIndex + '-' + cellIndex">
                        <button
                            type="button"
                            class="lf-dp-day"
                            x-text="cell ? cell.d : ''"
                            x-bind:data-date="cell ? cell.iso : null"
                            x-bind:aria-label="cell ? cell.iso : null"
                            x-bind:aria-selected="cell && dayIsSelected(cell.iso) ? 'true' : 'false'"
                            x-bind:aria-current="cell && cell.iso === todayIso ? 'date' : null"
                            x-bind:aria-disabled="cell && isDayDisabled(cell.iso) ? 'true' : 'false'"
                            x-bind:tabindex="cell ? (focusIso === cell.iso ? 0 : -1) : -1"
                            x-bind:disabled="! cell"
                            x-on:focus="if (cell) { focusIso = cell.iso }"
                            x-on:mouseenter="if (cell) { hoverIso = cell.iso }"
                            x-on:mouseleave="if (cell) { hoverIso = null }"
                            x-on:click="if (cell) { selectDay(cell) }"
                            x-bind:class="cell ? dayClass(cell.iso) : 'lf-dp-day-empty'"
                        ></button>
                    </template>
                </div>
            </template>
        </div>
    </div>

    @if ($isRange)
        <div class="lf-dp-calendar lf-dp-calendar-second">
            <div class="lf-dp-header lf-dp-header-static">
                <span class="lf-dp-month-label" x-text="secondMonthLabel"></span>
            </div>

            <div
                class="lf-dp-grid"
                role="grid"
                x-on:keydown="handleGridKeydown($event)"
            >
                <div role="row" class="lf-dp-row lf-dp-row-head">
                    <template x-for="(dayLabel, dayIndex) in dayLabels" :key="'shead-' + dayIndex">
                        <div role="columnheader" class="lf-dp-dayhead" x-text="dayLabel"></div>
                    </template>
                </div>
                <template x-for="(week, weekIndex) in secondWeeks" :key="'sweek-' + secondMonthKey + '-' + weekIndex">
                    <div role="row" class="lf-dp-row">
                        <template x-for="(cell, cellIndex) in week" :key="'scell-' + secondMonthKey + '-' + weekIndex + '-' + cellIndex">
                            <button
                                type="button"
                                class="lf-dp-day"
                                x-text="cell ? cell.d : ''"
                                x-bind:data-date="cell ? cell.iso : null"
                                x-bind:aria-label="cell ? cell.iso : null"
                                x-bind:aria-selected="cell && dayIsSelected(cell.iso) ? 'true' : 'false'"
                                x-bind:aria-current="cell && cell.iso === todayIso ? 'date' : null"
                                x-bind:aria-disabled="cell && isDayDisabled(cell.iso) ? 'true' : 'false'"
                                x-bind:tabindex="cell ? (focusIso === cell.iso ? 0 : -1) : -1"
                                x-bind:disabled="! cell"
                                x-on:focus="if (cell) { focusIso = cell.iso }"
                                x-on:mouseenter="if (cell) { hoverIso = cell.iso }"
                                x-on:mouseleave="if (cell) { hoverIso = null }"
                                x-on:click="if (cell) { selectDay(cell) }"
                                x-bind:class="cell ? dayClass(cell.iso) : 'lf-dp-day-empty'"
                            ></button>
                        </template>
                    </div>
                </template>
            </div>
        </div>
    @endif
</div>

@if ($isRange)
    <div class="lf-dp-footer">
        <button type="button" class="lf-dp-footer-action lf-dp-footer-reset" x-text="labels.reset" x-on:click="resetRange()"></button>
        <span class="lf-dp-footer-spacer"></span>
        <button type="button" class="lf-dp-footer-action" x-text="labels.cancel" x-on:click="cancelRange()"></button>
        <button type="button" class="lf-dp-footer-action lf-dp-footer-apply" x-text="labels.apply" x-on:click="applyRange()"></button>
    </div>
@endif
