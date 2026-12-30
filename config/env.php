<?php
declare(strict_types=1);

/**
 * lo que hace esta funcion es cargar nuestroa rchivo .env donde guardamos las claves
 * de nuestra conexion a la base de datos 
 * @param string $rutaArchivo
 * @throws RuntimeException
 * @return void
 */
function loadEnv(string $rutaArchivo): void
{
    if (!is_file($rutaArchivo) || !is_readable($rutaArchivo)) {
        throw new RuntimeException('No se pudo leer el archivo .env en: ' . $rutaArchivo);
    }

    $lineas = file($rutaArchivo, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lineas === false) {
        throw new RuntimeException('Error al leer las líneas del archivo .env');
    }

    foreach ($lineas as $linea) {
        $linea = trim($linea);

        // Ignorar comentarios y líneas vacías
        if ($linea === '' || str_starts_with($linea, '#')) {
            continue;
        }

        // Quitar prefijo "export " si alguien lo usa
        if (str_starts_with($linea, 'export ')) {
            $linea = trim(substr($linea, 7));
        }

        $partes = explode('=', $linea, 2);
        if (count($partes) !== 2) {
            continue;
        }

        $clave = trim($partes[0]);
        $valor = trim($partes[1]);

        // Quitar comillas dobles o simples envolventes
        if (
            (str_starts_with($valor, '"') && str_ends_with($valor, '"')) ||
            (str_starts_with($valor, "'") && str_ends_with($valor, "'"))
        ) {
            $valor = substr($valor, 1, -1);
        }

        // No sobrescribir variables ya definidas en el entorno del servidor
        if (getenv($clave) === false && !array_key_exists($clave, $_ENV)) {
            putenv($clave . '=' . $valor);
            $_ENV[$clave] = $valor;
            $_SERVER[$clave] = $valor;
        }
    }
}


//cuando cargamos nuestras variables .env esta funcion nos ayudara para
//obtener el valor en especifico de un campo del .env
function getValueInEnv(string $clave, ?string $porDefecto = null): ?string
{
    $valor = $_ENV[$clave] ?? getenv($clave);
    if ($valor === false || $valor === null) {
        return $porDefecto;
    }
    return (string) $valor;
}