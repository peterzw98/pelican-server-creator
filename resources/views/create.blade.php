@php
    use ServerCreator\Models\Game;
    use ServerCreator\Units;
    $t = fn (string $key, array $replace = []) => trans("server-creator::strings.create.$key", $replace);
@endphp
<x-filament-panels::page>
@include('server-creator::style')
<div class="sc">
@if ($groups->isEmpty() || $plans->isEmpty())
    <p>{{ $t('empty') }}</p>
@else
<div class="sc-make">
<div>
    <section class="sc-step">
        <h2>{{ $t('game') }}</h2>
        <div class="sc-games">
            @foreach ($groups as $group => $entries)
                <button type="button" class="sc-pick" wire:key="g{{ $loop->index }}" aria-pressed="{{ $current?->group === $group ? 'true' : 'false' }}"
                    @if ($current?->group !== $group) wire:click="chooseGame({{ $entries->first()->id }})" @endif>
                    @include('server-creator::icon', ['icon' => ($entries->first(fn ($game) => $game->software() === 'vanilla' && $game->egg->icon) ?? $entries->first(fn ($game) => $game->egg?->icon))?->egg->icon, 'name' => $group])
                    {{ $group }}
                </button>
            @endforeach
        </div>
    </section>

    @if ($current)
    <section class="sc-step">
        @if ($groups[$current->group]->count() > 1)
            <h2>{{ $t('kind') }}</h2>
            <div class="sc-kinds">
                @foreach ($groups[$current->group] as $game)
                    <button type="button" class="sc-pick" wire:key="k{{ $game->id }}" wire:click="chooseGame({{ $game->id }})" aria-pressed="{{ $game->id === $current->id ? 'true' : 'false' }}">
                        @include('server-creator::icon', ['icon' => $game->egg?->icon, 'name' => $game->name])
                        <span><b>{{ $game->name }}</b>@if ($game->description)<span class="sc-small sc-soft">{{ $game->description }}</span>@endif</span>
                    </button>
                @endforeach
            </div>
        @elseif ($current->description)
            <p class="sc-soft">{{ $current->description }}</p>
        @endif

        @if ($versions !== null)
            <div class="sc-fields"><div>
                <label for="sc-version">{{ $t('version') }}</label>
                @if ($versions)
                    <select id="sc-version" wire:model.live="version" wire:key="v{{ $current->id }}">
                        @foreach ($versions as $entry)<option value="{{ $entry }}">{{ $entry }}</option>@endforeach
                    </select>
                @else
                    <p class="sc-warn" role="alert">{{ $t('versions_failed', ['name' => $current->name]) }}</p>
                @endif
            </div></div>
        @endif

        @if ($questions->isNotEmpty())
            <div class="sc-fields">
                @foreach ($questions as $variable)
                    @php($key = $variable->env_variable)
                    @php($options = Game::options($variable->rules))
                    <div wire:key="q{{ $current->id }}{{ $key }}">
                        <label for="sc-{{ $key }}">{{ $variable->name }}@unless (in_array('required', $variable->rules, true)) <span class="sc-soft sc-small">({{ $t('optional') }})</span>@endunless</label>
                        @if ($options || in_array('boolean', $variable->rules, true))
                            <select id="sc-{{ $key }}" wire:model="answers.{{ $key }}">
                                @foreach ($options ? array_combine($options, $options) : ['1' => $t('yes'), '0' => $t('no')] as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                            </select>
                        @else
                            <input type="text" id="sc-{{ $key }}" wire:model="answers.{{ $key }}" autocomplete="off" aria-describedby="sc-{{ $key }}-help">
                        @endif
                        @if ($variable->description)<p class="sc-small sc-soft" id="sc-{{ $key }}-help">{{ $variable->description }}</p>@endif
                        @error("answers.$key")<p class="sc-small sc-bad" role="alert">{{ $message }}</p>@enderror
                    </div>
                @endforeach
            </div>
        @endif

        @if ($modpacks)
            <div class="sc-fields"><div>
                @if (\ServerCreator\Minecraft::curseforge())
                    <div class="sc-row2" style="margin-top:0">
                        @foreach ([0 => 'Modrinth', 1 => 'CurseForge'] as $value => $label)
                            <button type="button" class="sc-pick" wire:click="$set('curseforge', {{ $value ? 'true' : 'false' }})" aria-pressed="{{ $curseforge === (bool) $value ? 'true' : 'false' }}">{{ $label }}</button>
                        @endforeach
                    </div>
                @endif
                <label for="sc-query">{{ $t('pack') }}</label>
                <input type="search" id="sc-query" wire:model.live.debounce.500ms="query" maxlength="70" placeholder="{{ $t('pack_example') }}" autocomplete="off">
                <div class="sc-list" wire:loading.attr="aria-busy" wire:target="query, curseforge">
                    @forelse ($packs ?? [] as $entry)
                        <button type="button" wire:key="p{{ $entry['id'] }}" wire:click="choosePack(@js($entry['id']))" aria-pressed="{{ $pack === $entry['id'] ? 'true' : 'false' }}">
                            @include('server-creator::icon', ['icon' => str_starts_with((string) ($entry['icon'] ?? ''), 'https://') ? $entry['icon'] : null, 'name' => $entry['title']])
                            <span><b>{{ $entry['title'] }}</b><span class="sc-small sc-soft">{{ \Illuminate\Support\Str::limit($entry['description'] ?? '', 110) }}</span></span>
                        </button>
                    @empty
                        <p class="{{ $packs === null ? 'sc-warn' : 'sc-soft' }}">{{ $t($packs === null ? 'packs_failed' : 'packs_none') }}</p>
                    @endforelse
                </div>
                <p class="sc-small" style="margin-top:.5rem" aria-live="polite">
                    <span wire:loading wire:target="choosePack" class="sc-soft">{{ $t('pack_reading') }}</span>
                    <span wire:loading.remove wire:target="choosePack">
                        @isset($details['problem'])<span class="sc-bad">{{ $details['problem'] }}</span>@endisset
                        @isset($details['kind']){{ $t('pack_needs', ['title' => $details['title'], 'software' => \ServerCreator\Minecraft::kinds()[$details['kind']] ?? $details['kind'], 'game' => $details['game'], 'mods' => $details['mods']]) }}@endisset
                    </span>
                </p>
            </div></div>
        @endif
    </section>

    <section class="sc-step">
        <h2>{{ $t('players') }}</h2>
        <div class="sc-row2">
            @foreach (['few', 'some', 'many'] as $index => $amount)
                <button type="button" class="sc-pick" wire:click="$set('players', {{ $index }})" aria-pressed="{{ $players === $index ? 'true' : 'false' }}">{{ $t("players_$amount") }}</button>
            @endforeach
        </div>
    </section>

    <section class="sc-step">
        <h2>{{ $t('package') }}</h2>
        <div class="sc-plans">
            @foreach ($plans as $id => $plan)
                <button type="button" class="sc-pick" wire:key="s{{ $id }}" wire:click="$set('package', {{ $id }})" aria-pressed="{{ $id === $chosen ? 'true' : 'false' }}" @disabled(!$plan['open'])>
                    @include('server-creator::plan', ['package' => $plan['package']])
                    <span class="sc-tag {{ ['recommended' => 'sc-link', 'tight' => 'sc-warn', 'open' => 'sc-ok'][$plan['note']] ?? 'sc-soft' }}">{{ trans("server-creator::strings.notes.{$plan['note']}") }}</span>
                </button>
            @endforeach
        </div>
        @if ($recommended && $base)
            <p style="margin-top:.75rem" aria-live="polite">{{ $t($need > $recommended->memory ? 'why_largest' : 'why', ['name' => $details['title'] ?? $current->name, 'memory' => Units::memory((int) round($need)), 'package' => $recommended->name]) }}
                @if ($chosen && $chosen !== $recommended->id && !$plans[$recommended->id]['open']){{ $t('instead', ['package' => $plans[$chosen]['package']->name]) }}@endif</p>
        @endif
    </section>
    @endif
</div>

<aside>
    <h2>{{ $t('summary') }}</h2>
    <dl>
        <div><dt>{{ $t('game') }}</dt><dd>{{ $current?->group }}</dd></div>
        @if ($current && $current->name !== $current->group)<div><dt>{{ $t($modpacks ? 'pack_short' : 'kind') }}</dt><dd>{{ $modpacks ? ($details['title'] ?? '–') : $current->name }}</dd></div>@endif
        @if ($versions)<div><dt>{{ $t('version_short') }}</dt><dd>{{ $version }}</dd></div>@endif
        <div><dt>{{ $t('package') }}</dt><dd>{{ $chosen ? $plans[$chosen]['package']->name : $t('none_free') }}</dd></div>
    </dl>
    <form wire:submit="create">
        <label for="sc-name">{{ $t('name') }}</label>
        <div style="display:flex;gap:.5rem;align-items:center">
            <input type="text" id="sc-name" @if ($domain) wire:model.live.debounce.400ms="name" @else wire:model="name" @endif maxlength="40" required autocomplete="off">
            <x-filament::icon-button icon="tabler-dice-5" color="gray" size="lg" wire:click="randomName" :label="$t('random')" :tooltip="$t('random')" />
        </div>
        @if ($domain)
            <label for="sc-address" style="margin-top:1rem">{{ $t('address') }}</label>
            <input type="text" id="sc-address" class="sc-soft" value="{{ ($address ?? $t('address_example')).'.'.$domain }}" readonly aria-describedby="sc-address-help" style="background:transparent;border-style:dashed">
            <p class="sc-small sc-soft" id="sc-address-help" style="margin-top:.375rem">{{ $t('address_help') }}</p>
        @endif
        <div class="sc-small" style="margin:1rem 0">
            @php($size = $chosen ? $plans[$chosen]['package']->memory : 0)
            @if ($limit->memory > 0)
                {{ $t('quota', ['used' => Units::memory($used['memory'] + $size), 'limit' => Units::memory($limit->memory)]) }}
                <div class="sc-bar" aria-hidden="true"><i style="width:{{ min(100, $used['memory'] / $limit->memory * 100) }}%"></i><i style="width:{{ min(100, $size / $limit->memory * 100) }}%"></i></div>
            @endif
            <span class="sc-soft">{{ $t('count', ['used' => $used['servers'], 'limit' => $limit->servers]) }}</span>
            @if ($used['servers'] >= $limit->servers)<p class="sc-warn">{{ $t('count_full') }}</p>@endif
        </div>
        <x-filament::button type="submit" size="lg" :disabled="!$ready" style="width:100%" wire:target="create">{{ $t('submit') }}</x-filament::button>
    </form>
</aside>
</div>
@endif
</div>
</x-filament-panels::page>
