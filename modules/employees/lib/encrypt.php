<?php
declare(strict_types=1);
require_once __DIR__ . '/../../config/env.php'; // Ajusta la ruta si loadEnv/getValueInEnv están en otro archivo

const ENCRYPT_MAGIC   = 'E25G';
const ENCRYPT_VERSION = 1;
const GCM_CIPHER      = 'aes-256-gcm';
const GCM_IV_BYTES    = 12;
const GCM_TAG_BYTES   = 16;

/**
 * Carga el .env si aún no se ha cargado y deriva la clave de 256 bits desde secret_key.
 */
function getSecretKey256(?string $envPath = null): string
{
    if ($envPath !== null && getValueInEnv('secret_key') === null) {
        loadEnv($envPath);
    }

    $secret = getValueInEnv('secret_key');
    if ($secret === null || $secret === '') {
        throw new RuntimeException('No se encontró "secret_key" en el entorno (.env).');
    }

    // Deriva exactamente 32 bytes (256 bits) para AES-256-GCM.
    return hash('sha256', $secret, true);
}

/**
 * Cifra un archivo en disco usando AES-256-GCM y escribe el resultado atómicamente.
 */
function encryptFile(string $sourcePath, string $destPath, ?string $envPath = null): void
{
    if (!is_file($sourcePath) || !is_readable($sourcePath)) {
        throw new RuntimeException('No se puede leer el archivo origen para cifrar.');
    }

    $plaintext = file_get_contents($sourcePath);
    if ($plaintext === false) {
        throw new RuntimeException('Error al leer el contenido del archivo origen.');
    }

    $key = getSecretKey256($envPath);
    $iv  = random_bytes(GCM_IV_BYTES);
    $tag = '';

    $ciphertext = openssl_encrypt(
        $plaintext,
        GCM_CIPHER,
        $key,
        OPENSSL_RAW_DATA,
        $iv,
        $tag,
        '', // AAD opcional (puedes pasar por ejemplo $relativePath si quieres ligarlo)
        GCM_TAG_BYTES
    );

    if ($ciphertext === false || strlen($tag) !== GCM_TAG_BYTES) {
        throw new RuntimeException('Falló el cifrado AES-256-GCM.');
    }

    $packet = ENCRYPT_MAGIC
        . chr(ENCRYPT_VERSION)
        . $iv
        . $tag
        . $ciphertext;

    writeFileAtomic($destPath, $packet);
}

/**
 * Descifra un archivo cifrado con encryptFile() y devuelve los bytes originales.
 */
function decryptFileToString(string $encryptedPath, ?string $envPath = null): string
{
    if (!is_file($encryptedPath) || !is_readable($encryptedPath)) {
        throw new RuntimeException('No se puede leer el archivo cifrado.');
    }

    $packet = file_get_contents($encryptedPath);
    if ($packet === false) {
        throw new RuntimeException('Error al leer el archivo cifrado.');
    }

    $headerLen = strlen(ENCRYPT_MAGIC) + 1 + GCM_IV_BYTES + GCM_TAG_BYTES;
    if (strlen($packet) < $headerLen) {
        throw new RuntimeException('Archivo cifrado corrupto o incompleto.');
    }

    $magic   = substr($packet, 0, 4);
    $version = ord($packet[4]);
    if ($magic !== ENCRYPT_MAGIC || $version !== ENCRYPT_VERSION) {
        throw new RuntimeException('Encabezado de archivo cifrado no válido.');
    }

    $offset     = 5;
    $iv         = substr($packet, $offset, GCM_IV_BYTES);
    $offset    += GCM_IV_BYTES;
    $tag        = substr($packet, $offset, GCM_TAG_BYTES);
    $offset    += GCM_TAG_BYTES;
    $ciphertext = substr($packet, $offset);

    $key = getSecretKey256($envPath);

    $plaintext = openssl_decrypt(
        $ciphertext,
        GCM_CIPHER,
        $key,
        OPENSSL_RAW_DATA,
        $iv,
        $tag
    );

    if ($plaintext === false) {
        throw new RuntimeException('Fallo de autenticación o secret_key incorrecta.');
    }

    return $plaintext;
}

/**
 * Descifra un archivo en disco hacia otra ruta de forma atómica.
 */
function decryptFile(string $encryptedPath, string $destPath, ?string $envPath = null): void
{
    $plaintext = decryptFileToString($encryptedPath, $envPath);
    writeFileAtomic($destPath, $plaintext);
}

function writeFileAtomic(string $destPath, string $content): void
{
    $dir = dirname($destPath);
    if (!is_dir($dir)) {
        throw new RuntimeException('La carpeta destino no existe.');
    }

    $tmpPath = tempnam($dir, '.enc_tmp_');
    if ($tmpPath === false) {
        throw new RuntimeException('No se pudo crear archivo temporal.');
    }

    chmod($tmpPath, 0600);
    $written = file_put_contents($tmpPath, $content);
    if ($written === false || $written !== strlen($content)) {
        @unlink($tmpPath);
        throw new RuntimeException('Error al escribir el archivo destino.');
    }

    if (!rename($tmpPath, $destPath)) {
        @unlink($tmpPath);
        throw new RuntimeException('No se pudo mover el archivo cifrado a su destino final.');
    }
}
