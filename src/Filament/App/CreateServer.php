<?php

namespace ServerCreator\Filament\App;

use App\Filament\Server\Pages\Console;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use ServerCreator\{Addresses, Capacity, Creator, Minecraft, Refusal, Units};
use ServerCreator\Models\{Game, Limit, Package};

/** The values here come from the browser. They only decide what is shown, Creator checks the order itself. */
final class CreateServer extends Page
{
    /** How much more memory more players need */
    private const PLAYERS = [1, 1.5, 2];

    protected static ?string $slug = 'create-server';

    protected string $view = 'server-creator::create';

    public ?int $game = null;

    public ?string $version = null;

    public ?string $pack = null;

    public string $query = '';

    public bool $curseforge = false;

    public int $players = 0;

    public ?int $package = null;

    public string $name = '';

    public string $address = '';

    /** Whether the user typed an address, which is then no longer derived from the name */
    public bool $ownAddress = false;

    /** @var array<string, mixed> */
    public array $answers = [];

    public static function canAccess(): bool
    {
        return user() && Creator::allowed(user());
    }

    public function getTitle(): string
    {
        return trans('server-creator::strings.create.title');
    }

    public function getSubheading(): string
    {
        return trans('server-creator::strings.create.help');
    }

    public function mount(): void
    {
        $this->chooseGame((int) Game::offered()->keys()->first());
    }

    public function chooseGame(int $id): void
    {
        $this->game = $id;
        $this->reset('version', 'pack', 'package', 'answers');
        $this->resetValidation();
        $game = Game::offered()->get($id);
        if ($kind = $game?->software()) {
            $this->version = Minecraft::versions($kind)[0] ?? null;
        }
        foreach ($game?->questions() ?? [] as $variable) {
            $this->answers[$variable->env_variable] = $game->preset[$variable->env_variable] ?? (string) $variable->default_value;
        }
    }

    public function choosePack(string $id): void
    {
        $this->pack = $id;
        $this->package = null;
    }

    public function updatedName(): void
    {
        if (Addresses::enabled() && !$this->ownAddress) {
            $this->address = trim($this->name) === '' ? '' : Addresses::suggest($this->name);
        }
    }

    public function updatedAddress(): void
    {
        $this->ownAddress = trim($this->address) !== '';
    }

    public function updatedCurseforge(): void
    {
        $this->pack = null;
    }

    public function create(): void
    {
        abort_unless(self::canAccess(), 403);
        $this->resetValidation();
        try {
            // Without a choice the user gets what the page shows.
            $server = Creator::create(user(), (int) $this->game, (int) ($this->package ?? $this->getViewData()['chosen']), $this->name, $this->answers, $this->version, $this->pack, $this->address);
        } catch (Refusal $e) {
            Notification::make()->danger()->title(trans('server-creator::strings.create.failed'))->body($e->getMessage())->send();

            return;
        }
        $this->redirect(Console::getUrl(panel: 'server', tenant: $server));
    }

    protected function getViewData(): array
    {
        $games = Game::offered();
        $game = $games->get((int) $this->game);
        $modpacks = $game && !$game->egg_id;
        $details = $modpacks && $this->pack ? Minecraft::pack($this->pack) : null;
        $base = (int) $game?->memory;
        if (isset($details['mods'])) {
            // Rule of thumb: 3 GB, and 1 GB more for every 50 mods.
            $base = max($base, Units::fromGiga(3 + ceil($details['mods'] / 50)));
        }
        $need = $base * (self::PLAYERS[$this->players] ?? 1);
        $plans = self::plans($need);
        $chosen = ($plans[$this->package]['open'] ?? false) ? $this->package : self::closest($plans);
        $kind = $game?->software();

        return [
            'groups' => $games->groupBy('group'),
            'current' => $game,
            'versions' => $kind ? Minecraft::versions($kind) : null,
            'questions' => $game?->questions() ?? collect(),
            'modpacks' => $modpacks,
            'packs' => $modpacks ? Minecraft::packs($this->query, $this->curseforge) : null,
            'details' => $details,
            'base' => $base,
            'need' => $need,
            'plans' => $plans,
            'chosen' => $chosen,
            'recommended' => $plans->firstWhere('recommended', true)['package'] ?? null,
            'domain' => Addresses::enabled() ? config('server-creator.dns.domain') : null,
            'limit' => Limit::for(user()),
            'used' => Limit::used(user()),
            'ready' => $chosen !== null && $game && (!$kind || $this->version) && (!$modpacks || isset($details['kind'])),
        ];
    }

    /** @return Collection<int, array{package: Package, open: bool, recommended: bool, note: string}> */
    private static function plans(float $need): Collection
    {
        $packages = Package::offered();
        $nodes = Capacity::nodes();
        $recommended = Package::recommended($packages, $need)?->id;
        $limit = Limit::for(user());
        $used = Limit::used(user());

        return $packages->map(function (Package $package) use ($nodes, $recommended, $limit, $used, $need) {
            $full = Capacity::slots($package, $nodes) < 1;
            $over = $used['servers'] >= $limit->servers || ($limit->memory > 0 && $used['memory'] + $package->memory > $limit->memory);

            return ['package' => $package, 'open' => !$full && !$over, 'recommended' => $package->id === $recommended,
                'note' => match (true) { $full => 'full', $over => 'over', $package->id === $recommended => 'recommended', $package->memory < $need => 'tight', default => 'open' }];
        });
    }

    /** The recommended package, else the next larger one, else the largest that is left. */
    private static function closest(Collection $plans): ?int
    {
        $from = $plans->values()->search(fn (array $plan) => $plan['recommended']);
        $open = fn (array $plan) => $plan['open'];

        return ($plans->values()->slice((int) $from)->first($open) ?? $plans->last($open))['package']->id ?? null;
    }
}
