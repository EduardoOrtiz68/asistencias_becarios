<?php
declare(strict_types=1);

// Columnas SQL fijas: jamás usar un tipo aportado por el cliente como columna.
function employeeDocumentColumns(): array {
    return [
        'EXPEDIENTE' => 'Expediente_Entregado',
        'SEGURO_MEDICO' => 'Seguro_Medico_Entregado',
        'CARTA_ESCOLAR' => 'Carta_Escolar_Entregada'
    ];
}

function employeeDocumentColumn($type): string {
    $columns = employeeDocumentColumns();
    if (!is_string($type) || !isset($columns[$type])) throw new InvalidArgumentException('Tipo de documento inválido.');
    return $columns[$type];
}

function validateDocumentFlags(array $values, array $types): void {
    foreach ($types as $type) {
        $column = employeeDocumentColumn($type);
        if ((int)($values[$column] ?? 0) !== 1) {
            throw new InvalidArgumentException('Primero elimina todos los archivos de ' . str_replace('_', ' ', strtolower($type)) . ' para marcarlo como no entregado.');
        }
    }
}

// Firma: coordenadas normalizadas relativas a un lienzo 3:1; sin datos biométricos
// adicionales (presión, tiempos o identificación del dispositivo).
function validateEmployeeSignature($signature): ?array {
    if ($signature === null) return null;
    if (!is_array($signature) || ($signature['version'] ?? null) !== 1 ||
        !isset($signature['trazos']) || !is_array($signature['trazos']) ||
        count($signature['trazos']) < 1 || count($signature['trazos']) > 200) {
        throw new InvalidArgumentException('Formato de firma inválido.');
    }
    $result = []; $count = 0; $hasMovement = false;
    foreach ($signature['trazos'] as $stroke) {
        if (!is_array($stroke) || count($stroke) < 1) throw new InvalidArgumentException('Trazo inválido.');
        $points = [];
        foreach ($stroke as $point) {
            if (!is_array($point) || !array_key_exists('x', $point) || !array_key_exists('y', $point)) throw new InvalidArgumentException('Punto inválido.');
            $x = $point['x']; $y = $point['y'];
            if ((!is_int($x) && !is_float($x)) || (!is_int($y) && !is_float($y))
                || !is_finite((float)$x) || !is_finite((float)$y) || $x < 0 || $x > 1 || $y < 0 || $y > 1) {
                throw new InvalidArgumentException('Coordenadas fuera del lienzo.');
            }
            if (++$count > 10000) throw new InvalidArgumentException('La firma contiene demasiados puntos.');
            $p = ['x'=>round((float)$x, 5), 'y'=>round((float)$y, 5)];
            if ($points && $points[count($points)-1] !== $p) $hasMovement = true;
            $points[] = $p;
        }
        $result[] = $points;
    }
    if (!$hasMovement) throw new InvalidArgumentException('Dibuja una firma antes de guardarla.');
    return ['version'=>1, 'ancho'=>900, 'alto'=>300, 'trazos'=>$result];
}
