<?php
declare(strict_types=1);

// Acumula intervalos ordenados por inicio, sin contar dos veces solapamientos.
function dashboardAddInterval(array &$state, int $start, int $end): void
{
    if ($end <= $start) return;
    if (!isset($state['end'])) {
        $state = ['end' => $end, 'seconds' => $end - $start];
        return;
    }
    $state['seconds'] += max(0, $end - max($start, $state['end']));
    $state['end'] = max($end, $state['end']);
}

function dashboardProgress($required, int $seconds): array
{
    $required = $required === null ? null : (float)$required;
    $target = $required === null ? null : (int)round($required * 3600);
    $pending = $target === null ? null : max(0, $target - $seconds);
    $percentage = $target !== null && $target > 0 ? floor($seconds * 1000 / $target) / 10 : null;
    return [
        'horas_requeridas' => $required,
        'segundos_trabajados' => $seconds,
        'segundos_pendientes' => $pending,
        'avance' => $percentage,
        'estado_avance' => $target === null || $target <= 0 ? 'sin_meta' : ($pending === 0 ? 'completo' : 'pendiente')
    ];
}

function dashboardWeeklyHours(array $shift): array
{
    $days = ['Lun', 'Mar', 'Mie', 'Jue', 'Vie', 'Sab', 'Dom'];
    $legacy = true;
    foreach ($days as $day) {
        if ($shift[$day . '_Entrada'] !== null || $shift[$day . '_Salida'] !== null) $legacy = false;
    }
    $result = [];
    foreach ($days as $day) {
        $entry = $legacy ? $shift['Hora_Entrada'] : $shift[$day . '_Entrada'];
        $exit = $legacy ? $shift['Hora_Salida'] : $shift[$day . '_Salida'];
        $result[] = ['dia' => $day, 'entrada' => $entry, 'salida' => $exit,
            'incompleto' => ($entry === null) !== ($exit === null)];
    }
    return $result;
}

// Se usa el horario vigente; a falta de él, el próximo o el último finalizado.
function dashboardAssignmentState(array $assignment, string $today): string
{
    if ($assignment['fecha_inicio'] > $today) return 'proximo';
    if ($assignment['fecha_fin'] !== null && $assignment['fecha_fin'] < $today) return 'finalizado';
    return 'vigente';
}
