<?php

namespace ServerCreator\Filament\Server;

use App\Enums\TablerIcon;
use App\Filament\App\Resources\Servers\Pages\ListServers;
use App\Models\Server;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use ServerCreator\{Addresses, Archiver, Creator, InstallPack, Units};
use ServerCreator\Filament\App\ArchivePage;
use ServerCreator\Models\{Address, Creation, Package};

/** Size and existence of a server. Only for its owner, and only if it was created with this plugin. */
final class PackagePage extends Page
{
    protected static ?string $slug = 'package';

    protected static string|BackedEnum|null $navigationIcon = TablerIcon::Package;

    protected static ?int $navigationSort = 90;

    protected string $view = 'server-creator::package';

    public static function canAccess(): bool
    {
        $server = Filament::getTenant();

        // A server whose installation failed can still be deleted here.
        return $server instanceof Server && Creation::owned($server, user()) && (!$server->isInConflictState() || $server->isFailedInstall());
    }

    public static function getNavigationLabel(): string
    {
        return self::text('title');
    }

    public function getTitle(): string
    {
        return self::text('title');
    }

    private static function text(string $key, array $replace = []): string
    {
        return trans("server-creator::strings.package.$key", $replace);
    }

    private static function server(): Server
    {
        abort_unless(self::canAccess(), 403);

        return Filament::getTenant();
    }

    public function resizeAction(): Action
    {
        return Action::make('resize')->button()->requiresConfirmation()
            ->modalHeading(fn (array $arguments) => self::text('resize_title', ['name' => Package::offered()->get((int) ($arguments['id'] ?? 0))?->name]))
            ->modalDescription(self::text('resize_help'))
            ->modalSubmitActionLabel(self::text('resize'))
            ->action(fn (array $arguments) => ArchivePage::attempt(fn () => Creator::resize(self::server(), user(), (int) ($arguments['id'] ?? 0)), self::text('resized')));
    }

    public function addressAction(): Action
    {
        return Action::make('address')->button()->label(self::text('address_change'))->color('gray')
            ->modalHeading(self::text('address_change'))->modalDescription(self::text('address_warning'))->modalSubmitActionLabel(self::text('address_save'))
            ->schema(fn () => [TextInput::make('label')->label(self::text('address'))->required()->maxLength(40)->suffix('.'.config('server-creator.dns.domain'))->autocomplete(false)
                ->default(fn () => ($host = Address::firstWhere('server_id', self::server()->id)?->host) ? strstr($host, '.', true) : Addresses::suggest(self::server()->name))])
            ->action(fn (array $data) => ArchivePage::attempt(function () use ($data) {
                Addresses::change(self::server(), user(), $data['label']);

                return true;
            }, self::text('address_saved')));
    }

    public function archiveAction(): Action
    {
        return Action::make('archive')->button()->label(self::text('archive'))->color('gray')->requiresConfirmation()
            ->modalHeading(self::text('archive_title'))->modalDescription(self::text('archive_confirm'))->modalSubmitActionLabel(self::text('archive'))
            ->action(function () {
                $done = ArchivePage::attempt(function () {
                    Archiver::store(self::server(), user());

                    return true;
                }, self::text('archive_started'));
                if ($done) {
                    $this->redirect(ArchivePage::getUrl(panel: 'app'));
                }
            });
    }

    public function deleteAction(): Action
    {
        return Action::make('delete')->button()->label(self::text('delete'))->color('danger')->outlined()
            ->modalHeading(self::text('delete_title'))->modalDescription(self::text('delete_help'))->modalSubmitActionLabel(self::text('delete_now'))
            ->schema(fn () => [TextInput::make('confirm')->label(self::text('confirm', ['name' => self::server()->name]))->required()->in([self::server()->name])
                ->validationMessages(['in' => self::text('confirm_wrong')])->autocomplete(false)])
            ->action(function () {
                $done = ArchivePage::attempt(function () {
                    Creator::delete(self::server(), user());

                    return true;
                }, self::text('deleted'));
                if ($done) {
                    $this->redirect(ListServers::getUrl(panel: 'app'));
                }
            });
    }

    public function retry(): void
    {
        $creation = Creation::owned(self::server(), user());
        if ($creation?->state === 'failed') {
            $creation->update(['state' => 'waiting', 'problem' => null]);
            InstallPack::dispatch($creation->id);
        }
    }

    protected function getViewData(): array
    {
        $server = self::server();
        $bytes = $server->retrieveResources()['disk_bytes'] ?? null;
        $failed = $server->isFailedInstall();

        return [
            'server' => $server,
            'creation' => $creation = Creation::owned($server, user()),
            'used' => is_numeric($bytes) ? Units::memory((int) round($bytes / Units::step() ** 2)) : null,
            'plans' => $failed ? collect() : Package::offered()->map(function (Package $package) use ($server, $creation) {
                $current = $creation->package_id === $package->id;

                return ['package' => $package, 'current' => $current, 'obstacle' => $current ? null : Creator::obstacle($server, user(), $package)];
            }),
            'addresses' => !$failed && Addresses::enabled(),
            'address' => Address::firstWhere('server_id', $server->id),
            'archivable' => !$failed && config('server-creator.archives') > 0,
            'archive_obstacle' => $failed ? null : Archiver::obstacle($server, user()),
        ];
    }
}
