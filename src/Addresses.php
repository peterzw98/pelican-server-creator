<?php

namespace ServerCreator;

use App\Models\{Allocation, Server, User};
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\{Cache, RateLimiter};
use Illuminate\Support\Str;
use RuntimeException;
use ServerCreator\Models\Address;
use Throwable;

/**
 * Names for servers, which are optional. Without a provider nothing is asked, shown or changed here.
 * What the provider should have follows from the server each time, so a run can be repeated at any point.
 */
final class Addresses
{
    private const RESERVED = ['www', 'mail', 'smtp', 'imap', 'pop', 'pop3', 'mx', 'webmail', 'autodiscover', 'autoconfig', 'ftp', 'sftp', 'ssh', 'ns', 'ns1', 'ns2', 'ns3',
        'dns', 'api', 'admin', 'panel', 'pelican', 'wings', 'node', 'login', 'status', 'vpn', 'router', 'localhost'];

    public static function enabled(): bool
    {
        return config('server-creator.dns.provider') === 'ionos' && config('server-creator.dns.domain') && config('server-creator.dns.ionos_key');
    }

    /** @return string The full name, if it is allowed and no other server has it */
    public static function host(string $label, ?int $except = null): string
    {
        $label = strtolower(trim($label));
        $host = "$label.".config('server-creator.dns.domain');
        if (!preg_match('/^[a-z0-9]([a-z0-9-]{0,38}[a-z0-9])?$/D', $label) || str_starts_with($label, 'xn--')) {
            throw new Refusal('address');
        }
        if (in_array($label, self::RESERVED, true) || $host === config('server-creator.dns.target') || Address::where('host', $host)->whereKeyNot($except ?? 0)->exists()) {
            throw new Refusal('address_taken');
        }

        return $host;
    }

    public static function suggest(string $name): string
    {
        $base = trim(substr(Str::slug($name, '-', 'de'), 0, 32), '-') ?: 'server';
        for ($i = 1; $i < 50; $i++) {
            try {
                return strstr(self::host($label = $i > 1 ? "$base-$i" : $base), '.', true);
            } catch (Refusal) {
            }
        }

        return "$base-".strtolower(Str::random(6));
    }

    /** Records somebody else created at the provider. If it does not answer, this is checked again before anything is written. */
    public static function requireFree(string $host, array $own = []): void
    {
        $found = rescue(fn () => Ionos::records(Ionos::zone($host), $host), []);
        if (array_diff(array_column($found, 'id'), $own)) {
            throw new Refusal('address_taken');
        }
    }

    public static function claim(Server $server, string $host): void
    {
        try {
            Address::create(['server_id' => $server->id, 'host' => $host]);
        } catch (UniqueConstraintViolationException) {
            throw new Refusal('address_taken');
        }
    }

    /** Gives a server another name, or its first one. */
    public static function change(Server $server, User $user, string $label): void
    {
        Creator::changeable($server, $user);
        if (!self::enabled()) {
            throw new Refusal('address');
        }
        $address = Address::firstWhere('server_id', $server->id);
        $host = self::host($label, $address?->id);
        if (!RateLimiter::attempt("sc:address:$user->id", 10, fn () => true, 3600)) {
            throw new Refusal('address_often');
        }
        self::requireFree($host, array_column($address->records ?? [], 'id'));
        if (!$address) {
            self::claim($server, $host);
        } else {
            try {
                $address->update(['host' => $host]);
            } catch (UniqueConstraintViolationException) {
                throw new Refusal('address_taken');
            }
        }
        self::changed(Address::firstWhere('server_id', $server->id));
    }

    public static function changed(?Address $address): void
    {
        if ($address) {
            $address->update(['state' => 'pending']);
            SyncAddress::dispatch($address->id)->afterCommit();
        }
    }

    /** Runs right before a server is deleted, wherever that happens. */
    public static function forget(Server $server): void
    {
        if (!$address = Address::firstWhere('server_id', $server->id)) {
            return;
        }
        // The panel keeps the alias when it frees a port, and the next server would get it.
        self::freeAlias($address);
        if (!$address->records && !$address->archive_id) {
            // Also after a node refused the server, so that the name is free for the next try.
            $address->delete();

            return;
        }
        $address->update(['server_id' => null]);
        self::changed($address);
    }

    /** What failed before, and names nobody needs anymore. */
    public static function sweep(): void
    {
        if (self::enabled()) {
            Address::where('state', 'pending')
                ->orWhere(fn ($query) => $query->whereNull('server_id')->where(fn ($query) => $query->whereNull('archive_id')->orWhereHas('archive', fn ($query) => $query->whereNull('backup_id'))))
                ->oldest('updated_at')->limit(20)->pluck('id')->each(fn (int $id) => SyncAddress::dispatch($id));
        }
    }

