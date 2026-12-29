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
use ServerCreator\Filament\Admin\{CapacityPage, GameResource, LimitResource, PackageResource};
use ServerCreator\Filament\App\{ArchivePage, CreateServer, Overview};
use ServerCreator\Filament\Server\PackagePage;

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
            $this->writeToEnvironment([
                'SC_NODE_TAG' => (string) ($data['tag'] ?? ''), 'SC_SERVERS' => (string) (int) $data['servers'], 'SC_MEMORY' => (string) Units::fromGiga($data['memory']),
                'SC_ARCHIVES' => (string) (int) $data['archives'], 'SC_PAYPAL_URL' => (string) ($data['paypal'] ?? ''), 'SC_COFFEE_URL' => (string) ($data['coffee'] ?? ''),
            ]);

            return true;
        }, false);

        Notification::make()->title(trans('server-creator::strings.settings.'.($saved ? 'saved' : 'failed')))->status($saved ? 'success' : 'danger')->send();
    }
}
