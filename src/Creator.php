<?php

namespace ServerCreator;

use App\Models\{Server, User};
use App\Services\Servers\{BuildModificationService, ServerCreationService, ServerDeletionService, VariableValidatorService};
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\{ConnectionException, RequestException};
use Illuminate\Support\Facades\{Cache, RateLimiter};
use Illuminate\Validation\ValidationException;
use ServerCreator\Models\{Address, Creation, Game, Limit, Package};

/** Creates, changes and deletes servers for users who have no such rights in the panel. Everything is checked here again, whatever the page sent. */
final class Creator
{
    private const PER_HOUR = 10;

    public static function allowed(User $user): bool
    {
        return Limit::for($user)->servers > 0;
    }

    /** Orders one after the other, so that two users cannot get the same last place. */
    public static function alone(Closure $do): mixed
    {
        try {
            return Cache::lock('sc:place', 90)->block(20, $do);
        } catch (LockTimeoutException) {
            throw new Refusal('busy');
        }
    }

    /** @param  array<string, mixed>  $answers  Values for the variables the game asks for */
    public static function create(User $user, int $game, int $package, string $name, array $answers = [], ?string $version = null, ?string $pack = null, string $address = ''): Server
    {
        $game = Game::offered()->get($game) ?? throw new Refusal('game');
        $package = Package::offered()->get($package) ?? throw new Refusal('package');
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 40 || preg_match('/[\x00-\x1f\x7f]/u', $name) !== 0) {
            throw new Refusal('name');
        }
        self::checkLimit($user, $package->memory);
        $host = Addresses::enabled() ? Addresses::host(trim($address) ?: Addresses::suggest($name)) : null;
        self::throttle($user);
        // Both ask others, so they must not hold up other orders.
        if ($host) {
            Addresses::requireFree($host);
        }
        $settings = self::settings($game, $answers, $version, $pack);
        $pack = $game->egg_id ? null : $pack;

        $server = self::place($user, $package, $name, $settings, function (Server $server) use ($package, $pack, $host) {
            Creation::create(['server_id' => $server->id, 'package_id' => $package->id, 'pack' => $pack, 'state' => $pack ? 'waiting' : null]);
            if ($host) {
                Addresses::claim($server, $host);
            }
        });
        Addresses::changed(Address::firstWhere('server_id', $server->id));

