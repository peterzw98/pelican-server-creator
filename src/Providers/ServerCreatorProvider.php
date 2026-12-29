<?php

namespace ServerCreator\Providers;

use App\Enums\{HeaderActionPosition, HeaderWidgetPosition, TablerIcon};
use App\Events\Server\{BackupCompleted, Installed};
use App\Filament\App\Resources\Servers\Pages\ListServers;
use App\Models\{Role, ServerRestore};
use Filament\Actions\Action;
use App\Models\Server;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\{Artisan, Cache, Event, Gate};
use Illuminate\Support\ServiceProvider;
use ServerCreator\Filament\App\{CreateServer, Overview};
use ServerCreator\{Addresses, FinishArchive, InstallPack};
use ServerCreator\Models\{Address, Archive, Creation, Game, Limit, Package};
use ServerCreator\Policies\AdminPolicy;

final class ServerCreatorProvider extends ServiceProvider
{
    private const RELEASE = '1.0.0';

    public function register(): void
    {
        ListServers::registerCustomHeaderActions(HeaderActionPosition::Before, Action::make('create_server')->button()
            ->label(fn () => trans('server-creator::strings.create.title'))
            ->icon(TablerIcon::Plus)
            ->url(fn () => CreateServer::getUrl(panel: 'app'))
            ->visible(fn () => CreateServer::canAccess()));
        ListServers::registerCustomHeaderWidgets(HeaderWidgetPosition::After, Overview::class);
        Role::registerCustomDefaultPermissions('serverCreator');
        Role::registerCustomModelIcon('serverCreator', TablerIcon::CubePlus);
    }

    public function boot(): void
    {
        foreach ([Game::class, Package::class, Limit::class] as $model) {
            Gate::policy($model, AdminPolicy::class);
        }
        Event::listen(function (Installed $event) {
            $creation = $event->successful ? Creation::where('server_id', $event->server->id)->where('state', 'waiting')->first() : null;
            if ($creation) {
                InstallPack::dispatch($creation->id)->delay(5);
            }
        });
        Event::listen(function (BackupCompleted $event) {
            if ($archive = Archive::firstWhere('backup_id', $event->backup->id)) {
                // The node is still waiting for the answer, and others are told about the backup first.
                FinishArchive::dispatch($archive->id)->delay(15);
            }
        });
        ServerRestore::updated(function (ServerRestore $restore) {
            if ($restore->wasChanged('status') && in_array($restore->status, [ServerRestore::STATUS_COMPLETED, ServerRestore::STATUS_FAILED], true)
                && $archive = Archive::where('server_id', $restore->server_id)->where('restoring', true)->first()) {
                FinishArchive::dispatch($archive->id)->delay(5);
            }
        });
        Server::deleting(fn (Server $server) => Addresses::forget($server));
        Server::updated(function (Server $server) {
            if ($server->wasChanged('allocation_id')) {
                Addresses::changed(Address::firstWhere('server_id', $server->id));
            }
        });
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->call(fn () => Addresses::sweep())->everyFiveMinutes()->name('server-creator:addresses')->onOneServer());
        // Workers keep the old code and settings in memory until they are restarted.
        if (!$this->app->runningInConsole()) {
            rescue(function () {
                $current = hash('sha256', serialize([self::RELEASE, config('server-creator')]));
                if (Cache::get('sc:installed') !== $current) {
                    Cache::forever('sc:installed', $current);
                    Artisan::call('queue:restart');
                }
            });
        }
    }
}
