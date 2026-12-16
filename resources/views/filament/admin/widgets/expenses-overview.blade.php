<x-filament-widgets::widget>
    @include('filament.admin.widgets.expenses-overview-styles')
    <section class="lf-exp-overview">
        <div class="lf-exp-summary-head">
            <p class="lf-exp-period-note">Resumen financiero del período · sin cancelados</p>
            <div class="lf-exp-period-controls">
            <select class="lf-exp-period" wire:model.live="period" aria-label="Período">
                @foreach ($periodOptions as $value => $label)
                    <option value="{{ $value }}" @selected($period === $value)>{{ $label }}</option>
                @endforeach
            </select>
                @if ($period === 'custom')
                    <label class="lf-exp-date-label">
                        Desde
                        <input class="lf-exp-period" type="date" wire:model.live="customFrom">
                    </label>
                    <label class="lf-exp-date-label">
                        Hasta
                        <input class="lf-exp-period" type="date" wire:model.live="customTo">
                    </label>
                @endif
            </div>
        </div>
        <div class="lf-exp-stats">
            @foreach ($stats as $stat)
                <div class="lf-exp-stat">
                    <div class="lf-exp-stat-head">
                        <span>{{ $stat['label'] }}</span>
                        <span class="lf-exp-stat-icon" @if ($stat['tone'] === 'amber') data-tone="amber" @endif aria-hidden="true">
                            <svg viewBox="0 0 24 24">
                                @switch ($stat['key'])
                                    @case('total')
                                        <rect x="3" y="5" width="18" height="14" rx="2"/><path d="M21 10h-6v4h6"/>
                                    @break
                                    @case('paid')
                                        <circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>
                                    @break
                                    @case('pending_payment')
                                        <circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>
                                    @break
                                    @default
                                        <path d="M12 3v5m0 0L5 15m7-7 7 7M5 15v5m14-5v5M2 17l3 3 3-3m8 0 3 3 3-3"/>
                                @endswitch
                            </svg>
                        </span>
                    </div>
                    <div class="lf-exp-amount">{{ $stat['amount'] }}</div>
                    <small>{{ $stat['note'] }}</small>
                </div>
            @endforeach
        </div>
    </section>
</x-filament-widgets::widget>
