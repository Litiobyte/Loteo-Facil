<?php

namespace App\Filament\Admin\Pages;

use App\Filament\Admin\Widgets\ShareContributionsStatWidget;
use Filament\Pages\Dashboard as BaseDashboard;

class Dashboard extends BaseDashboard
{
    public function getWidgets(): array
    {
        return array_values(array_filter(
            parent::getWidgets(),
            fn ($widget): bool => $widget !== ShareContributionsStatWidget::class,
        ));
    }

    public function getColumns(): int|array
    {
        return [
            'default' => 1,
            'md' => 12,
            'xl' => 12,
            '2xl' => 20,
        ];
    }
}
