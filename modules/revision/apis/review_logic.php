<?php
declare(strict_types=1);

/*
 * SIGI - LÓGICA DE REVISIÓN
 *
 * Compatible con SQL Server 2022 Express.
 *
 * Este archivo no realiza consultas SQL.
 */

// ==========================================
// CALCULAR SEGUNDOS TRABAJADOS
// ==========================================

/*
 * Calcula el tiempo real transcurrido.
 *
 * Une intervalos solapados para evitar
 * contabilizar dos veces el mismo tiempo.
 *
 * Los intervalos tienen la estructura:
 *
 * [inicio, fin)
 *
 * Los valores se expresan en segundos Unix.
 */

function reviewPeriodSeconds(
    array $intervals,
    int $start,
    int $end
): int {

    // ==================================
    // VALIDAR INTERVALO
    // ==================================

    if ($end <= $start) {
        return 0;
    }

    $clipped = [];

    // ==================================
    // LIMITAR INTERVALOS AL PERÍODO
    // ==================================

    foreach ($intervals as $interval) {

        $a = max(
            $start,
            $interval[0]
        );

        $b = min(
            $end,
            $interval[1]
        );

        if ($a < $b) {

            $clipped[] = [
                $a,
                $b
            ];
        }
    }

    // ==================================
    // ORDENAR INTERVALOS
    // ==================================

    usort(
        $clipped,

        static function (
            array $a,
            array $b
        ): int {

            return $a[0] <=> $b[0];
        }
    );

    // ==================================
    // UNIR INTERVALOS SOLAPADOS
    // ==================================

    $total = 0;

    $lastStart = null;
    $lastEnd = null;

    foreach ($clipped as [$a, $b]) {

        if ($lastEnd === null) {

            $lastStart = $a;
            $lastEnd = $b;

        } elseif ($a <= $lastEnd) {

            $lastEnd = max(
                $lastEnd,
                $b
            );

        } else {

            $total += (
                $lastEnd - $lastStart
            );

            $lastStart = $a;
            $lastEnd = $b;
        }
    }

    // ==================================
    // RESULTADO FINAL
    // ==================================

    return $lastEnd === null
        ? 0
        : $total + (
            $lastEnd - $lastStart
        );
}

// ==========================================
// CALCULAR HORAS POR PERÍODO
// ==========================================

function reviewPeriod(
    DateTimeImmutable $start,
    DateTimeImmutable $end,
    DateTimeImmutable $now,
    array $intervals
): array {

    return [

        'inicio' => $start->format(
            'Y-m-d'
        ),

        'fin' => $end
            ->modify('-1 day')
            ->format('Y-m-d'),

        'segundos' => reviewPeriodSeconds(
            $intervals,

            $start->getTimestamp(),

            min(
                $end->getTimestamp(),
                $now->getTimestamp()
            )
        )
    ];
}

// ==========================================
// EVALUAR PUNTUALIDAD
// ==========================================

function reviewPunctuality($value): string
{
    // ==================================
    // SIN EVALUACIÓN
    // ==================================

    if ($value === null) {

        return 'sin_evaluar';
    }

    // ==================================
    // A TIEMPO O RETARDO
    // ==================================

    return (int) $value === 1
        ? 'a_tiempo'
        : 'retardo';
}