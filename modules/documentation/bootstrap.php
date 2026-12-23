<?php
declare(strict_types=1);
// Conexión específica al esquema proporcionado para el módulo.
// En producción utiliza credenciales desde variables de entorno, no desde archivos públicos.
$host = getenv('DB_HOST') ?: '127.0.0.1';
$port = getenv('DB_PORT') ?: '3306';
$dbname = getenv('DB_NAME') ?: 'proyecto_asistencia';
$dbuser = getenv('DB_USER') ?: 'root';
$dbpass = getenv('DB_PASS') !== false ? getenv('DB_PASS') : '';
$charset = getenv('DB_CHARSET') ?: 'utf8mb4';
$pdo = new PDO("mysql:host=$host;port=$port;dbname=$dbname;charset=$charset", $dbuser, $dbpass, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
function docEsc(?string $value): string { return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function docCsrf(): string {
    if (empty($_SESSION['doc_csrf'])) $_SESSION['doc_csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['doc_csrf'];
}
function docCheckCsrf(): void {
    if (!hash_equals(docCsrf(), (string)($_POST['csrf'] ?? ''))) { http_response_code(403); exit('Solicitud no válida.'); }
}
function docUser(): ?array {
    global $pdo;
    // Administrador inicial autenticado contra users, sin contraseña duplicada.
    $legacyId = (int)($_SESSION['documentation_primary_admin_id'] ?? 0);
    if ($legacyId > 0) {
        $check = $pdo->prepare('SELECT user_id FROM users WHERE user_id=? AND nombre_usuario=? LIMIT 1');
        $check->execute([$legacyId, 'admin']);
        if ($check->fetchColumn()) return ['id'=>0,'rol'=>'ADMIN','nombre'=>'Administrador principal','area'=>'Administración','puesto'=>'Administrador del sistema'];
        unset($_SESSION['documentation_primary_admin_id']);
    }
    $id = (int)($_SESSION['documentation_access_id'] ?? 0);
    if ($id < 1) return null;
    $stmt = $pdo->prepare("SELECT a.Id_Acceso, a.Rol, e.Nombre_Empleado, ar.Nombre AS Area, p.Puesto FROM Documentacion_Accesos a JOIN Empleados e ON e.Id_Empleado=a.Id_Empleado LEFT JOIN Areas ar ON ar.Id_Area=e.Id_Area LEFT JOIN Documentacion_Perfiles p ON p.Id_Empleado=e.Id_Empleado WHERE a.Id_Acceso=? AND a.Activo=1 AND e.Activo=1");
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) { unset($_SESSION['documentation_access_id']); return null; }
    return ['id'=>(int)$row['Id_Acceso'], 'rol'=>$row['Rol'], 'nombre'=>$row['Nombre_Empleado'], 'area'=>$row['Area'], 'puesto'=>$row['Puesto']];
}
function docRequireLogin(): array {
    $user = docUser();
    if (!$user) { header('Location: login.php'); exit; }
    return $user;
}
function docRequireAdmin(): array {
    $user = docRequireLogin();
    if ($user['rol'] !== 'ADMIN') { http_response_code(403); exit('Acceso denegado.'); }
    return $user;
}
function docTypes(string $program): array {
    $types = ['IDENTIFICACION'=>'Identificación oficial','ACTA'=>'Acta de nacimiento','CURP'=>'CURP','DOMICILIO'=>'Comprobante de domicilio','ESTUDIOS'=>'Constancia de estudios','SEGURO'=>'Seguro facultativo'];
    if ($program === 'RESIDENCIA') $types['CARTA_ESCOLAR'] = 'Carta escolar';
    return $types;
}
