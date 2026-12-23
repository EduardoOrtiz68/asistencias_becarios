<?php
declare(strict_types=1);
require_once __DIR__ . '/employee_form.php';
$data = formBody();
$id = ($data['id_sucursal'] ?? '') === '' ? null : formId($data['id_sucursal']);
$name = formText($data, 'nombre', 100, true);
$active = formFlag($data['activo'] ?? null);
$pdo = null;
try {
    $pdo = getConnection();
    $pdo->beginTransaction();
    if ($id === null) {
        $stmt = $pdo->prepare('INSERT INTO Sucursales (Nombre, Activo) VALUES (:nombre, :activo)');
        $stmt->execute(['nombre' => $name, 'activo' => $active]);
        $id = (int)$pdo->lastInsertId();
    } else {
        $stmt = $pdo->prepare('SELECT Id_Sucursal FROM Sucursales WHERE Id_Sucursal = :id FOR UPDATE');
        $stmt->execute(['id' => $id]);
        if ($stmt->fetchColumn() === false) formError('Sucursal no encontrada.', 'BRANCH_NOT_FOUND', 404, $pdo);
        $stmt = $pdo->prepare('UPDATE Sucursales SET Nombre = :nombre, Activo = :activo WHERE Id_Sucursal = :id');
        $stmt->execute(['nombre' => $name, 'activo' => $active, 'id' => $id]);
    }
    $pdo->commit();
    answerBackend('success', 'Sucursal guardada correctamente.', '', ['id_sucursal' => $id]);
    exit;
} catch (Throwable $error) {
    if ($error instanceof PDOException && (int)($error->errorInfo[1] ?? 0) === 1062) {
        formError('Ya existe una sucursal con ese nombre.', 'DUPLICATE_BRANCH', 409, $pdo);
    }
    error_log('[employees/save_branch] ' . $error->getMessage());
    formError('No se pudo guardar la sucursal.', 'SAVE_BRANCH_ERROR', 500, $pdo);
}
