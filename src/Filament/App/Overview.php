<?php

namespace ServerCreator\Filament\App;

use Filament\Widgets\Widget;
use ServerCreator\Creator;
use ServerCreator\Models\{Archive, Limit};

/** Below the list of servers: what is left of the limit, the archive and ways to donate. */
final class Overview extends Widget
{
    protected string $view = 'server-creator::overview';

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = false;

    public static function canView(): bool
    {
        return user() && (Creator::allowed(user()) || ArchivePage::canAccess());
    }

    protected function getViewData(): array
    {
        return ['limit' => Limit::for(user()), 'used' => Limit::used(user()), 'archives' => Archive::of(user())->count(), 'archive' => ArchivePage::canAccess(),
            'donations' => array_filter(config('server-creator.donations'), fn ($url) => str_starts_with((string) $url, 'https://'))];
    }
}
