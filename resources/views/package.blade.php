@php
    $t = fn (string $key, array $replace = []) => trans("server-creator::strings.package.$key", $replace);
@endphp
<x-filament-panels::page>
@include('server-creator::style')
<div class="sc">
    @if ($creation->pack && $creation->state)
        <section class="sc-part" @if ($creation->state === 'waiting') wire:poll.10s @endif>
            <h2>{{ $t('pack') }}</h2>
            <p role="status">{{ $creation->state === 'waiting' ? $t('pack_waiting') : $t('pack_failed', ['reason' => $creation->problem]) }}</p>
            @if ($creation->state === 'failed')<div class="sc-go"><x-filament::button wire:click="retry">{{ $t('pack_retry') }}</x-filament::button></div>@endif
        </section>
    @endif
    @if ($plans->isNotEmpty())
        <section class="sc-part">
            <h2>{{ $t('change') }}</h2>
            <p class="sc-soft">{{ $t('change_help') }} @if ($used){{ $t('used', ['used' => $used]) }}@endif</p>
            <div class="sc-plans">
                @foreach ($plans as $id => $plan)
                    <div class="sc-pick sc-plan" style="cursor:default" wire:key="s{{ $id }}" @if ($plan['current']) aria-current="true" @endif>
                        @include('server-creator::plan', ['package' => $plan['package']])
                        <span class="sc-tag {{ $plan['current'] ? 'sc-link' : 'sc-soft' }}">
                            @if ($plan['current']){{ $t('current') }}
                            @elseif ($plan['obstacle']){{ $t($plan['obstacle']) }}
                            @else{{ ($this->resizeAction)(['id' => $id])->label($t($plan['package']->memory >= $server->memory ? 'larger' : 'smaller'))->size('sm') }}@endif
                        </span>
                    </div>
                @endforeach
            </div>
        </section>
    @endif
    @if ($addresses)
        <section class="sc-part" @if ($address?->state === 'pending') wire:poll.10s @endif>
            <h2>{{ $t('address') }}</h2>
            @if ($address)
                <p style="overflow-wrap:anywhere"><b>{{ $address->host }}</b></p>
                @if ($address->state !== 'ready')<p role="status" class="{{ $address->state === 'taken' ? 'sc-bad' : 'sc-soft' }}">{{ $t("address_{$address->state}") }}</p>@endif
            @else
                <p class="sc-soft">{{ $t('address_none') }}</p>
            @endif
            <div class="sc-go">{{ $this->addressAction }}</div>
        </section>
    @endif
    @if ($archivable)
        <section class="sc-part">
            <h2>{{ $t('archive_title') }}</h2>
            <p class="sc-soft">{{ $t('archive_help') }}</p>
            <div class="sc-go">
                @if ($archive_obstacle)<p class="sc-warn">{{ trans("server-creator::strings.refusal.archive_$archive_obstacle", ['limit' => config('server-creator.archives')]) }}</p>
                @else{{ $this->archiveAction }}@endif
            </div>
        </section>
    @endif
    <section class="sc-part">
        <h2>{{ $t('delete_title') }}</h2>
        <p class="sc-soft">{{ $t('delete_help') }}</p>
        <div class="sc-go">{{ $this->deleteAction }}</div>
    </section>
</div>
</x-filament-panels::page>
