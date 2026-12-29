<?php

namespace ServerCreator\Filament\App;

use App\Filament\Server\Pages\Console;
use Filament\Actions\Action;
use Filament\Forms\Components\{Radio, TextInput};
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use ServerCreator\{Archiver, Capacity, Refusal, Units};
use ServerCreator\Models\{Archive, Package};

final class ArchivePage extends Page
{
    protected static ?string $slug = 'archive';

    protected string $view = 'server-creator::archive';

    public static function canAccess(): bool
    {
        return user() && (Archive::of(user())->exists() || (CreateServer::canAccess() && config('server-creator.archives') > 0));
    }

    public function getTitle(): string
    {
        return self::text('title');
    }

    public function getSubheading(): string
    {
        return self::text('help');
    }

    private static function text(string $key, array $replace = []): string
    {
        return trans("server-creator::strings.archive.$key", $replace);
    }

    public function restoreAction(): Action
    {
        return Action::make('restore')->button()
            ->label(self::text('restore'))
            ->modalHeading(fn (array $arguments) => self::text('restore_title', ['name' => self::entry($arguments)?->name]))
            ->modalDescription(self::text('restore_help'))
            ->modalSubmitActionLabel(self::text('restore'))
            ->schema(function (array $arguments) {
                $archive = self::entry($arguments);
                $nodes = Capacity::nodes();
                $packages = Package::offered();
                $open = $packages->filter(fn (Package $package) => $archive && $package->disk >= $archive->disk && Capacity::slots($package, $nodes) > 0);

                return [Radio::make('package')->label(trans('server-creator::strings.create.package'))->required()
                    ->options($packages->map(fn (Package $package) => $package->name.', '.Units::memory($package->memory)))
                    ->descriptions($packages->map(fn (Package $package) => match (true) {
                        $open->has($package->id) => trans('server-creator::strings.create.size', ['cpu' => $package->cpu, 'disk' => Units::memory($package->disk)]),
                        $archive && $package->disk < $archive->disk => trans('server-creator::strings.package.disk'),
                        default => trans('server-creator::strings.notes.full'),
                    }))
                    ->disableOptionWhen(fn ($value) => !$open->has((int) $value))
                    ->default($open->has($archive?->package_id) ? $archive->package_id : $open->keys()->first())];
            })
            ->action(function (array $arguments, array $data) {
                $server = self::attempt(fn () => Archiver::restore(user(), (int) ($arguments['id'] ?? 0), (int) $data['package']));
                if ($server) {
                    $this->redirect(Console::getUrl(panel: 'server', tenant: $server));
                }
            });
    }

    public function deleteAction(): Action
    {
        return Action::make('delete')->button()
            ->label(trans('server-creator::strings.package.delete'))
            ->color('danger')->outlined()
            ->modalHeading(fn (array $arguments) => self::text('delete_title', ['name' => self::entry($arguments)?->name]))
            ->modalDescription(self::text('delete_help'))
            ->modalSubmitActionLabel(trans('server-creator::strings.package.delete_now'))
            ->schema(fn (array $arguments) => [TextInput::make('confirm')->label(trans('server-creator::strings.package.confirm', ['name' => $name = self::entry($arguments)?->name]))
                ->required()->in([$name])->validationMessages(['in' => trans('server-creator::strings.package.confirm_wrong')])->autocomplete(false)])
            ->action(fn (array $arguments) => self::attempt(fn () => Archiver::delete(user(), (int) ($arguments['id'] ?? 0)), self::text('deleted')));
    }

    public function cancelAction(): Action
    {
        return Action::make('cancel')->button()->label(self::text('cancel'))->color('gray')->requiresConfirmation()->modalDescription(self::text('cancel_help'))
            ->modalSubmitActionLabel(self::text('cancel'))
            ->action(fn (array $arguments) => self::attempt(fn () => Archiver::cancel(user(), (int) ($arguments['id'] ?? 0)), self::text('cancelled')));
    }

    private static function entry(array $arguments): ?Archive
    {
        return Archive::of(user())->find((int) ($arguments['id'] ?? 0));
    }

    public static function attempt(callable $do, ?string $done = null): mixed
    {
        try {
            $result = $do();
        } catch (Refusal $e) {
            Notification::make()->danger()->title($e->getMessage())->send();

            return null;
        }
        if ($done) {
            Notification::make()->success()->title($done)->send();
        }

        return $result;
    }

    protected function getViewData(): array
    {
        return ['archives' => Archive::of(user())->latest('id')->get()];
    }
}
