<?php

namespace ServerCreator;

use App\Models\{Egg, Server, User};
use DomainException;
use Illuminate\Support\Facades\Cache;
use MinecraftManager\NewServer;
use Throwable;

/** Everything about Minecraft comes from the Minecraft Manager. Without it Minecraft eggs are offered like any other egg. */
final class Minecraft
{
    public static function available(): bool
    {
        return class_exists(NewServer::class);
    }

    /** @return array<string, string> */
    public static function kinds(): array
    {
        return self::available() ? NewServer::kinds() : [];
    }

    public static function kind(Egg $egg): ?string
    {
        return self::available() ? NewServer::kind($egg) : null;
    }

    /** @return string[] Empty if the vendor cannot be reached, which is remembered for a moment so that the page stays usable */
    public static function versions(string $kind): array
    {
        return self::remember("versions:$kind", fn () => NewServer::games($kind), 600) ?? [];
    }

    /** @return array<string, array<string, mixed>>|null */
    public static function packs(string $query, bool $curseforge): ?array
    {
        return self::remember('packs:'.(int) $curseforge.':'.hash('sha256', mb_strtolower(trim($query))), fn () => NewServer::packs(trim($query), $curseforge), 300);
    }

    public static function curseforge(): bool
    {
        return self::available() && NewServer::curseforge();
    }

    /** @return array{title?: string, kind?: string, game?: string, build?: string, mods?: int, problem?: string} */
    public static function pack(string $id): array
    {
        return self::remember('pack:'.app()->getLocale().':'.hash('sha256', $id), function () use ($id) {
            try {
                return NewServer::pack($id);
            } catch (DomainException $e) {
                return ['problem' => $e->getMessage()];
            }
        }, 600) ?? ['problem' => trans('server-creator::strings.refusal.catalog')];
    }

    public static function settings(string $kind, string $game, ?string $build = null, ?Egg $egg = null): array
    {
        try {
            return NewServer::settings($kind, $game, $build, $egg);
        } catch (DomainException $e) {
            throw new Refusal('software', ['reason' => $e->getMessage()]);
        } catch (Throwable $e) {
            report($e);
            throw new Refusal('catalog');
        }
    }

    public static function install(Server $server, User $user, string $pack): void
    {
        NewServer::install($server, $user, $pack);
    }

    public static function busy(Server $server): bool
    {
        return self::available() && NewServer::busy($server);
    }

    /** The files of a deleted server are now on another one. */
    public static function moved(string $from, string $to): void
    {
        if (self::available()) {
            NewServer::moved($from, $to);
        }
    }

    private static function remember(string $key, callable $load, int $seconds): ?array
    {
        $entry = Cache::get("sc:$key");
        if (!$entry) {
            try {
                $entry = ['value' => $load()];
            } catch (Throwable $e) {
                report($e);
                $entry = ['value' => null];
                $seconds = 30;
            }
            Cache::put("sc:$key", $entry, $seconds);
        }

        return $entry['value'];
    }
}
