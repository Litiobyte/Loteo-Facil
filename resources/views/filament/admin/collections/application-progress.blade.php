<div class="lf-app-progress" aria-label="Progreso de aplicación">
    <div class="lf-app-progress-track" role="progressbar" aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100" aria-label="Porcentaje aplicado">
        <div class="lf-app-progress-bar" style="width: {{ $percent }}%"></div>
    </div>
    <div class="lf-app-progress-meta">
        <span>{{ $label }}</span>
    </div>
</div>

<style>
    .lf-app-progress { display:grid; gap:.45rem; margin-top:.15rem; }
    .lf-app-progress-track { width:100%; height:.45rem; background: rgb(228 228 231); border-radius:999px; overflow:hidden; }
    .lf-app-progress-bar { height:100%; background: rgb(22 128 61); border-radius:999px; transition: width .2s ease; min-width:0; }
    .lf-app-progress-meta { font-size:.75rem; color: rgb(113 113 122); }
    .dark .lf-app-progress-track { background: rgb(63 63 70); }
    .dark .lf-app-progress-meta { color: rgb(161 161 170); }
    .fi-in-text-item.lf-amount-display.fi-size-lg,
    .lf-amount-display .fi-in-text-item.fi-size-lg,
    .lf-amount-display.fi-size-lg .fi-in-text-item {
        font-size: var(--text-3xl) !important;
        line-height: 1.1;
        letter-spacing: -0.02em;
        font-variant-numeric: tabular-nums;
    }
    .fi-resource-relation-manager { border: 1px solid rgb(228 228 231); border-radius: .75rem; overflow: hidden; box-shadow: 0 1px 2px rgb(0 0 0 / .04); }
    .dark .fi-resource-relation-manager { border-color: rgb(63 63 70); box-shadow: none; }
</style>
