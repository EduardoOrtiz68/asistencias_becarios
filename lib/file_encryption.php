<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/env.php';

// Formato v1: magic (8 bytes), IV (12), tag (16), ciphertext.
// La ruta y el MIME se autentican como AAD. No se almacenan claves en la BD.
const REG_FILE_MAGIC = "BRVENC01";
const REG_FILE_MAX_BYTES = 10 * 1024 * 1024;
const REG_FILE_OVERHEAD = 36;

function fileEncryptionKey(): string {
    static $cachedKey = null;
    static $envLoaded = false;

    if ($cachedKey !== null) {
        return $cachedKey;
    }

    $secret = getValueInEnv('REGISTROS_DOCUMENT_KEY');
    if (($secret === null || $secret === '') && !$envLoaded) {
        $envPath = __DIR__ . '/../.env';
        if (is_file($envPath) && is_readable($envPath)) {
            loadEnv($envPath);
        }
        $envLoaded = true;
        $secret = getValueInEnv('REGISTROS_DOCUMENT_KEY');
    }

    if (!is_string($secret) || !preg_match('/^[A-Za-z0-9+\/]{43}=$/D', $secret)) {
        throw new RuntimeException('Falta configurar REGISTROS_DOCUMENT_KEY (Base64 de 32 bytes aleatorios).');
    }
    $key = base64_decode($secret, true);
    if ($key === false || strlen($key) !== 32 || base64_encode($key) !== $secret) {
        throw new RuntimeException('Clave de documentos inválida.');
    }
    if (!extension_loaded('openssl')) {
        throw new RuntimeException('OpenSSL no está habilitado.');
    }

    $cachedKey = $key;
    return $cachedKey;
}

function encryptFileContents(string $plain, string $context): string {
    if ($plain === '' || strlen($plain) > REG_FILE_MAX_BYTES) throw new RuntimeException('Tamaño de documento inválido.');
    $iv = random_bytes(12);
    $tag = '';
    $encrypted = openssl_encrypt($plain, 'aes-256-gcm', fileEncryptionKey(), OPENSSL_RAW_DATA,
        $iv, $tag, REG_FILE_MAGIC . "\0" . $context, 16);
    if ($encrypted === false || strlen($tag) !== 16) throw new RuntimeException('No se pudo cifrar el documento.');
    return REG_FILE_MAGIC . $iv . $tag . $encrypted;
}

function decryptFileContents(string $blob, string $context): string {
    if (strlen($blob) <= REG_FILE_OVERHEAD || strlen($blob) > REG_FILE_MAX_BYTES + REG_FILE_OVERHEAD ||
        substr($blob, 0, 8) !== REG_FILE_MAGIC) throw new RuntimeException('Formato cifrado inválido.');
    $iv = substr($blob, 8, 12);
    $tag = substr($blob, 20, 16);
    $plain = openssl_decrypt(substr($blob, REG_FILE_OVERHEAD), 'aes-256-gcm', fileEncryptionKey(),
        OPENSSL_RAW_DATA, $iv, $tag, REG_FILE_MAGIC . "\0" . $context);
    if ($plain === false) throw new RuntimeException('No se pudo autenticar el documento cifrado.');
    return $plain;
}

function readBoundedFile(string $path, int $limit): string {
    $data = file_get_contents($path, false, null, 0, $limit + 1);
    if ($data === false || $data === '' || strlen($data) > $limit) throw new RuntimeException('No se pudo leer el archivo o excede el límite.');
    return $data;
}

/** Cifra desde un archivo y escribe únicamente ciphertext. No sobrescribe archivos. */
function encryptFile(string $source, string $destination, string $context): void {
    $plain = readBoundedFile($source, REG_FILE_MAX_BYTES);
    $blob = encryptFileContents($plain, $context);
    unset($plain);
    $handle = @fopen($destination, 'xb');
    if ($handle === false) throw new RuntimeException('No se pudo crear el archivo cifrado.');
    $ok = false;
    try {
        $length = strlen($blob);
        $offset = 0;
        while ($offset < $length) {
            $written = fwrite($handle, substr($blob, $offset, 65536));
            if ($written === false || $written === 0) throw new RuntimeException('Escritura incompleta.');
            $offset += $written;
        }
        if (!fflush($handle)) throw new RuntimeException('No se pudo finalizar el archivo.');
        $ok = true;
    } finally {
        fclose($handle);
        if (!$ok && !@unlink($destination)) error_log('[file encryption] Archivo cifrado incompleto pendiente de limpieza.');
    }
}

/** Devuelve los bytes autenticados; no crea una copia descifrada en disco. */
function decryptFile(string $source, string $context): string {
    return decryptFileContents(readBoundedFile($source, REG_FILE_MAX_BYTES + REG_FILE_OVERHEAD), $context);
}
