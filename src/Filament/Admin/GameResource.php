<?php

namespace ServerCreator\Filament\Admin;

use App\Enums\TablerIcon;
use App\Models\Egg;
use BackedEnum;
use Closure;
use Filament\Actions\{Action, CreateAction, DeleteAction, EditAction};
use Filament\Forms\Components\{KeyValue, Select, TextInput, Toggle};
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\{Get, Set};
use Filament\Schemas\Schema;
use Filament\Tables\Columns\{ImageColumn, TextColumn, ToggleColumn};
use Filament\Tables\Table;
use ServerCreator\{Minecraft, Units};
use ServerCreator\Models\Game;

final class GameResource extends Resource
{
    use Grouped;

    protected static ?string $model = Game::class;

    protected static ?string $slug = 'server-creator/games';

    protected static string|BackedEnum|null $navigationIcon = TablerIcon::DeviceGamepad2;

    public static function getModelLabel(): string
    {
        return self::text('game');
    }

    public static function getPluralModelLabel(): string
    {
        return self::text('games');
    }

    /** @return Action[] */
    public static function headerActions(): array
    {
        return [
            Action::make('minecraft')->button()
                ->label(self::text('minecraft'))
                ->color('gray')
                ->visible(fn () => self::canCreate() && self::lacking())
                ->action(function () {
                    abort_unless(self::canCreate(), 403);
                    $added = self::lacking();
                    foreach ($added as $entry) {
                        Game::create($entry + ['group' => 'Minecraft', 'sort' => (int) Game::max('sort') + 1]);
                    }
                    Notification::make()->title(self::text('minecraft_added', ['names' => implode(', ', array_column($added, 'name'))]))->success()->send();
                }),
            CreateAction::make()->createAnother(false),
        ];
    }

    /** @return array<int, array<string, mixed>> Kinds of Minecraft servers that are not offered yet */
    private static function lacking(): array
    {
        $entries = [];
        foreach (Minecraft::kinds() as $kind => $name) {
            $egg = rescue(fn () => \MinecraftManager\NewServer::egg($kind), null, false);
            if ($egg && !Game::where('egg_id', $egg->id)->exists()) {
                $modded = in_array($kind, ['fabric', 'quilt', 'forge', 'neoforge'], true);
                $entries[] = ['name' => $name, 'description' => self::text("kinds.$kind"), 'egg_id' => $egg->id, 'memory' => Units::fromGiga($modded ? 4 : 2)];
            }
        }
        if ($entries && !Game::whereNull('egg_id')->exists() && array_intersect(array_keys(Minecraft::kinds()), ['fabric', 'quilt', 'forge', 'neoforge'])) {
            $entries[] = ['name' => self::text('modpack'), 'description' => self::text('kinds.modpack'), 'egg_id' => null, 'memory' => Units::fromGiga(4)];
        }

        return $entries;
    }

    private static function software(mixed $egg): bool
    {
        return $egg && ($egg = Egg::find($egg)) && Minecraft::kind($egg);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns()->components([
            Select::make('egg_id')->label(self::text('egg'))->helperText(self::text('egg_help'))
                ->options(fn () => Egg::orderBy('name')->pluck('name', 'id'))->searchable()->live()->columnSpanFull()
                // The entry for modpacks has no egg.
                ->hidden(fn (?Game $record) => $record && !$record->egg_id)
                ->required()
                ->afterStateUpdated(function ($state, Set $set, Get $get) {
                    $egg = Egg::with('variables')->find($state);
                    if (!$egg) {
                        return;
                    }
                    $set('name', $egg->name);
                    $set('group', $get('group') ?: $egg->name);
                    $set('asks', array_values(array_intersect(Game::missing($egg, [], []), Game::editable($egg)->pluck('env_variable')->all())));
                }),
            TextInput::make('group')->label(self::text('group_name'))->helperText(self::text('group_help'))->required()->maxLength(60)
                ->datalist(fn () => Game::distinct()->orderBy('group')->pluck('group')->all()),
            TextInput::make('name')->label(self::text('name'))->required()->maxLength(60),
            TextInput::make('description')->label(self::text('description'))->maxLength(120)->dehydrateStateUsing(fn ($state) => (string) $state)->columnSpanFull(),
            self::giga('memory', .25)->helperText(self::text('memory_help')),
            Toggle::make('enabled')->label(self::text('enabled'))->default(true)->inline(false),
            Select::make('asks')->label(self::text('asks'))->helperText(self::text('asks_help'))->multiple()->columnSpanFull()
                ->options(fn (Get $get) => ($egg = Egg::with('variables')->find($get('egg_id'))) ? Game::editable($egg)->pluck('name', 'env_variable') : [])
                ->visible(fn (Get $get) => $get('egg_id') && !self::software($get('egg_id')))
                ->rule(fn (Get $get) => function (string $attribute, mixed $value, Closure $fail) use ($get) {
                    $egg = Egg::with('variables')->find($get('egg_id'));
                    if ($egg && $missing = Game::missing($egg, (array) $value, (array) $get('preset'))) {
                        $fail(self::text('missing', ['names' => implode(', ', $missing)]));
                    }
                }),
            KeyValue::make('preset')->label(self::text('preset'))->helperText(self::text('preset_help'))->keyLabel(self::text('variable'))->valueLabel(self::text('value'))
                ->default([])->dehydrateStateUsing(fn ($state) => (object) array_filter((array) $state, fn ($value) => $value !== null && $value !== ''))->columnSpanFull()
                ->visible(fn (Get $get) => (bool) $get('egg_id')),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('egg'))
            ->defaultSort('sort')
            ->reorderable('sort')
            ->paginated(false)
            ->columns([
                ImageColumn::make('icon')->label('')->imageSize(32)->state(fn (Game $game) => $game->egg?->icon),
                TextColumn::make('group')->label(self::text('group_name')),
                TextColumn::make('name')->label(self::text('name'))->description(fn (Game $game) => $game->description ?: null)->wrap(),
                TextColumn::make('egg.name')->label(self::text('egg'))->placeholder('–')->visibleFrom('md'),
                TextColumn::make('memory')->label(self::text('memory'))->formatStateUsing(fn (int $state) => Units::memory($state)),
                ToggleColumn::make('enabled')->label(self::text('enabled'))->disabled(fn (Game $game) => !self::canEdit($game)),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->emptyStateIcon(TablerIcon::DeviceGamepad2)
            ->emptyStateHeading(self::text('games_empty'))
            ->emptyStateDescription(self::text('games_empty_help'));
    }

    public static function getPages(): array
    {
        return ['index' => ManageGames::route('/')];
    }
}
