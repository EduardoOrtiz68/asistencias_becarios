<?php
declare(strict_types=1);

// Calcula tiempo real transcurrido, uniendo intervalos solapados.
// Los intervalos son [inicio, fin), en segundos Unix.
function reviewPeriodSeconds(array $intervals, int $start, int $end): int
{
    if ($end <= $start) {
        return 0;
    }
    $clipped = [];
    foreach ($intervals as $interval) {
        $a = max($start, $interval[0]);
        $b = min($end, $interval[1]);
        if ($a < $b) {
            $clipped[] = [$a, $b];
        }
    }
    usort($clipped, static function (array $a, array $b): int {
        return $a[0] <=> $b[0];
    });
    $total = 0;
    $lastStart = null;
    $lastEnd = null;
    foreach ($clipped as [$a, $b]) {
        if ($lastEnd === null) {
            $lastStart = $a;
            $lastEnd = $b;
        } elseif ($a <= $lastEnd) {
            $lastEnd = max($lastEnd, $b);
        } else {
            $total += $lastEnd - $lastStart;
            $lastStart = $a;
            $lastEnd = $b;
        }
    }
    return $lastEnd === null ? 0 : $total + ($lastEnd - $lastStart);
}

function reviewPeriod(DateTimeImmutable $start, DateTimeImmutable $end, DateTimeImmutable $now, array $intervals): array
{
    return [
        'inicio' => $start->format('Y-m-d'),
        'fin' => $end->modify('-1 day')->format('Y-m-d'),
        'segundos' => reviewPeriodSeconds(
            $intervals,
            $start->getTimestamp(),
            min($end->getTimestamp(), $now->getTimestamp())
        )
    ];
}

function reviewPunctuality($value): string
{
    if ($value === null) {
        return 'sin_evaluar';
    }
    return (int)$value === 1 ? 'a_tiempo' : 'retardo';
}
