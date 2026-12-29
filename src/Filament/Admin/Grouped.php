<?php

namespace ServerCreator\Filament\Admin;

use App\Enums\CustomizationKey;
use Filament\Forms\Components\TextInput;
use ServerCreator\Units;

trait Grouped
{
    public static function getNavigationGroup(): ?string
    {
        return user()?->getCustomization(CustomizationKey::TopNavigation) === 'topbar' ? null : trans('server-creator::strings.admin.group');
    }

    protected static function text(string $key, array $replace = []): string
    {
        return trans("server-creator::strings.admin.$key", $replace);
    }

    protected static function giga(string $name, float $least = .5): TextInput
    {
        return TextInput::make($name)->label(self::text($name))->numeric()->minValue($least)->maxValue(100000)->suffix('GB')->required()
            ->formatStateUsing(fn ($state) => $state === null ? null : Units::toGiga((int) $state))->dehydrateStateUsing(fn ($state) => Units::fromGiga($state));
    }
}
