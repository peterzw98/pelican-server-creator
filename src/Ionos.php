<?php

namespace ServerCreator;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\{Cache, Http};
use RuntimeException;

/**
 * DNS at IONOS. Only ever adds records and removes single ones by their id: PUT and PATCH on a zone replace records of the user.
 *
 * @see https://developer.hosting.ionos.de/docs/dns
 */
final class Ionos
{
    private const API = 'https://api.hosting.ionos.com/dns/v1';

    private static function send(string $method, string $path, array $options = [], ?string $key = null): Response
    {
        return Http::withHeaders(['X-API-Key' => $key ?? config('server-creator.dns.ionos_key')])->acceptJson()->withoutRedirecting()
            ->connectTimeout(5)->timeout(15)->send($method, self::API.$path, $options);
    }

    /** @return string Id of the zone a name belongs to. @param  ?string  $key  A new key, which is always asked for real */
    public static function zone(string $host, ?string $key = null): string
    {
        $load = fn () => self::send('GET', '/zones', key: $key)->throw()->json();
        $zone = collect($key ? $load() : Cache::remember('sc:zones:'.hash('sha256', config('server-creator.dns.ionos_key')), 300, $load))
            ->filter(fn ($zone) => is_string($zone['name'] ?? null) && ($host === $zone['name'] || str_ends_with($host, ".{$zone['name']}")))
            ->sortByDesc(fn ($zone) => strlen($zone['name']))->first();

        return $zone['id'] ?? throw new DnsProblem('zone', ['host' => $host]);
    }

    /** @return array<int, array{id: string, name: string, type: string, content: string}> Records of a name and of everything below it */
    public static function records(string $zone, string $host): array
    {
        $records = self::send('GET', '/zones/'.rawurlencode($zone), ['query' => ['suffix' => $host]])->throw()->json('records');
        if (!is_array($records)) {
            // Taken as "no records", this would hide that a name is in use.
            throw new RuntimeException('Unexpected answer from IONOS');
        }

        return array_values(array_filter($records, fn ($record) => strtolower($record['name']) === $host || str_ends_with(strtolower($record['name']), ".$host")));
    }

    /** @return array<int, array{id: string, name: string, type: string, content: string}> */
    public static function create(string $zone, array $records): array
    {
        return self::send('POST', '/zones/'.rawurlencode($zone).'/records', ['json' => $records])->throw()->json() ?? [];
    }

    public static function delete(string $zone, string $id): void
    {
        $answer = self::send('DELETE', '/zones/'.rawurlencode($zone).'/records/'.rawurlencode($id));
        if ($answer->status() !== 404) {
            $answer->throw();
        }
    }
}