    public static function sync(int $id): void
    {
        Cache::lock("sc:address:$id", 120)->block(30, function () use ($id) {
            $address = Address::with('server.node', 'server.allocation', 'server.egg', 'archive')->find($id);
            if (!$address) {
                return;
            }
            $server = $address->server;
            if (!$server || $address->alias !== $address->host || $address->allocation_id !== $server->allocation_id) {
                self::freeAlias($address);
            }
            if ($server || $address->records) {
                // Switched off, everything stays as it is until it is switched on again.
                if (!self::enabled()) {
                    return;
                }
                try {
                    self::write($address, $server ? self::wanted($server, $address->host) : []);
                } catch (Refusal) {
                    $address->update(['state' => 'taken', 'problem' => null]);

                    return;
                } catch (Throwable $e) {
                    report($e);
                    // Saved in any case, so that the next run starts with the others.
                    $address->forceFill(['problem' => self::problem($e), 'updated_at' => now()])->save();

                    return;
                }
            }
            if ($server) {
                self::setAlias($address, $server);
            } elseif (!$address->archive?->backup_id) {
                $address->delete();

                return;
            }
            $address->update(['state' => 'ready', 'problem' => null]);
        });
    }

    /** @return array{0: string, 1: array<string, string>} Key of a text and its values */
    public static function problem(Throwable $e): array
    {
        return match (true) {
            $e instanceof RequestException && in_array($e->response->status(), [401, 403], true) => ['key', []],
            $e instanceof DnsProblem => [$e->key, $e->replace],
            $e instanceof RequestException => ['other', ['text' => "IONOS {$e->response->status()}: ".Str::limit($e->response->body(), 200)]],
            default => ['other', ['text' => Str::limit($e->getMessage(), 200)]],
        };
    }

    public static function explain(array $problem): string
    {
        return trans("server-creator::strings.dns.$problem[0]", $problem[1]);
    }

    /** Whether players can leave out the port, because the game asks for it itself. */
    private static function findsPort(Server $server): bool
    {
        return Minecraft::kind($server->egg) !== null || in_array('eula', $server->egg->inherit_features ?? [], true);
    }

    private static function wanted(Server $server, string $host): array
    {
        $target = config('server-creator.dns.target') ?: $server->node->fqdn;
        if (filter_var($target, FILTER_VALIDATE_IP) || !$server->allocation) {
            throw new DnsProblem('target', ['target' => $target]);
        }
        $records = [['name' => $host, 'type' => 'CNAME', 'content' => $target, 'prio' => 0, 'ttl' => 300]];
        if (self::findsPort($server)) {
            // Weight, port and target. The priority has its own field.
            $records[] = ['name' => "_minecraft._tcp.$host", 'type' => 'SRV', 'content' => "0 {$server->allocation->port} $target", 'prio' => 0, 'ttl' => 300];
        }

        return $records;
    }

    private static function same(array $a, array $b): bool
    {
        return self::place($a) === self::place($b) && $a['content'] === $b['content'];
    }

    /** Enough to find an own record at the provider, which may write the content in another way. The name was free before. */
    private static function place(array $record): string
    {
        return strtolower(rtrim($record['name'], '.').' '.$record['type']);
    }

    private static function write(Address $address, array $wanted): void
    {
        $zones = [];
        $zone = function (string $name) use (&$zones) {
            return $zones[$name] ??= Ionos::zone($name);
        };
        $save = fn (array $records) => $address->update(['records' => array_values($records)]);

        // An earlier run did not get an answer, so the provider may or may not have these.
        foreach ($address->records as $index => $record) {
            if ($record['id'] === null) {
                $found = collect(Ionos::records($zone($record['name']), $record['name']))->first(fn ($other) => self::place($other) === self::place($record));
                $records = $address->records;
                $records[$index]['id'] = $found['id'] ?? false;
                $address->records = $records;
            }
        }
        $save(array_filter($address->records, fn ($record) => $record['id'] !== false));

        foreach ($address->records as $record) {
            if (!collect($wanted)->contains(fn ($other) => self::same($other, $record))) {
                Ionos::delete($zone($record['name']), $record['id']);
                $save(array_filter($address->records, fn ($other) => $other['id'] !== $record['id']));
            }
        }

        $missing = array_filter($wanted, fn ($record) => !collect($address->records)->contains(fn ($other) => self::same($other, $record)));
        if (!$missing) {
            return;
        }
        // Never next to records of somebody else.
        if (array_diff(array_column(Ionos::records($zone($address->host), $address->host), 'id'), array_column($address->records, 'id'))) {
            throw new Refusal('address_taken');
        }
        $kept = $address->records;
        $save([...$kept, ...array_map(fn ($record) => ['id' => null] + $record, $missing)]);
        $created = collect(Ionos::create($zone($address->host), array_values($missing)));
        $save([...$kept, ...array_map(fn ($record) => ['id' => $created->first(fn ($other) => self::place($other) === self::place($record))['id'] ?? null] + $record, $missing)]);
        if (in_array(null, array_column($address->records, 'id'), true)) {
            throw new RuntimeException('IONOS did not confirm all records');
        }
    }

    private static function setAlias(Address $address, Server $server): void
    {
        if ($address->alias === $address->host) {
            return;
        }
        // The old name was just taken off it.
        $server->allocation->refresh();
        $address->update(['allocation_id' => $server->allocation_id, 'alias' => $address->host, 'previous' => $server->allocation->ip_alias]);
        $server->allocation->update(['ip_alias' => $address->host, 'show_port' => !self::findsPort($server)]);
    }

    private static function freeAlias(Address $address): void
    {
        if ($address->alias !== null) {
            // An alias somebody changed by hand stays.
            Allocation::whereKey($address->allocation_id)->where('ip_alias', $address->alias)->update(['ip_alias' => $address->previous, 'show_port' => true]);
            $address->update(['allocation_id' => null, 'alias' => null, 'previous' => null]);
        }
    }
}
