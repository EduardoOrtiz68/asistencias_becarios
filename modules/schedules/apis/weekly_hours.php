<?php
declare(strict_types=1);

// NULL en ambos campos = descanso cuando existe una configuración semanal.
// Los turnos antiguos (14 campos NULL) conservan el horario general todos los días.
function weeklyHours(array $shift): array {
    $days = ['Lun', 'Mar', 'Mie', 'Jue', 'Vie', 'Sab', 'Dom'];
    $legacy = true;
    foreach ($days as $day) {
        if (($shift[$day . '_Entrada'] ?? null) !== null || ($shift[$day . '_Salida'] ?? null) !== null) {
            $legacy = false;
        }
    }
    $result = [];
    foreach ($days as $day) {
        $entry = $legacy ? $shift['Hora_Entrada'] : ($shift[$day . '_Entrada'] ?? null);
        $exit = $legacy ? $shift['Hora_Salida'] : ($shift[$day . '_Salida'] ?? null);
        if (($entry === null) !== ($exit === null)) {
            throw new RuntimeException('Horario semanal incompleto: ' . $day);
        }
        $result[strtolower($day)] = ['entrada' => $entry, 'salida' => $exit];
    }
    return $result;
}

function hoursForDate(array $shift, DateTimeImmutable $date): array {
    $days = ['lun', 'mar', 'mie', 'jue', 'vie', 'sab', 'dom'];
    return weeklyHours($shift)[$days[(int)$date->format('N') - 1]];
}
