<?php

namespace ServerCreator;

use App\Enums\{ContainerStatus, ServerState};
use App\Extensions\BackupAdapter\BackupAdapterService;
use App\Models\{Backup, BackupHost, Server, ServerRestore, User};
use App\Repositories\Daemon\DaemonServerRepository;
use App\Services\Backups\{DeleteBackupService, RestoreSource, ServerConfigExporterService, ServerRestoreService};
use App\Services\Servers\ServerDeletionService;
use Closure;
use Filament\Notifications\Notification;
use Illuminate\Http\Client\{ConnectionException, RequestException};
use Illuminate\Support\Facades\{Cache, DB};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use ServerCreator\Models\{Address, Archive, Creation, Package};
use Throwable;

/**
 * Puts servers away and brings them back. The files are only ever deleted in one place after they arrived in the other:
 * the server after its backup is complete, the backup after it was restored.
 */
final class Archiver
{
    /** @return ?string Why a server cannot be put away */
    public static function obstacle(Server $server, User $user): ?string
    {
        return match (true) {
            config('server-creator.archives') < 1 => 'off',
            Archive::of($user)->count() >= config('server-creator.archives') => 'many',
            // Their content is not part of a backup and would be lost.
            $server->databases()->exists() => 'databases',
            Creation::where('server_id', $server->id)->whereNotNull('state')->exists() => 'waiting',
            $server->backups()->whereNull('completed_at')->exists() => 'backup',
            default => null,
        };
    }

    public static function store(Server $server, User $user): void
    {
        Creator::alone(function () use ($server, $user) {
            $server->refresh();
            $creation = Creator::changeable($server, $user);
            if ($obstacle = self::obstacle($server, $user)) {
                throw new Refusal("archive_$obstacle", ['limit' => config('server-creator.archives')]);
            }
            $host = $server->node->backupHosts()->first() ?? BackupHost::doesntHave('nodes')->first() ?? throw new Refusal('archive_host');
            // Older nodes delete the backups together with the server.
            if ($host->schema === 'wings') {
                $version = $server->node->systemInformation()['version'] ?? throw new Refusal('node');
                if (version_compare($version, '1.0.0', '<')) {
                    throw new Refusal('archive_wings');
                }
            }
            self::requireOffline($server);
            $used = $server->retrieveResources()['disk_bytes'] ?? null;

            $archive = null;
            try {
                // Nobody may change the files anymore once the backup has started. The panel and the node both respect this state.
                self::state($server, ServerState::Suspended);
                self::requireOffline($server);
                [$archive, $backup] = DB::transaction(function () use ($server, $user, $creation, $host, $used) {
                    // The panel's own way needs a free backup slot, or removes an older backup for it.
                    $backup = Backup::create(['server_id' => $server->id, 'server_uuid' => $server->uuid, 'node_id' => $server->node_id, 'uuid' => (string) Str::uuid(),
                        'name' => trans('server-creator::strings.archive.backup', ['name' => $server->name]), 'ignored_files' => [], 'backup_host_id' => $host->id,
                        'is_locked' => true, 'is_scheduled' => false, 'pelican_config' => app(ServerConfigExporterService::class)->handle($server)]);

                    $archive = Archive::create(['user_id' => $user->id, 'server_id' => $server->id, 'backup_id' => $backup->id, 'egg_id' => $server->egg_id,
                        'package_id' => $creation->package_id, 'name' => $server->name,
                        'disk' => is_numeric($used) && $used > 0 ? (int) ceil($used / Units::step() ** 2) : $server->disk,
                        'settings' => ['image' => $server->image, 'startup' => $server->startup, 'environment' => $server->variables()->get()
                            ->mapWithKeys(fn ($variable) => [$variable->env_variable => (string) ($variable->server_value ?? $variable->default_value)])->all()]]);
                    // The name stays taken as long as the server can come back.
                    Address::where('server_id', $server->id)->update(['archive_id' => $archive->id]);

                    return [$archive, $backup];
                });
                app(BackupAdapterService::class)->get($host->schema)->createBackup($backup);
            } catch (Throwable $e) {
                rescue(fn () => $archive ? self::release($archive) : self::state($server, null));
                if ($e instanceof Refusal) {
                    throw $e;
                }
                report($e);
                throw new Refusal('node');
            }
        });
    }

    private static function requireOffline(Server $server): void
    {
        Cache::forget("servers.$server->uuid.status");
        // No answer from the node counts as missing, which is not the same as switched off.
        if ($server->retrieveStatus() !== ContainerStatus::Offline) {
            throw new Refusal('archive_running');
        }
    }

    /** Gives the server back to its owner as it was. */
    private static function release(Archive $archive): void
    {
        // Without the node this fails, and the entry stays so that it can be repeated.
        self::state($archive->server, null);
        $archive->delete();
        if ($backup = $archive->backup) {
            $backup->update(['is_locked' => false]);
            // One that is still running stays in the list of backups, where the owner can delete it.
            if ($backup->completed_at) {
                rescue(fn () => app(DeleteBackupService::class)->handle($backup));
            }
        }
    }

    private static function state(Server $server, ?ServerState $state): void
    {
        $server->update(['status' => $state]);
        app(DaemonServerRepository::class)->setServer($server)->sync();
    }

