<?php

namespace Workbench\App\Filament\Widgets;

use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Workbench\App\Models\Order;

class ShopStats extends StatsOverviewWidget
{
    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        return [
            Stat::make('Orders', Order::query()->count()),
            Stat::make('Revenue', '€'.number_format((float) Order::query()->sum('total'), 2)),
            Stat::make('Waiting for payment', Order::query()->where('status', 'pending')->count()),
        ];
    }
}
