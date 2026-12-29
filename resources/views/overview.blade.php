@php
    use ServerCreator\Units;
    $t = fn (string $key, array $replace = []) => trans("server-creator::strings.overview.$key", $replace);
@endphp
<x-filament-widgets::widget>
@include('server-creator::style')
<div class="sc sc-foot sc-small">
    <div>
        <span class="sc-soft">{{ $t($limit->memory > 0 ? 'used_memory' : 'used', ['servers' => $used['servers'], 'limit' => $limit->servers, 'memory' => Units::memory($used['memory']), 'memory_limit' => Units::memory($limit->memory)]) }}</span>
        @if ($archive)<a class="sc-link" href="{{ \ServerCreator\Filament\App\ArchivePage::getUrl(panel: 'app') }}">{{ $t('archive', ['count' => $archives]) }}</a>@endif
    </div>
    @if ($donations)
        <div><span class="sc-soft">{{ $t('donate') }}</span>
            @foreach ($donations as $name => $url)<a class="sc-link" href="{{ $url }}" target="_blank" rel="noopener noreferrer">{{ $name }}</a>@endforeach</div>
    @endif
</div>
</x-filament-widgets::widget>
