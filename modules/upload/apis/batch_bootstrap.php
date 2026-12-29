<?php
declare(strict_types=1);

// ==========================================
// SISTEMA SIGI
// IMPORTACIONES MASIVAS
// ==========================================

require_once __DIR__ . '/../../../config/permissions.php';

// ==========================================
// ENCABEZADOS HTTP
// ==========================================

header(
    'Content-Type: application/json; charset=utf-8'
);

header(
    'Cache-Control: no-store'
);

// ==========================================
// RESPUESTAS DE ERROR
// ==========================================

function batchError(
    string $msg,
    string $code = 'BATCH_ERROR',
    int $status = 422
): void {

    answerBackend(
        'error',
        $msg,
        $code,
        [],
        $status
    );

    exit;
}

// ==========================================
// VALIDACIÓN DE PERMISOS
// ==========================================

function batchRequire(
    string $kind,
    string $mode = 'api'
): void {

    // ==========================================
    // IMPORTACIÓN DE HORARIOS
    // ==========================================

    if ($kind === 'horarios') {

        requirePermissions(
            [
                'upload.horarios',
                'empleados.ver',
                'horarios.ver',
                'horarios.asignar'
            ],
            $mode
        );

    }

    // ==========================================
    // IMPORTACIÓN DE ASISTENCIAS
    // ==========================================

    elseif ($kind === 'asistencias') {

        requirePermissions(
            [
                'upload.asistencias',
                'empleados.ver',
                'asistencias.ver'
            ],
            $mode
        );

    }

    // ==========================================
    // TIPO DE IMPORTACIÓN NO VÁLIDO
    // ==========================================

    else {

        batchError(
            'Tipo de importación inválido.'
        );
    }
}

// ==========================================
// VALIDAR MÉTODO POST
// ==========================================

function batchPost(): void {

    if (
        ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
    ) {

        header('Allow: POST');

        batchError(
            'Método no permitido.',
            'METHOD_NOT_ALLOWED',
            405
        );
    }
}

// ==========================================
// VALIDAR TOKEN CSRF
// ==========================================

function batchCsrf($token): void {

    if (
        !is_string($token) ||
        !verifyCsrfToken($token)
    ) {

        batchError(
            'Token de seguridad inválido.',
            'INVALID_CSRF_TOKEN',
            403
        );
    }
}