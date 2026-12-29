<?php

namespace ServerCreator\Filament\Admin;

use App\Enums\TablerIcon;
use BackedEnum;
use Filament\Pages\Page;
use ServerCreator\Capacity;
use ServerCreator\Models\Package;

final class CapacityPage extends Page
{
    use Grouped;

    protected static ?string $slug = 'server-creator/capacity';

    protected static string|BackedEnum|null $navigationIcon = TablerIcon::ChartBar;

    protected string $view = 'server-creator::capacity';

    public function getTitle(): string
    {
        return self::text('capacity');
    }

    public function getSubheading(): string
    {
        return self::text('capacity_help');
    }

    public static function getNavigationLabel(): string
    {
        return self::text('capacity');
    }

    public static function canAccess(): bool
    {
        return user()?->can('viewList serverCreator') ?? false;
    }

    protected function getViewData(): array
    {
        $nodes = Capacity::nodes();

        return ['nodes' => $nodes, 'packages' => Package::offered()->map(fn (Package $package) => ['package' => $package, 'slots' => Capacity::slots($package, $nodes)])];
    }
}
