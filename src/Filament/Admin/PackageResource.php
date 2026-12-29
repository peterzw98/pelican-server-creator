<?php

namespace ServerCreator\Filament\Admin;

use App\Enums\TablerIcon;
use BackedEnum;
use Filament\Actions\{Action, CreateAction, DeleteAction, EditAction};
use Filament\Forms\Components\{TextInput, Toggle};
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\{TextColumn, ToggleColumn};
use Filament\Tables\Table;
use ServerCreator\{Capacity, Units};
use ServerCreator\Models\Package;

final class PackageResource extends Resource
{
    use Grouped;

    protected static ?string $model = Package::class;

    protected static ?string $slug = 'server-creator/packages';

    protected static string|BackedEnum|null $navigationIcon = TablerIcon::Package;

    public static function getModelLabel(): string
    {
        return self::text('package');
    }

    public static function getPluralModelLabel(): string
    {
        return self::text('packages');
    }

    /** @return Action[] */
    public static function headerActions(): array
    {
        return [
            Action::make('examples')->button()->label(self::text('examples'))->color('gray')
                ->visible(fn () => self::canCreate() && !Package::exists())
                ->action(function () {
                    abort_unless(self::canCreate() && !Package::exists(), 403);
                    foreach (['small' => [4, 150, 15, 1], 'medium' => [6, 200, 30, 2], 'large' => [10, 300, 60, 3], 'huge' => [16, 400, 100, 3]] as $key => [$memory, $cpu, $disk, $backups]) {
                        Package::create(['name' => self::text("sizes.$key"), 'memory' => Units::fromGiga($memory), 'cpu' => $cpu, 'disk' => Units::fromGiga($disk), 'backup_limit' => $backups]);
                    }
                }),
            CreateAction::make()->createAnother(false),
        ];
    }

    public static function form(Schema $schema): Schema
    {
        $count = fn (string $name) => TextInput::make($name)->label(self::text($name))->integer()->minValue(0)->maxValue(1000)->default(0)->required();

        return $schema->columns(3)->components([
            TextInput::make('name')->label(self::text('name'))->required()->maxLength(40)->columnSpan(2),
            Toggle::make('enabled')->label(self::text('enabled'))->default(true)->inline(false),
            self::giga('memory'),
            TextInput::make('cpu')->label(self::text('cpu'))->helperText(self::text('cpu_help'))->integer()->minValue(10)->maxValue(100000)->suffix('%')->required(),
            self::giga('disk', 1),
            $count('backup_limit'), $count('database_limit'), $count('allocation_limit'),
        ]);
    }

    public static function table(Table $table): Table
    {
        $nodes = null;

        return $table->defaultSort('memory')->paginated(false)
            ->columns([
                TextColumn::make('name')->label(self::text('name')),
                TextColumn::make('memory')->label(self::text('memory'))->formatStateUsing(fn (int $state) => Units::memory($state)),
                TextColumn::make('cpu')->label(self::text('cpu'))->suffix(' %'),
                TextColumn::make('disk')->label(self::text('disk'))->formatStateUsing(fn (int $state) => Units::memory($state)),
                TextColumn::make('slots')->label(self::text('slots'))->badge()->color(fn ($state) => $state > 0 ? 'success' : 'warning')
                    ->state(function (Package $package) use (&$nodes) {
                        return Capacity::slots($package, $nodes ??= Capacity::nodes());
                    }),
                ToggleColumn::make('enabled')->label(self::text('enabled'))->disabled(fn (Package $package) => !self::canEdit($package)),
            ])
            ->recordActions([EditAction::make()->modalDescription(self::text('package_edit')), DeleteAction::make()->modalDescription(self::text('package_delete'))])
            ->emptyStateIcon(TablerIcon::Package)
            ->emptyStateHeading(self::text('packages_empty'))
            ->emptyStateDescription(self::text('packages_empty_help'));
    }

    public static function getPages(): array
    {
        return ['index' => ManagePackages::route('/')];
    }
}
