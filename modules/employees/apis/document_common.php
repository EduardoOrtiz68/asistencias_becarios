<?php
declare(strict_types=1);

require_once __DIR__ . '/employee_form.php';
require_once __DIR__ . '/document_rules.php';
require_once __DIR__ . '/document_storage.php';
require_once __DIR__ . '/../../../config/permissions.php';


function documentLockEmployee(PDO $pdo, int $id): array
{
    $stmt = $pdo->prepare("
        SELECT
            Id_Empleado,
            Expediente_Entregado,
            Seguro_Medico_Entregado,
            Carta_Escolar_Entregada,
            Firma_JSON
        FROM dbo.Empleados WITH (UPDLOCK, HOLDLOCK)
        WHERE Id_Empleado = :id
    ");

    $stmt->execute([
        'id' => $id
    ]);

    $employee = $stmt->fetch(PDO::FETCH_ASSOC);

    $stmt->closeCursor();

    if (!$employee) {

        formError(
            'Empleado no encontrado.',
            'EMPLOYEE_NOT_FOUND',
            404,
            $pdo
        );

    }

    return $employee;
}


function documentSetFlag(
    PDO $pdo,
    int $id,
    string $type,
    int $value
): void {

    $column = employeeDocumentColumn($type);

    $stmt = $pdo->prepare("
        UPDATE dbo.Empleados
        SET $column = :value
        WHERE Id_Empleado = :id
    ");

    $stmt->execute([
        'id' => $id,
        'value' => $value
    ]);

    $stmt->closeCursor();
}


function documentOutput(array $row): array
{
    return [
        'id_archivo' => (string)$row['Id_Archivo'],
        'tipo' => $row['Tipo'],
        'nombre' => $row['Nombre_Original'],
        'mime' => $row['Mime'],
        'tamano' => (int)$row['Tamano_Bytes'],
        'creado_en' => $row['Creado_En']
    ];
}