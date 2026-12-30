@php
    // Expects chronological ascending or descending $points: [['label' => 'YYYY-MM-DD', 'primary' => int, 'secondary' => ?int], ...]
    $ordered = collect($points)->sortBy('label')->values()->all();
    $count = count($ordered);
    $uid = 'ch'.substr(md5(($title ?? 'chart').'|'.$primaryLabel.'|'.$count), 0, 8);

    $rawMax = max(1, ...array_map(fn ($p) => max($p['primary'], $p['secondary'] ?? 0), $ordered ?: [['primary' => 1]]));
    // Round up to a clean human-readable axis ceiling (1, 2, 5 × 10^n).
    $mag = pow(10, floor(log10($rawMax)));
    $norm = $rawMax / $mag;
    $niceStep = $norm <= 1 ? 1 : ($norm <= 2 ? 2 : ($norm <= 5 ? 5 : 10));
    $yMax = (int) max(1, $niceStep * $mag);

    $w = 800; $h = 210;
    $padL = 46; $padR = 14; $padT = 14; $padB = 28;
    $plotW = $w - $padL - $padR;
    $plotH = $h - $padT - $padB;

    $coords = [];
    $secCoords = [];
    $hasSecondary = ! empty($secondaryLabel);
    foreach ($ordered as $i => $pt) {
        $x = $count > 1 ? $padL + ($i / ($count - 1)) * $plotW : $padL + ($plotW / 2);
        $y = $padT + $plotH - (($pt['primary'] / $yMax) * $plotH);
        $coords[] = ['x' => round($x, 1), 'y' => round($y, 1), 'pt' => $pt];
        if ($hasSecondary) {
            $sy = $padT + $plotH - ((($pt['secondary'] ?? 0) / $yMax) * $plotH);
            $secCoords[] = round($x, 1).','.round($sy, 1);
        }
    }

    $linePoints = implode(' ', array_map(fn ($c) => "{$c['x']},{$c['y']}", $coords));
    $areaPath = $count > 1
        ? 'M '.$coords[0]['x'].' '.($padT + $plotH).' L '.implode(' L ', array_map(fn ($c) => "{$c['x']} {$c['y']}", $coords)).' L '.$coords[$count - 1]['x'].' '.($padT + $plotH).' Z'
        : '';

    $xTickIndices = $count <= 1 ? ($count === 1 ? [0] : []) : array_values(array_unique([
        0,
        (int) round(($count - 1) * 0.25),
        (int) round(($count - 1) * 0.5),
        (int) round(($count - 1) * 0.75),
        $count - 1,
    ]));
    $hitWidth = $count > 1 ? round($plotW / ($count - 1), 1) : $plotW;
@endphp

@if ($count > 0)
<div class="chart-wrap" data-chart>
    <div class="chart-tooltip" hidden></div>
    <svg class="chart-svg" viewBox="0 0 {{ $w }} {{ $h }}" role="img" aria-label="{{ $title ?? $primaryLabel }}">
        <defs>
            <linearGradient id="{{ $uid }}" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0%" stop-color="var(--accent)" stop-opacity="0.16"/>
                <stop offset="100%" stop-color="var(--accent)" stop-opacity="0.0"/>
            </linearGradient>
        </defs>

        @foreach ([0, 0.5, 1] as $frac)
            @php($gy = round($padT + $plotH * (1 - $frac), 1))
            @php($gVal = (int) round($yMax * $frac))
            <line class="chart-grid" x1="{{ $padL }}" y1="{{ $gy }}" x2="{{ $w - $padR }}" y2="{{ $gy }}"/>
            <text class="chart-axis" x="{{ $padL - 8 }}" y="{{ $gy + 4 }}" text-anchor="end">{{ number_format($gVal) }}</text>
        @endforeach

        @if ($areaPath !== '')
            <path d="{{ $areaPath }}" fill="url(#{{ $uid }})"/>
        @endif

        @if ($hasSecondary && count($secCoords) > 1)
            <polyline class="chart-line-secondary" points="{{ implode(' ', $secCoords) }}"/>
        @endif

        @if ($count > 1)
            <polyline class="chart-line-primary" points="{{ $linePoints }}"/>
        @elseif ($count === 1)
            <circle cx="{{ $coords[0]['x'] }}" cy="{{ $coords[0]['y'] }}" r="4" fill="var(--accent)"/>
        @endif

        <line class="chart-cursor" x1="0" y1="{{ $padT }}" x2="0" y2="{{ $padT + $plotH }}" hidden/>
        <circle class="chart-dot" cx="0" cy="0" r="4" hidden/>

        @foreach ($xTickIndices as $ti)
            @php($c = $coords[$ti])
            @php($anchor = $ti === 0 ? 'start' : ($ti === $count - 1 ? 'end' : 'middle'))
            <text class="chart-axis" x="{{ $c['x'] }}" y="{{ $h - 6 }}" text-anchor="{{ $anchor }}">{{ substr($c['pt']['label'], 5) }}</text>
        @endforeach

        @foreach ($coords as $c)
            <rect
                data-pt
                data-x="{{ $c['x'] }}"
                data-y="{{ $c['y'] }}"
                data-label="{{ $c['pt']['label'] }}"
                data-primary="{{ $primaryLabel }}: {{ number_format($c['pt']['primary']) }}"
                @if ($hasSecondary) data-secondary="{{ $secondaryLabel }}: {{ number_format($c['pt']['secondary'] ?? 0) }}" @endif
                x="{{ max($padL, $c['x'] - ($hitWidth / 2)) }}"
                y="{{ $padT }}"
                width="{{ $hitWidth }}"
                height="{{ $plotH }}"
                fill="transparent"
                style="cursor:crosshair"
            />
        @endforeach
    </svg>
</div>
@endif
