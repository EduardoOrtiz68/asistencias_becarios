<?php
// Variables opcionales: $uploadTab = empleados|horarios|asistencias.
$tabs=[
    ['empleados','Practicantes','index.php',['upload.importar','empleados.ver','empleados.crear','departamentos.gestionar','sucursales.gestionar','documentos.estado']],
    ['horarios','Horarios','batch.php?tipo=horarios',['upload.horarios','empleados.ver','horarios.ver','horarios.asignar']],
    ['asistencias','Asistencias','batch.php?tipo=asistencias',['upload.asistencias','empleados.ver','asistencias.ver']]
];
?>
<nav class="up-section-tabs" aria-label="Importaciones">
<?php foreach($tabs as [$key,$label,$href,$permissions]): ?>
    <?php if (count(array_filter($permissions,'hasPermission'))===count($permissions)): ?>
        <a href="<?= e($href) ?>"<?= ($uploadTab??'empleados')===$key?' aria-current="page"':'' ?>><?= e($label) ?></a>
    <?php endif; ?>
<?php endforeach; ?>
</nav>
