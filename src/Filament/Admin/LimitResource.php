<?php

namespace ServerCreator\Filament\Admin;

use App\Enums\TablerIcon;
use BackedEnum;
use Filament\Actions\{Action, CreateAction, DeleteAction, EditAction};
use Filament\Forms\Components\{Select, TextInput};
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use ServerCreator\Models\Limit;
use ServerCreator\Units;

final class LimitResource extends Resource
{
    use Grouped;

    protected static ?string $model = Limit::class;

    protected static ?string $slug = 'server-creator/limits';

    protected static string|BackedEnum|null $navigationIcon = TablerIcon::UserCog;

    public static function getModelLabel(): string
    {
        return self::text('limit');
    }

    public static function getPluralModelLabel(): string
    {
        return self::text('limits');
    }

    /** @return Action[] */
    public static function headerActions(): array
    {
        return [CreateAction::make()->createAnother(false)];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns()->components([
            Select::make('user_id')->label(self::text('user'))->relationship('user', 'username')->searchable()->required()->unique(ignoreRecord: true)->hiddenOn('edit')->columnSpanFull(),
            TextInput::make('servers')->label(self::text('servers'))->helperText(self::text('servers_help'))->integer()->minValue(0)->maxValue(1000)->required(),
            self::giga('memory', 0)->label(self::text('memory_all'))->helperText(self::text('memory_none')),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('user.username')->label(self::text('user'))->searchable(),
                TextColumn::make('servers')->label(self::text('servers')),
                TextColumn::make('memory')->label(self::text('memory_all'))->formatStateUsing(fn (int $state) => $state ? Units::memory($state) : self::text('no_limit')),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->emptyStateIcon(TablerIcon::UserCog)
            ->emptyStateHeading(self::text('limits_empty'))
            ->emptyStateDescription(fn () => self::text(config('server-creator.servers') > 0 ? 'limits_empty_help' : 'limits_nobody', ['servers' => config('server-creator.servers')]));
    }

    public static function getPages(): array
    {
        return ['index' => ManageLimits::route('/')];
    }
}
