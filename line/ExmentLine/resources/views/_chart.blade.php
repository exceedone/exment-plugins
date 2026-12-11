{{-- One series a chart (small multiples, no legend: the title names it). $title, $points: [[date, value]] --}}
@php
    $w = 300; $h = 60; $n = max(1, count($points));
    $max = max(1, max(array_map(function ($p) { return intval($p[1]); }, $points) ?: [0]));
    $slot = $w / $n; $bar = max(2, $slot - 2);
@endphp
<figure class="line-chart">
    <figcaption>{{ $title }} <span class="text-muted">({{ \App\Plugins\ExmentLine\Lang::t('dashboard.max', ['value' => $max]) }})</span></figcaption>
    <svg viewBox="0 0 {{ $w }} {{ $h + 1 }}" width="100%" height="{{ $h + 1 }}" role="img" aria-label="{{ $title }}" preserveAspectRatio="none">
        <line x1="0" y1="{{ $h }}" x2="{{ $w }}" y2="{{ $h }}" stroke="#d8d8d8" stroke-width="1" />
        @foreach($points as $i => $p)
            @php $v = intval($p[1]); $bh = $v > 0 ? max(2, round($v / $max * ($h - 4), 1)) : 0; $x = round($i * $slot, 2); @endphp
            <g class="line-chart-bar">
                <title>{{ $p[0] }}: {{ $v }}</title>
                <rect x="{{ $x }}" y="0" width="{{ round($slot, 2) }}" height="{{ $h }}" fill="transparent" />
                @if($bh > 0)
                    <path d="M{{ $x }},{{ $h }} V{{ $h - $bh + min(2, $bh) }} q0,-{{ min(2, $bh) }} {{ min(2, $bar / 2) }},-{{ min(2, $bh) }} H{{ round($x + $bar - min(2, $bar / 2), 2) }} q{{ min(2, $bar / 2) }},0 {{ min(2, $bar / 2) }},{{ min(2, $bh) }} V{{ $h }} Z" fill="#257de0" />
                @endif
            </g>
        @endforeach
    </svg>
</figure>
