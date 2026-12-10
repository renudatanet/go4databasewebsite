{{-- A tiny line chart. $values: list of numbers (nulls are gaps), $max: optional top. --}}
@php
    $vals = array_values($values);
    $n = count($vals);
    $nums = array_filter($vals, fn ($v) => $v !== null);
    $top = $max ?? (count($nums) ? max(max($nums), 1) : 1);
    $points = [];
    foreach ($vals as $i => $v) {
        if ($v === null) { continue; }
        $x = $n > 1 ? round($i * 100 / ($n - 1), 2) : 50;
        $y = round(28 - ($v / $top) * 26, 2);
        $points[] = $x . ',' . $y;
    }
@endphp
@if(count($points) > 1)
<svg class="g4a-spark" viewBox="0 0 100 30" preserveAspectRatio="none" role="img" aria-label="{{ $label ?? 'trend' }}">
    <polyline points="{{ implode(' ', $points) }}" fill="none" stroke="{{ $color ?? '#3d7a1e' }}" stroke-width="2" vector-effect="non-scaling-stroke" stroke-linejoin="round" stroke-linecap="round"/>
</svg>
@endif
