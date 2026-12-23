<?php
declare(strict_types=1);
require_once __DIR__ . '/../../../lib/file_encryption.php';

// Almacenamiento local fuera de DOCUMENT_ROOT: los enlaces son a la API autenticada.
// REGISTROS_ARCHIVOS_DIR permite configurar otra ruta privada absoluta.
function employeeStorageRoot(bool $create = false): string {
    $documentRoot = $_SERVER['DOCUMENT_ROOT'] ?? '';
    if (!is_string($documentRoot) || $documentRoot === '') throw new RuntimeException('Raíz web no definida.');
    $public = realpath($documentRoot);
    if (!$public) throw new RuntimeException('No se pudo identificar la raíz web.');
    $configured = getenv('REGISTROS_ARCHIVOS_DIR');
    $root = $configured !== false && $configured !== '' ? $configured : dirname($public) . DIRECTORY_SEPARATOR . 'registros_privado' . DIRECTORY_SEPARATOR . 'archivos_empleados';
    // Nunca crear carpetas dentro de htdocs por una configuración errónea.
    $parent = $root;
    while (!is_dir($parent)) {
        $next = dirname($parent);
        if ($next === $parent) throw new RuntimeException('Ruta de almacenamiento inválida.');
        $parent = $next;
    }
    $ancestor = realpath($parent);
    if (!$ancestor || employeePathInside($ancestor, $public)) throw new RuntimeException('El almacenamiento debe estar fuera de la raíz web.');
    if (!is_dir($root) && $create && !mkdir($root, 0700, true) && !is_dir($root)) throw new RuntimeException('No se pudo crear el almacenamiento.');
    $resolved = realpath($root);
    if (!$resolved || !is_dir($resolved) || employeePathInside($resolved, $public)) throw new RuntimeException('Almacenamiento privado no disponible.');
    return $resolved;
}

function employeePathInside(string $path, string $root): bool {
    $normalize = static function (string $s): string {
        $s = rtrim(str_replace('\\', '/', $s), '/');
        return DIRECTORY_SEPARATOR === '\\' ? strtolower($s) : $s;
    };
    $a = $normalize($path); $b = $normalize($root);
    return $a === $b || strpos($a, $b . '/') === 0;
}

function employeeStoragePath(string $relative, bool $create = false): string {
    if (!preg_match('~^[1-9][0-9]*/[a-f0-9]{40}\.(pdf|jpg|png|enc)$~D', $relative)) throw new RuntimeException('Ruta de archivo inválida.');
    $root = employeeStorageRoot($create);
    [$id, $name] = explode('/', $relative);
    $dir = $root . DIRECTORY_SEPARATOR . $id;
    if ($create && !is_dir($dir) && !mkdir($dir, 0700) && !is_dir($dir)) throw new RuntimeException('No se pudo crear la carpeta del empleado.');
    $realDir = realpath($dir);
    if (!$realDir || !employeePathInside($realDir, $root) || is_link($dir)) throw new RuntimeException('Carpeta del empleado inválida.');
    $path = $realDir . DIRECTORY_SEPARATOR . $name;
    if (is_link($path)) throw new RuntimeException('Archivo inválido.');
    if (file_exists($path) && !employeePathInside((string)realpath($path), $root)) throw new RuntimeException('Archivo fuera de almacenamiento.');
    return $path;
}

function employeeUploadInfo(array $file): array {
    if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null) ||
        !is_uploaded_file($file['tmp_name'])) throw new InvalidArgumentException('No se recibió un archivo válido. Comprueba el límite de PHP.');
    $size = filesize($file['tmp_name']);
    if ($size === false || $size < 1 || $size > 10 * 1024 * 1024) throw new InvalidArgumentException('El archivo debe pesar como máximo 10 MB.');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $types = ['application/pdf'=>'pdf', 'image/jpeg'=>'jpg', 'image/png'=>'png'];
    if (!isset($types[$mime])) throw new InvalidArgumentException('Solo se permiten PDF, JPG y PNG.');
    if ($mime !== 'application/pdf') {
        $info = @getimagesize($file['tmp_name']);
        if (!$info || ($info['mime'] ?? '') !== $mime) throw new InvalidArgumentException('La imagen no es válida.');
    } else {
        $header = file_get_contents($file['tmp_name'], false, null, 0, 5);
        if ($header !== '%PDF-') throw new InvalidArgumentException('El PDF no es válido.');
    }
    $name = $file['name'] ?? '';
    if (!is_string($name) || !mb_check_encoding($name, 'UTF-8')) throw new InvalidArgumentException('Nombre de archivo inválido.');
    $name = basename(str_replace('\\', '/', $name));
    $name = trim(preg_replace('/[\x00-\x1F\x7F]/u', '', $name));
    if ($name === '') $name = 'documento.' . $types[$mime];
    $name = mb_substr($name, 0, 230);
    return ['name'=>$name,'size'=>$size,'mime'=>$mime,'extension'=>$types[$mime]];
}


function employeeDocumentContext(string $relative, string $mime): string {
    return 'employee-document:' . $relative . "\0" . $mime;
}

function employeeDocumentPath(string $relative, int $id, bool $create=false): string {
    if (strpos($relative, $id . '/') !== 0) throw new RuntimeException('La ruta no pertenece al empleado.');
    return employeeStoragePath($relative, $create);
}
