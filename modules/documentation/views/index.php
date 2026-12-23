<?php
declare(strict_types=1);

/**
 * Bravo Montacargas | Documentación
 * Vista principal de expedientes.
 * Requiere bootstrap.php, profile.php, upload.php y download.php.
 */
require_once __DIR__ . '/../bootstrap.php';
$pdo=getConnection();
$user = docRequireLogin();
$isAdmin = ($user['rol'] === 'ADMIN');
$selected = filter_input(INPUT_GET, 'empleado', FILTER_VALIDATE_INT) ?: 0;
$profile = null;
$documentsByType = [];
$requiredDocuments = [];
$age = 'Sin registrar';
$monthsInCompany = 'Sin registrar';

// 1. Lista de empleados disponibles para crear o consultar expedientes.
$sqlEmployees = <<<'SQL'
SELECT e.Id_Empleado, e.Nombre_Empleado, e.Activo,
       a.Nombre AS Area, p.Tipo_Programa,
       COALESCE((
           SELECT ROUND(SUM(CASE
               WHEN l.Fecha_Salida IS NOT NULL AND l.Fecha_Salida >= l.Fecha_Llegada
               THEN TIMESTAMPDIFF(MINUTE, l.Fecha_Llegada, l.Fecha_Salida)
               ELSE 0 END) / 60, 1)
           FROM Llegadas l WHERE l.Id_Empleado = e.Id_Empleado
       ), 0) AS Horas
FROM Empleados e
LEFT JOIN Areas a ON a.Id_Area = e.Id_Area
LEFT JOIN Documentacion_Perfiles p ON p.Id_Empleado = e.Id_Empleado
ORDER BY e.Nombre_Empleado
SQL;
$employees = $pdo->query($sqlEmployees)->fetchAll(PDO::FETCH_ASSOC);

// 2. Expediente: solo se consulta cuando se selecciona un empleado.
if ($selected > 0) {
    $sqlProfile = <<<'SQL'
SELECT e.Id_Empleado, e.Nombre_Empleado, e.Activo,
       a.Nombre AS Area,
       p.Fecha_Nacimiento, p.Universidad, p.Estado_Trabajo,
       p.Fecha_Ingreso, p.Tipo_Programa, p.Puesto,
       COALESCE((
           SELECT ROUND(SUM(CASE
               WHEN l.Fecha_Salida IS NOT NULL AND l.Fecha_Salida >= l.Fecha_Llegada
               THEN TIMESTAMPDIFF(MINUTE, l.Fecha_Llegada, l.Fecha_Salida)
               ELSE 0 END) / 60, 1)
           FROM Llegadas l WHERE l.Id_Empleado = e.Id_Empleado
       ), 0) AS Horas
FROM Empleados e
LEFT JOIN Areas a ON a.Id_Area = e.Id_Area
LEFT JOIN Documentacion_Perfiles p ON p.Id_Empleado = e.Id_Empleado
WHERE e.Id_Empleado = ?
LIMIT 1
SQL;
    $stmt = $pdo->prepare($sqlProfile);
    $stmt->execute([$selected]);
    $profile = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

    if ($profile) {
        $stmt = $pdo->prepare(
            'SELECT Id_Documento, Tipo, Nombre_Archivo, Creado_En
             FROM Documentacion_Archivos WHERE Id_Empleado = ?'
        );
        $stmt->execute([$selected]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $document) {
            $documentsByType[$document['Tipo']] = $document;
        }

        if (!empty($profile['Fecha_Nacimiento'])) {
            $birth = new DateTimeImmutable($profile['Fecha_Nacimiento']);
            $today = new DateTimeImmutable('today');
            if ($birth <= $today) {
                $age = $birth->diff($today)->y . ' años';
            }
        }
        if (!empty($profile['Fecha_Ingreso'])) {
            $start = new DateTimeImmutable($profile['Fecha_Ingreso']);
            $today = new DateTimeImmutable('today');
            if ($start <= $today) {
                $diff = $start->diff($today);
                $monthsInCompany = (string) ($diff->y * 12 + $diff->m);
            }
        }
        if (in_array($profile['Tipo_Programa'] ?? '', ['PRACTICAS', 'RESIDENCIA'], true)) {
            $requiredDocuments = docTypes($profile['Tipo_Programa']);
        }
    }
}

