@if ($icon)
<img class="sc-tile" src="{{ $icon }}" alt="" loading="lazy">
@else
<span class="sc-tile" aria-hidden="true">{{ mb_strtoupper(mb_substr($name, 0, 1)) }}</span>
@endif
