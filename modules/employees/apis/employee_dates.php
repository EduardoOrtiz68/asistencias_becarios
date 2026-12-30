<?php
declare(strict_types=1);

/** Valida una fecha DATE de SQL Server o un campo vacío. */
function employeeDate($value): ?string
{
    if ($value === null || $value === '') return null;
    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) {
        throw new InvalidArgumentException('Fecha inválida. Usa el formato AAAA-MM-DD.');
    }
    [$year, $month, $day] = array_map('intval', explode('-', $value));
    if ($year < 1000 || !checkdate($month, $day, $year)) {
        throw new InvalidArgumentException('La fecha indicada no existe.');
    }
    return $value;
}

function employeeDateRange(?string $start, ?string $end): void
{
    if ($start !== null && $end !== null && $end < $start) {
        throw new InvalidArgumentException('La fecha de término no puede ser anterior a la fecha de ingreso.');
    }
}