        return $server;
    }

    /** Sets up a server on the best node. @param  Closure(Server): mixed  $record  Runs before the node is asked, so its entries exist when the node reports back */
    public static function place(User $user, Package $package, string $name, array $settings, Closure $record): Server
    {
        return self::alone(function () use ($user, $package, $name, $settings, $record) {
            self::checkLimit($user, $package->memory);
            $nodes = Capacity::fitting($package);
            if ($nodes->isEmpty()) {
                throw new Refusal('full');
            }
            // One node that does not answer must not stop everyone.
            foreach ($nodes->take(3) as $entry) {
                $allocation = $entry['node']->allocations()->whereNull('server_id')->orderBy('port')->first();
                if (!$allocation) {
                    continue;
                }
                try {
                    return app(ServerCreationService::class)->handle($settings + $package->size() + $package->limits() + [
                        'name' => $name, 'owner_id' => $user->id, 'node_id' => $entry['node']->id, 'allocation_id' => $allocation->id,
                        'swap' => 0, 'io' => 500, 'oom_killer' => false, 'skip_scripts' => false,
                    ], beforeDaemon: $record);
                } catch (ConnectionException|RequestException $e) {
                    report($e);
                }
            }
            throw new Refusal('node');
        });
    }

    public static function throttle(User $user): void
    {
        if (!RateLimiter::attempt("sc:create:$user->id", self::PER_HOUR, fn () => true, 3600)) {
            throw new Refusal('often');
        }
    }

    public static function checkLimit(User $user, int $memory): void
    {
        $limit = Limit::for($user);
        $used = Limit::used($user);
        if ($limit->servers < 1) {
            throw new Refusal('nobody');
        }
        if ($used['servers'] >= $limit->servers) {
            throw new Refusal('servers', ['limit' => $limit->servers]);
        }
        if ($limit->memory > 0 && $used['memory'] + $memory > $limit->memory) {
            throw new Refusal('memory', ['limit' => Units::memory($limit->memory)]);
        }
    }

    /** @return array{egg_id: int, environment: array<string, string>, start_on_completion: bool, image?: string, startup?: string} */
    private static function settings(Game $game, array $answers, ?string $version, ?string $pack): array
    {
        if (!$game->egg_id) {
            $needs = Minecraft::pack((string) $pack);
            if (isset($needs['problem'])) {
                throw new Refusal('pack', ['reason' => $needs['problem']]);
            }

            return Minecraft::settings($needs['kind'], $needs['game'], $needs['build']) + ['start_on_completion' => false];
        }
        $egg = $game->egg;
        // A server that waits for the agreement to the terms of Minecraft stops again right away, before anyone sees the question.
        $start = !in_array('eula', $egg->inherit_features ?? [], true);
        if ($kind = $game->software()) {
            if (!in_array($version, Minecraft::versions($kind), true)) {
                throw new Refusal('version');
            }
            $settings = Minecraft::settings($kind, $version, egg: $egg);

            return ['environment' => array_intersect_key(self::strings($game->preset), $settings['environment']) + $settings['environment']] + $settings + ['start_on_completion' => false];
        }
        $asked = $game->questions()->pluck('env_variable')->all();
        $values = self::strings(array_intersect_key($answers, array_flip($asked)) + $game->preset) + $egg->variables->pluck('default_value', 'env_variable')->map(strval(...))->all();
        try {
            // Checks what the user may fill in. The panel checks all values once more when it creates the server.
            app(VariableValidatorService::class)->handle($egg->id, $values);
        } catch (ValidationException $e) {
            $errors = collect($e->errors())->mapWithKeys(fn ($messages, $key) => [str_replace('environment.', 'answers.', $key) => $messages]);
            // A wrong value the user cannot see is a mistake in the settings of the game.
            if ($errors->keys()->diff(array_map(fn ($name) => "answers.$name", $asked))->isNotEmpty()) {
                throw new Refusal('settings');
            }
            throw ValidationException::withMessages($errors->all());
        }

        return ['egg_id' => $egg->id, 'environment' => array_intersect_key($values, array_flip($egg->variables->pluck('env_variable')->all())), 'start_on_completion' => $start];
    }

    private static function strings(array $values): array
    {
        return array_map(fn ($value) => is_scalar($value) ? trim((string) $value) : '', $values);
    }

    /** @return ?string Why a server cannot take the size of this package */
    public static function obstacle(Server $server, User $user, Package $package): ?string
    {
        $limit = Limit::for($user);
        if ($package->disk < $server->disk) {
            $bytes = $server->retrieveResources()['disk_bytes'] ?? null;
            if (!is_numeric($bytes)) {
                return 'unknown';
            }
            if ($bytes > $package->disk * Units::step() ** 2) {
                return 'disk';
            }
        }
        if ($package->memory > $server->memory && $limit->memory > 0 && Limit::used($user)['memory'] - $server->memory + $package->memory > $limit->memory) {
            return 'limit';
        }

        return Capacity::resizable($server, $package) ? null : 'full';
    }

    public static function resize(Server $server, User $user, int $package): void
    {
        $package = Package::offered()->get($package) ?? throw new Refusal('package');
        self::alone(function () use ($server, $user, $package) {
            $server->refresh();
            $creation = self::changeable($server, $user);
            if ($creation->package_id === $package->id && $package->size() == $server->only(['memory', 'disk', 'cpu'])) {
                throw new Refusal('same');
            }
            if ($obstacle = self::obstacle($server, $user, $package)) {
                throw new Refusal("resize_$obstacle");
            }
            app(BuildModificationService::class)->handle($server, $package->size() + $package->limits());
            $creation->update(['package_id' => $package->id]);
        });
    }

    public static function delete(Server $server, User $user): void
    {
        $server->refresh();
        self::changeable($server, $user, failed: true);
        try {
            app(ServerDeletionService::class)->handle($server);
        } catch (ConnectionException $e) {
            report($e);
            throw new Refusal('node');
        }
    }

    /** @param  bool  $failed  A server whose installation failed can only be deleted */
    public static function changeable(Server $server, User $user, bool $failed = false): Creation
    {
        $creation = Creation::owned($server, $user) ?? throw new Refusal('owner');
        if (Minecraft::busy($server) || ($server->isInConflictState() && !($failed && $server->isFailedInstall()))) {
            throw new Refusal('conflict');
        }

        return $creation;
    }
}