    /** For a backup that never ends, for example after the node was restarted. */
    public static function cancel(User $user, int $id): void
    {
        self::own($user, $id, function (Archive $archive) {
            if (!$archive->server_id || $archive->restoring) {
                throw new Refusal('archive_state');
            }
            try {
                self::release($archive);
            } catch (ConnectionException|RequestException $e) {
                report($e);
                throw new Refusal('node');
            }
        });
    }

    public static function restore(User $user, int $id, int $package): Server
    {
        $package = Package::offered()->get($package) ?? throw new Refusal('package');
        Creator::checkLimit($user, $package->memory);
        Creator::throttle($user);

        return self::own($user, $id, function (Archive $archive) use ($user, $package) {
            if (!$archive->stored()) {
                throw new Refusal('archive_state');
            }
            if ($package->disk < $archive->disk) {
                throw new Refusal('resize_disk');
            }
            if (!$archive->egg_id) {
                throw new Refusal('archive_egg');
            }
            try {
                $server = Creator::place($user, $package, $archive->name, $archive->settings + ['egg_id' => $archive->egg_id, 'skip_scripts' => true, 'start_on_completion' => false],
                    function (Server $server) use ($archive, $package) {
                        Creation::create(['server_id' => $server->id, 'package_id' => $package->id]);
                        app(ServerRestoreService::class)->create($server, RestoreSource::backup($archive->backup), false);
                        // If the node refuses, the panel deletes the server, which frees the entry again.
                        $archive->fill(['server_id' => $server->id, 'restoring' => true, 'problem' => null])->save();
                        Address::where('archive_id', $archive->id)->update(['server_id' => $server->id]);
                    });
                Addresses::changed(Address::firstWhere('server_id', $server->id));

                return $server;
            } catch (ValidationException $e) {
                report($e);
                throw new Refusal('archive_egg');
            }
        });
    }

    public static function delete(User $user, int $id): void
    {
        self::own($user, $id, function (Archive $archive) {
            if ($archive->server_id) {
                throw new Refusal('archive_state');
            }
            self::discard($archive);
        });
    }

    private static function discard(Archive $archive): void
    {
        if ($backup = $archive->backup) {
            $backup->update(['is_locked' => false]);
            try {
                app(DeleteBackupService::class)->handle($backup);
            } catch (Throwable $e) {
                $backup->update(['is_locked' => true]);
                report($e);
                throw new Refusal('node');
            }
        }
        $address = Address::where('archive_id', $archive->id)->whereNull('server_id')->first();
        $archive->delete();
        Addresses::changed($address);
    }

    /** Runs in the queue after the node reported the end of a backup or a restore. Can be repeated at any point. */
    public static function finish(int $id): void
    {
        self::locked($id, function () use ($id) {
            $archive = Archive::with('server', 'backup')->find($id);
            if (!$archive?->server) {
                return;
            }
            app()->setLocale($archive->user->language ?? config('app.locale'));
            $archive->restoring ? self::finishRestore($archive) : self::finishStore($archive);
        });
    }

    private static function finishStore(Archive $archive): void
    {
        $server = $archive->server;
        $backup = $archive->backup;
        if ($backup && !$backup->completed_at) {
            return;
        }
        // Somebody lifted the state that protects the files, so the backup may be older than they are.
        if (!$backup?->is_successful || $backup->bytes < 1 || !$backup->checksum || !$server->isSuspended()) {
            self::release($archive);
            self::tell($archive, 'store_failed', 'danger');

            return;
        }
        app(ServerDeletionService::class)->keepBackups()->handle($server);
        // The panel keeps all backups of the server, but only one of them can be reached from here.
        Backup::whereNull('server_id')->where('server_uuid', $server->uuid)->whereKeyNot($backup->id)->get()->each(fn (Backup $other) => rescue(function () use ($other) {
            $other->update(['is_locked' => false]);
            app(DeleteBackupService::class)->handle($other);
        }));
        self::tell($archive, 'stored', 'success');
    }

    private static function finishRestore(Archive $archive): void
    {
        $restore = ServerRestore::where('server_id', $archive->server_id)->latest('id')->first();
        if ($restore?->status === ServerRestore::STATUS_COMPLETED) {
            if ($archive->backup?->server_uuid) {
                Minecraft::moved($archive->backup->server_uuid, $archive->server->uuid);
            }
            self::discard($archive);
        } elseif ($restore?->status === ServerRestore::STATUS_FAILED) {
            // The new server has none or only a part of the files. Everything is still in the backup.
            app(ServerDeletionService::class)->handle($archive->server);
            $archive->refresh()->update(['restoring' => false, 'problem' => trans('server-creator::strings.archive.restore_failed')]);
        }
    }

    private static function tell(Archive $archive, string $key, string $status): void
    {
        Notification::make()->status($status)->title(trans("server-creator::strings.archive.$key", ['name' => $archive->name]))->sendToDatabase($archive->user);
    }

    private static function own(User $user, int $id, Closure $do): mixed
    {
        return self::locked($id, fn () => $do(Archive::of($user)->find($id) ?? throw new Refusal('archive_state')));
    }

    private static function locked(int $id, Closure $do): mixed
    {
        $lock = Cache::lock("sc:archive:$id", 180);
        if (!$lock->get()) {
            throw new Refusal('busy');
        }
        try {
            return $do();
        } finally {
            $lock->release();
        }
    }
}
