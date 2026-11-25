<x-filament-widgets::widget class="fi-wi-chart">
    <x-filament::section :heading="$this->getHeading()">
        <x-filament::tabs label="Tendencia financiera" contained>
            <x-filament::tabs.item
                id="financial-tab-collections"
                :active="$activeTab === 'collections'"
                wire:click="selectTab('collections')"
                aria-controls="financial-chart-panel"
            >
                Cobros vs recuperación
            </x-filament::tabs.item>
            <x-filament::tabs.item
                id="financial-tab-expenses"
                :active="$activeTab === 'expenses'"
                wire:click="selectTab('expenses')"
                aria-controls="financial-chart-panel"
            >
                Gastos vs egresos
            </x-filament::tabs.item>
        </x-filament::tabs>

        <div
            id="financial-chart-panel"
            role="tabpanel"
            @if ($pollingInterval = $this->getPollingInterval())
                wire:poll.{{ $pollingInterval }}="updateChartData"
            @endif
        >
            <div
                x-load
                x-load-src="{{ \Filament\Support\Facades\FilamentAsset::getAlpineComponentSrc('chart', 'filament/widgets') }}"
                wire:ignore
                data-chart-type="{{ $this->getType() }}"
                x-data="chart({
                    cachedData: @js($this->getCachedData()),
                    options: @js($this->getOptions()),
                    type: @js($this->getType()),
                })"
                class="fi-wi-chart-canvas-ctn"
            >
                <canvas x-ref="canvas" style="width: 100%; height: 100%; max-height: 100%"></canvas>
                <span x-ref="backgroundColorElement" class="fi-wi-chart-bg-color"></span>
                <span x-ref="borderColorElement" class="fi-wi-chart-border-color"></span>
                <span x-ref="gridColorElement" class="fi-wi-chart-grid-color"></span>
                <span x-ref="textColorElement" class="fi-wi-chart-text-color"></span>
            </div>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
