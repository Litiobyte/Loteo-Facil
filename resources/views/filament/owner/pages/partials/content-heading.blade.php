<style>
    .owner-page-inset { padding: 26px; }
    @media (max-width: 640px) { .owner-page-inset { padding: 0; } }
    .owner-content-heading { display: flex; align-items: center; gap: 14px; min-width: 0; color: #17233b; }
    .owner-content-heading-icon { display: grid; place-items: center; width: 54px; height: 54px; border-radius: 15px; background: #e9f6ed; color: #168044; flex-shrink: 0; }
    .owner-content-heading .owner-content-heading-icon svg { width: 28px; height: 28px; }
    .owner-content-heading h1 { font-size: 29px; font-weight: 750; letter-spacing: -.8px; line-height: 1.25; margin: 0 0 6px; }
    .owner-content-heading p { color: #718095; font-size: 14px; line-height: 1.55; margin: 0; }
    .dark .owner-content-heading { color: #e8eef4; }
    .dark .owner-content-heading-icon { background: #1d3a2a; color: #6ee7a0; }
    .dark .owner-content-heading p { color: #9daebf; }
    @media (max-width: 640px) { .owner-content-heading h1 { font-size: 26px; } }
</style>

<div class="owner-content-heading">
    <span class="owner-content-heading-icon" aria-hidden="true"><x-filament::icon :icon="$icon" /></span>
    <div>
        <h1>{{ $title }}</h1>
        @if (filled($subtitle ?? null))
            <p>{{ $subtitle }}</p>
        @endif
    </div>
</div>
