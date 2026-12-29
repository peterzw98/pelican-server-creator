@php
    use ServerCreator\Units;
    $t = fn (string $key, array $replace = []) => trans("server-creator::strings.admin.$key", $replace);
    $show = fn (string $resource, int $value) => $resource === 'cpu' ? "$value %" : Units::memory($value);
@endphp
<x-filament-panels::page>
@include('server-creator::style')
<div class="sc">
    @if ($nodes->isEmpty())<p class="sc-warn">{{ $t('nodes_none') }}</p>@endif
    <div class="sc-nodes">
        @foreach ($nodes as $entry)
            <section>
                <h2>{{ $entry['node']->name }}</h2>
                @if ($entry['problem'])
                    <p class="sc-warn">{{ $t('node_off') }}</p><p class="sc-soft sc-small">{{ $t("node_{$entry['problem']}") }}</p>
                @else
                    @foreach ($entry['total'] as $resource => $total)
                        <div class="sc-num"><span>{{ $t($resource) }}</span><span>{{ $total === null ? $t('no_limit') : $t('free_of', ['free' => $show($resource, max(0, $entry['free'][$resource])), 'total' => $show($resource, $total)]) }}</span></div>
                        @if ($total)<div class="sc-bar" aria-hidden="true"><i style="width:{{ min(100, ($total - $entry['free'][$resource]) / $total * 100) }}%"></i></div>@endif
                    @endforeach
                    <div class="sc-num"><span>{{ $t('ports') }}</span><span @class(['sc-warn' => !$entry['ports']])>{{ $entry['ports'] }}</span></div>
                @endif
            </section>
        @endforeach
    </div>
    @if ($packages->isNotEmpty())
        <h2>{{ $t('slots_title') }}</h2>
        <table>
            <thead><tr><th scope="col">{{ $t('package') }}</th><th scope="col">{{ $t('memory') }}</th><th scope="col">{{ $t('slots') }}</th></tr></thead>
            <tbody>@foreach ($packages as $entry)<tr><td>{{ $entry['package']->name }}</td><td>{{ Units::memory($entry['package']->memory) }}</td><td>@if ($entry['slots']){{ $entry['slots'] }}@else<span class="sc-warn">{{ trans('server-creator::strings.notes.full') }}</span>@endif</td></tr>@endforeach</tbody>
        </table>
    @endif
    @if ($addresses->isNotEmpty())
        <h2 style="margin-top:2rem">{{ $t('addresses') }}</h2>
        <p class="sc-soft">{{ $t('addresses_help') }}</p>
        <table>
            <thead><tr><th scope="col">{{ $t('address') }}</th><th scope="col">{{ $t('problem') }}</th></tr></thead>
            <tbody>@foreach ($addresses as $host => $problem)<tr><td style="overflow-wrap:anywhere">{{ $host }}</td><td style="overflow-wrap:anywhere">{{ $problem }}</td></tr>@endforeach</tbody>
        </table>
    @endif
</div>
</x-filament-panels::page>
