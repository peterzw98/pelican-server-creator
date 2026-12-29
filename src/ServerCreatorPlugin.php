<?php

namespace ServerCreator;

use App\Contracts\Plugins\HasPluginSettings;
use App\Models\Node;
use App\Traits\EnvironmentWriterTrait;
use Filament\Contracts\Plugin;
use Filament\Forms\Components\{Select, TextInput};
use Filament\Notifications\Notification;
use Filament\Panel;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use ServerCreator\Filament\Admin\{CapacityPage, GameResource, LimitResource, PackageResource};
use ServerCreator\Filament\App\{ArchivePage, CreateServer, Overview};
use ServerCreator\Filament\Server\PackagePage;
use Throwable;

final class ServerCreatorPlugin implements HasPluginSettings, Plugin
{
    use EnvironmentWriterTrait;

    public function getId(): string
    {
        return 'server-creator';
    }

    public function register(Panel $panel): void
    {
        match ($panel->getId()) {
            'app' => $panel->pages([CreateServer::class, ArchivePage::class])->widgets([Overview::class]),
            'admin' => $panel->resources([GameResource::class, PackageResource::class, LimitResource::class])->pages([CapacityPage::class]),
            'server' => $panel->pages([PackagePage::class]),
            default => null,
        };
    }

    public function boot(Panel $panel): void {}

    public function getSettingsFormData(): array
    {
        return ['tag' => config('server-creator.tag') ?: null, 'servers' => config('server-creator.servers'), 'memory' => Units::toGiga(config('server-creator.memory')), 'archives' => config('server-creator.archives'),
            'dns' => config('server-creator.dns.provider') ?: null, 'domain' => config('server-creator.dns.domain'), 'target' => config('server-creator.dns.target'), 'ionos_key' => config('server-creator.dns.ionos_key'),
            'paypal' => config('server-creator.donations.PayPal'), 'coffee' => config('server-creator.donations.Buy Me a Coffee')];
    }

    public function getSettingsForm(): array
    {
        $text = fn (string $key) => trans("server-creator::strings.settings.$key");
        $tags = Node::pluck('tags')->flatten()->filter()->push(config('server-creator.tag'))->filter()->unique()->values();

        return [
            Section::make($text('who'))->description($text('who_help'))->columns()->schema([
                TextInput::make('servers')->label($text('servers'))->integer()->minValue(0)->maxValue(1000)->required(),
                TextInput::make('memory')->label($text('memory'))->helperText($text('memory_help'))->numeric()->minValue(0)->maxValue(100000)->suffix('GB')->required(),
            ]),
            Select::make('tag')->label($text('tag'))->helperText($text('tag_help'))->options($tags->combine($tags))->placeholder($text('tag_none')),
            TextInput::make('archives')->label($text('archives'))->helperText($text('archives_help'))->integer()->minValue(0)->maxValue(1000)->required(),
            Section::make($text('dns'))->description($text('dns_help'))->columns()->schema([
                Select::make('dns')->label($text('dns_provider'))->options(['ionos' => 'IONOS'])->placeholder($text('dns_off'))->live()->columnSpanFull(),
                TextInput::make('domain')->label($text('domain'))->helperText($text('domain_help'))->placeholder('example.com')->trim()->regex($name = '/^([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z][a-z0-9-]*[a-z0-9]$/D')->maxLength(150)->required()->visible($ionos = fn (Get $get) => $get('dns') === 'ionos'),
                TextInput::make('target')->label($text('target'))->helperText($text('target_help'))->placeholder('node.example.com')->trim()->regex($name)->maxLength(200)->visible($ionos),
                TextInput::make('ionos_key')->label($text('ionos_key'))->helperText($text('ionos_key_help'))->password()->revealable()->autocomplete(false)->trim()->regex('/^[^\s"\'\\\\$#]+$/D')->required()->visible($ionos)->columnSpanFull(),
            ]),
            Section::make($text('donations'))->description($text('donations_help'))->columns()->schema([
                TextInput::make('paypal')->label('PayPal')->url()->startsWith('https://')->regex('/^[^\s"\'\\\\$#]+$/D')->placeholder('https://paypal.me/…'),
                TextInput::make('coffee')->label('Buy Me a Coffee')->url()->startsWith('https://')->regex('/^[^\s"\'\\\\$#]+$/D')->placeholder('https://buymeacoffee.com/…'),
            ]),
        ];
    }

    public function saveSettings(array $data): void
    {
        // The panel swallows exceptions from here, so a failure has to be shown by the plugin.
        $saved = rescue(function () use ($data) {
            // Fields that are not shown are not submitted. Their values stay for the next time.
            $dns = [];
            foreach (['domain' => 'SC_DNS_DOMAIN', 'target' => 'SC_DNS_TARGET', 'ionos_key' => 'SC_IONOS_KEY'] as $field => $variable) {
                if (array_key_exists($field, $data)) {
                    $dns[$variable] = (string) $data[$field];
                }
            }
            $this->writeToEnvironment($dns + ['SC_DNS' => (string) ($data['dns'] ?? ''),
                'SC_NODE_TAG' => (string) ($data['tag'] ?? ''), 'SC_SERVERS' => (string) (int) $data['servers'], 'SC_MEMORY' => (string) Units::fromGiga($data['memory']),
                'SC_ARCHIVES' => (string) (int) $data['archives'], 'SC_PAYPAL_URL' => (string) ($data['paypal'] ?? ''), 'SC_COFFEE_URL' => (string) ($data['coffee'] ?? ''),
            ]);

            return true;
        }, false);

        Notification::make()->title(trans('server-creator::strings.settings.'.($saved ? 'saved' : 'failed')))->status($saved ? 'success' : 'danger')->send();
        if ($saved && ($data['dns'] ?? null) === 'ionos') {
            $this->checkDns($data['domain'], $data['ionos_key']);
        }
    }

    /** Only reads, so that a wrong key is noticed before the first server needs it. */
    private function checkDns(string $domain, string $key): void
    {
        try {
            Ionos::zone($domain, $key);
            Notification::make()->success()->title(trans('server-creator::strings.settings.dns_works', ['domain' => $domain]))->send();
        } catch (Throwable $e) {
            Notification::make()->danger()->persistent()->title(trans('server-creator::strings.settings.dns_fails'))->body(Addresses::explain(Addresses::problem($e)))->send();
        }
    }
}
