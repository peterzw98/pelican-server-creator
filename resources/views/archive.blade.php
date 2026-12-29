@php
    use ServerCreator\Units;
    $t = fn (string $key, array $replace = []) => trans("server-creator::strings.archive.$key", $replace);
@endphp
<x-filament-panels::page>
@include('server-creator::style')
<div class="sc" @if ($archives->contains(fn ($archive) => $archive->server_id !== null)) wire:poll.10s @endif>
    <p class="sc-soft" style="margin-bottom:.75rem">{{ $t('count', ['used' => $archives->count(), 'limit' => config('server-creator.archives')]) }}</p>
    <div class="sc-rows">
        @forelse ($archives as $archive)
            <div wire:key="a{{ $archive->id }}">
                @include('server-creator::icon', ['icon' => $archive->egg?->icon, 'name' => $archive->name])
                <div>
                    <h2>{{ $archive->name }}</h2>
                    <p class="sc-small sc-soft">{{ $archive->egg?->name }}@if ($archive->stored()), {{ $t('since', ['date' => $archive->backup->completed_at->setTimezone(user()->timezone ?? 'UTC')->isoFormat('LL'), 'size' => Units::memory((int) round($archive->backup->bytes / Units::step() ** 2))]) }}@endif</p>
                    @unless ($archive->stored())<p class="sc-small" role="status">{{ $t(match (true) { $archive->restoring && $archive->server_id !== null => 'restoring', $archive->server_id !== null => 'packing', default => 'broken' }) }}</p>@endunless
                    @if ($archive->problem)<p class="sc-small sc-bad">{{ $archive->problem }}</p>@endif
                </div>
                <div class="sc-row2" style="margin:0">
                    @if ($archive->stored()){{ ($this->restoreAction)(['id' => $archive->id]) }}@endif
                    @if ($archive->server_id === null){{ ($this->deleteAction)(['id' => $archive->id]) }}@elseif (!$archive->restoring){{ ($this->cancelAction)(['id' => $archive->id]) }}@endif
                </div>
            </div>
        @empty
            <p class="sc-empty sc-soft" style="display:block">{{ $t('empty') }}</p>
        @endforelse
    </div>
</div>
</x-filament-panels::page>
