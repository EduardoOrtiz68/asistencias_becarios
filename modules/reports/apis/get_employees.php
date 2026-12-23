<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
try {
    $pdo=getConnection();
    $rows=$pdo->query("SELECT E.Id_Empleado AS id_empleado,E.Clave AS clave,E.Nombre_Empleado AS nombre,
        E.Activo AS activo,E.Id_Sucursal AS id_sucursal,S.Nombre AS sucursal
        FROM Empleados E LEFT JOIN Sucursales S ON S.Id_Sucursal=E.Id_Sucursal
        ORDER BY E.Nombre_Empleado,E.Id_Empleado")->fetchAll(PDO::FETCH_ASSOC);
    $branches=$pdo->query('SELECT Id_Sucursal AS id_sucursal,Nombre AS nombre FROM Sucursales ORDER BY Nombre')->fetchAll(PDO::FETCH_ASSOC);
    answerBackend('success','Empleados obtenidos.','',['empleados'=>$rows,'sucursales'=>$branches,'mes'=>date('Y-m')],200);
} catch(Throwable $error){
    error_log('[reports/catalog] '.$error->getMessage());
    answerBackend('error','No se pudo cargar el catálogo.','REPORT_CATALOG_ERROR',[],500);
}
