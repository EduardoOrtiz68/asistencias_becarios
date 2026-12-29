<?php
declare(strict_types=1);

/*
 * SIGI - HORARIOS SEMANALES
 *
 * SQL Server 2022 Express
 * Base de datos: control_asistencias
 *
 * Compatible con columnas TIME(0).
 */

// ==========================================
// NORMALIZAR HORAS SQL SERVER
// ==========================================

function weeklySqlTime($value): ?string
{
    if ($value === null || $value === '') {
        return null;
    }

    // ==================================
    // OBJETOS DATETIME
    // ==================================

    if ($value instanceof DateTimeInterface) {

        return $value->format(
            'H:i:s'
        );
    }

    // ==================================
    // CONVERTIR A TEXTO
    // ==================================

    $value = trim(
        (string) $value
    );

    /*
     * SQL Server puede devolver:
     *
     * 08:00:00
     * 08:00:00.0000000
     *
     * Se normaliza a HH:MM:SS.
     */

    if (
        preg_match(
            '/^(\d{1,2}):(\d{2}):(\d{2})(?:\.\d+)?$/D',
            $value,
            $matches
        )
    ) {

        $hour = (int) $matches[1];
        $minute = (int) $matches[2];
        $second = (int) $matches[3];

        if (
            $hour > 23 ||
            $minute > 59 ||
            $second > 59
        ) {

            throw new RuntimeException(
                'Hora SQL Server inválida.'
            );
        }

        return sprintf(
            '%02d:%02d:%02d',
            $hour,
            $minute,
            $second
        );
    }

    // ==================================
    // FORMATO HH:MM
    // ==================================

    if (
        preg_match(
            '/^(\d{1,2}):(\d{2})$/D',
            $value,
            $matches
        )
    ) {

        $hour = (int) $matches[1];
        $minute = (int) $matches[2];

        if (
            $hour > 23 ||
            $minute > 59
        ) {

            throw new RuntimeException(
                'Hora SQL Server inválida.'
            );
        }

        return sprintf(
            '%02d:%02d:00',
            $hour,
            $minute
        );
    }

    throw new RuntimeException(
        'Formato de hora no reconocido.'
    );
}

// ==========================================
// OBTENER HORARIOS SEMANALES
// ==========================================

function weeklyHours(array $shift): array
{
    $days = [
        'Lun',
        'Mar',
        'Mie',
        'Jue',
        'Vie',
        'Sab',
        'Dom'
    ];

    // ==================================
    // DETECTAR TURNOS ANTIGUOS
    // ==================================

    /*
     * Si las 14 columnas semanales son NULL,
     * se utiliza el horario general.
     *
     * Esto conserva la compatibilidad
     * con turnos anteriores.
     */

    $legacy = true;

    foreach ($days as $day) {

        if (
            ($shift[$day . '_Entrada'] ?? null) !== null ||
            ($shift[$day . '_Salida'] ?? null) !== null
        ) {

            $legacy = false;
        }
    }

    $result = [];

    // ==================================
    // PROCESAR CADA DÍA
    // ==================================

    foreach ($days as $day) {

        // ==================================
        // OBTENER ENTRADA
        // ==================================

        $entry = $legacy
            ? ($shift['Hora_Entrada'] ?? null)
            : ($shift[$day . '_Entrada'] ?? null);

        // ==================================
        // OBTENER SALIDA
        // ==================================

        $exit = $legacy
            ? ($shift['Hora_Salida'] ?? null)
            : ($shift[$day . '_Salida'] ?? null);

        // ==================================
        // NORMALIZAR HORAS
        // ==================================

        $entry = weeklySqlTime($entry);

        $exit = weeklySqlTime($exit);

        // ==================================
        // VALIDAR HORARIO COMPLETO
        // ==================================

        if (
            ($entry === null) !==
            ($exit === null)
        ) {

            throw new RuntimeException(
                'Horario semanal incompleto: ' .
                $day
            );
        }

        // ==================================
        // GUARDAR DÍA
        // ==================================

        $result[
            strtolower($day)
        ] = [
            'entrada' => $entry,
            'salida' => $exit
        ];
    }

    return $result;
}

// ==========================================
// OBTENER HORARIO DE UNA FECHA
// ==========================================

function hoursForDate(
    array $shift,
    DateTimeImmutable $date
): array {

    $days = [
        'lun',
        'mar',
        'mie',
        'jue',
        'vie',
        'sab',
        'dom'
    ];

    // ==================================
    // IDENTIFICAR DÍA DE LA SEMANA
    // ==================================

    $dayNumber = (
        (int) $date->format('N')
    ) - 1;

    $day = $days[$dayNumber];

    // ==================================
    // OBTENER HORARIOS
    // ==================================

    $weekly = weeklyHours(
        $shift
    );

    return $weekly[$day];
}