@php use ServerCreator\Units; @endphp
<span>{{ $package->name }}</span>
<strong>{{ Units::memory($package->memory) }}</strong>
<span class="sc-small sc-soft">{{ trans('server-creator::strings.create.cpu', ['cpu' => $package->cpu]) }}</span>
<span class="sc-small sc-soft">{{ trans('server-creator::strings.create.disk', ['disk' => Units::memory($package->disk)]) }}</span>