$totalRequired = count($requiredDocuments);
$totalUploaded = count(array_intersect(array_keys($requiredDocuments), array_keys($documentsByType)));
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Documentación | Bravo Montacargas</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=5.0">
</head>
<body class="app-shell">
    <?php require __DIR__ . '/../../../partials/navbar.php'; ?>

    <main class="main-content doc-main">
        <header class="doc-heading">
            <div class="doc-heading-info">
                <h1>Documentación</h1>
                <p>Expedientes de practicantes y residentes profesionales.</p>
            </div>
            <div class="doc-user">
                <strong><?= docEsc($user['nombre']) ?></strong>
                <span class="doc-user-role"><?= docEsc($user['rol']) ?></span>
                <small><?= docEsc($user['puesto'] ?? '') ?> · <?= docEsc($user['area'] ?? '') ?></small>
                <a href="logout.php">Cerrar sesión de documentación</a>
                <?php if ($isAdmin): ?>
                    <a href="accounts.php">Administrar accesos</a>
                <?php endif; ?>
            </div>
        </header>

        <?php if (isset($_GET['ok'])): ?>
            <div class="doc-success" role="status">Los cambios se guardaron correctamente.</div>
        <?php endif; ?>

        <!-- 3. Listado: sin formulario hasta elegir un nombre. -->
        <section class="doc-card">
            <div class="doc-section-header">
                <h2>Practicantes</h2>
                <p>Selecciona un nombre para consultar o registrar su expediente.</p>
            </div>
            <div class="doc-table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Nombre</th>
                            <th>Estado</th>
                            <th>Área</th>
                            <th>Horas laboradas</th>
                            <th>Programa</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$employees): ?>
                            <tr><td colspan="5" class="doc-empty-state">No hay empleados registrados.</td></tr>
                        <?php else: ?>
                            <?php foreach ($employees as $employee): ?>
                                <tr>
                                    <td>
                                        <a href="?empleado=<?= (int) $employee['Id_Empleado'] ?>">
                                            <?= docEsc($employee['Nombre_Empleado']) ?>
                                        </a>
                                    </td>
                                    <td>
                                        <span class="doc-status <?= $employee['Activo'] ? 'active' : 'inactive' ?>">
                                            <?= $employee['Activo'] ? 'Activo' : 'Inactivo' ?>
                                        </span>
                                    </td>
                                    <td><?= docEsc($employee['Area'] ?? 'Sin área') ?></td>
                                    <td><?= docEsc((string) $employee['Horas']) ?> h</td>
                                    <td>
                                        <?php if ($employee['Tipo_Programa'] === 'RESIDENCIA'): ?>
                                            Residencia profesional
                                        <?php elseif ($employee['Tipo_Programa'] === 'PRACTICAS'): ?>
                                            Prácticas profesionales
                                        <?php else: ?>
                                            Sin clasificar
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <?php if ($profile): ?>
            <!-- 4. Perfil individual -->
            <section class="doc-card">
                <div class="doc-profile">
                    <div class="doc-profile-photo">
                        <img src="../../../public/img/icono-bm-usuario.png"
                             alt="Imagen predeterminada de perfil" class="doc-avatar">
                    </div>
                    <div class="doc-profile-info">
                        <h2><?= docEsc($profile['Nombre_Empleado']) ?></h2>
                        <p><strong>Edad:</strong> <?= docEsc($age) ?></p>
                        <p><strong>Universidad:</strong> <?= docEsc($profile['Universidad'] ?: 'Sin registrar') ?></p>
                        <p><strong>Estado donde trabaja:</strong> <?= docEsc($profile['Estado_Trabajo'] ?: 'Sin registrar') ?></p>
                        <p><strong>Área:</strong> <?= docEsc($profile['Area'] ?? 'Sin área') ?></p>
                        <p><strong>Horas laboradas:</strong> <?= docEsc((string) $profile['Horas']) ?> h</p>
                        <p><strong>Meses en la empresa:</strong> <?= docEsc($monthsInCompany) ?></p>
                        <p><strong>Programa:</strong>
                            <?= $profile['Tipo_Programa'] === 'RESIDENCIA'
                                ? 'Residencia profesional'
                                : ($profile['Tipo_Programa'] === 'PRACTICAS' ? 'Prácticas profesionales' : 'Sin clasificar') ?>
                        </p>
                    </div>
                </div>
            </section>

            <?php if ($isAdmin): ?>
                <!-- 5. Formulario: solo al seleccionar un empleado y solo ADMIN -->
                <section class="doc-card">
                    <div class="doc-section-header">
                        <h2>Registrar o actualizar expediente</h2>
                        <p>Completa la información del empleado seleccionado.</p>
                    </div>
                    <form method="post" action="profile.php" class="doc-profile-form">
                        <input type="hidden" name="csrf" value="<?= docEsc(docCsrf()) ?>">
                        <input type="hidden" name="empleado" value="<?= (int) $selected ?>">

                        <div class="doc-form-group">
                            <label for="universidad">Universidad</label>
                            <input id="universidad" name="universidad" maxlength="160"
                                   value="<?= docEsc($profile['Universidad'] ?? '') ?>"
                                   placeholder="Nombre de la universidad">
                        </div>
                        <div class="doc-form-group">
                            <label for="nacimiento">Fecha de nacimiento</label>
                            <input type="date" id="nacimiento" name="nacimiento"
                                   value="<?= docEsc($profile['Fecha_Nacimiento'] ?? '') ?>">
                        </div>
                        <div class="doc-form-group">
                            <label for="estado">Estado donde trabaja</label>
                            <input id="estado" name="estado" maxlength="100"
                                   value="<?= docEsc($profile['Estado_Trabajo'] ?? '') ?>"
                                   placeholder="Ej. San Luis Potosí">
                        </div>
                        <div class="doc-form-group">
                            <label for="ingreso">Fecha de ingreso</label>
                            <input type="date" id="ingreso" name="ingreso"
                                   value="<?= docEsc($profile['Fecha_Ingreso'] ?? '') ?>">
                        </div>
                        <div class="doc-form-group">
                            <label for="puesto">Puesto</label>
                            <input id="puesto" name="puesto" maxlength="100"
                                   value="<?= docEsc($profile['Puesto'] ?? '') ?>"
                                   placeholder="Ej. Practicante de IT">
                        </div>
                        <div class="doc-form-group">
                            <label for="programa">Tipo de programa</label>
                            <select id="programa" name="programa" required>
                                <option value="PRACTICAS" <?= ($profile['Tipo_Programa'] ?? '') === 'PRACTICAS' ? 'selected' : '' ?>>Prácticas profesionales</option>
                                <option value="RESIDENCIA" <?= ($profile['Tipo_Programa'] ?? '') === 'RESIDENCIA' ? 'selected' : '' ?>>Residencia profesional</option>
                            </select>
                        </div>
                        <div class="doc-form-actions">
                            <button class="doc-btn" type="submit">Guardar expediente</button>
                        </div>
                    </form>
                </section>
            <?php endif; ?>

            <!-- 6. Documentos: seis para prácticas y siete para residencia -->
            <?php if ($requiredDocuments): ?>
                <section class="doc-card">
                    <div class="doc-section-header">
                        <h2>Documentos requeridos</h2>
                        <p>Documentos cargados: <strong><?= $totalUploaded ?> de <?= $totalRequired ?></strong></p>
                    </div>
                    <div class="doc-grid">
                        <?php foreach ($requiredDocuments as $type => $label): ?>
                            <?php $document = $documentsByType[$type] ?? null; ?>
                            <article class="doc-item">
                                <h3><?= docEsc($label) ?></h3>
                                <?php if ($document): ?>
                                    <p class="doc-file-status">Documento cargado</p>
                                    <p><?= docEsc($document['Nombre_Archivo']) ?></p>
                                <?php else: ?>
                                    <p class="doc-file-pending">Documento pendiente</p>
                                <?php endif; ?>

                                <?php if ($isAdmin): ?>
                                    <?php if ($document): ?>
                                        <a class="doc-download"
                                           href="download.php?id=<?= (int) $document['Id_Documento'] ?>">
                                            Descargar documento
                                        </a>
                                    <?php endif; ?>
                                    <form action="upload.php" method="post" enctype="multipart/form-data"
                                          class="doc-upload-form">
                                        <input type="hidden" name="csrf" value="<?= docEsc(docCsrf()) ?>">
                                        <input type="hidden" name="empleado" value="<?= (int) $selected ?>">
                                        <input type="hidden" name="tipo" value="<?= docEsc($type) ?>">
                                        <input type="file" name="archivo" accept=".pdf,.jpg,.jpeg,.png" required>
                                        <button class="doc-btn" type="submit">
                                            <?= $document ? 'Reemplazar documento' : 'Subir documento' ?>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php else: ?>
                <section class="doc-card">
                    <p>Guarda primero el expediente y el tipo de programa para habilitar los documentos requeridos.</p>
                </section>
            <?php endif; ?>
        <?php elseif ($selected > 0): ?>
            <div class="doc-error" role="alert">No se encontró el empleado seleccionado.</div>
        <?php endif; ?>
    </main>
</div>
</body>
</html>
