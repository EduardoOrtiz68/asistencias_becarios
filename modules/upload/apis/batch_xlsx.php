<?php
declare(strict_types=1);

/*
 * SIGI - LECTOR DE ARCHIVOS XLSX
 *
 * Compatible con:
 * PHP 8+
 * SQL Server 2022 Express
 *
 * Lee archivos Office Open XML.
 * No ejecuta fórmulas.
 * No extrae archivos ZIP al disco.
 * No admite XLS, XLSM ni enlaces externos.
 */

const BATCH_ROWS_MAX = 3000;
const BATCH_XML_MAX = 16 * 1024 * 1024;

// ==========================================
// LEER DOCUMENTO XML
// ==========================================

function batchXml(
    ZipArchive $zip,
    string $entry,
    bool $optional = false
): ?DOMDocument {

    $stat = $zip->statName($entry);

    if ($stat === false && $optional) {
        return null;
    }

    if (
        !$stat ||
        $stat['size'] < 1 ||
        $stat['size'] > BATCH_XML_MAX
    ) {
        throw new InvalidArgumentException(
            'El Excel contiene una sección inválida o demasiado grande.'
        );
    }

    $xml = $zip->getFromName(
        $entry,
        BATCH_XML_MAX + 1
    );

    if (
        !is_string($xml) ||
        strlen($xml) !== (int) $stat['size'] ||
        stripos($xml, '<!DOCTYPE') !== false ||
        stripos($xml, '<!ENTITY') !== false
    ) {
        throw new InvalidArgumentException(
            'Contenido XML no permitido.'
        );
    }

    $doc = new DOMDocument();

    $doc->resolveExternals = false;
    $doc->substituteEntities = false;

    if (
        !@$doc->loadXML(
            $xml,
            LIBXML_NONET | LIBXML_COMPACT
        )
    ) {
        throw new InvalidArgumentException(
            'XML inválido en el Excel.'
        );
    }

    if ($doc->doctype !== null) {
        throw new InvalidArgumentException(
            'DOCTYPE no permitido.'
        );
    }

    return $doc;
}

// ==========================================
// OBTENER NODOS XML
// ==========================================

function batchNodes(
    DOMNode $node,
    string $name
): DOMNodeList {

    if (
        $node instanceof DOMDocument ||
        $node instanceof DOMElement
    ) {
        return $node->getElementsByTagNameNS(
            '*',
            $name
        );
    }

    throw new InvalidArgumentException(
        'Nodo Excel inválido.'
    );
}

// ==========================================
// OBTENER TEXTO DE CELDAS
// ==========================================

function batchText(DOMElement $node): string
{
    $text = '';

    foreach (batchNodes($node, 't') as $part) {

        if (
            $part->parentNode instanceof DOMElement &&
            $part->parentNode->localName === 'rPh'
        ) {
            continue;
        }

        $text .= $part->textContent;
    }

    return $text;
}

// ==========================================
// LEER ARCHIVO XLSX
// ==========================================

function batchReadXlsx(string $path): array
{
    if (
        !class_exists('ZipArchive') ||
        !class_exists('DOMDocument')
    ) {
        throw new RuntimeException(
            'Habilita zip y dom en PHP.'
        );
    }

    $zip = new ZipArchive();

    if ($zip->open($path, 0) !== true) {
        throw new InvalidArgumentException(
            'El archivo no es un XLSX válido.'
        );
    }

    try {

        // ==================================
        // VALIDAR CANTIDAD DE ARCHIVOS
        // ==================================

        if ($zip->numFiles > 1500) {
            throw new InvalidArgumentException(
                'Demasiadas partes en el Excel.'
            );
        }

        $total = 0;

        for ($i = 0; $i < $zip->numFiles; $i++) {

            $st = $zip->statIndex($i);

            $total += (int) ($st['size'] ?? 0);

            if ($total > 64 * 1024 * 1024) {
                throw new InvalidArgumentException(
                    'El Excel descomprimido excede el límite.'
                );
            }
        }

        // ==================================
        // LEER ESTRUCTURA DEL LIBRO
        // ==================================

        $workbook = batchXml(
            $zip,
            'xl/workbook.xml'
        );

        $rels = batchXml(
            $zip,
            'xl/_rels/workbook.xml.rels'
        );

        // ==================================
        // TEXTOS COMPARTIDOS
        // ==================================

        $sharedDoc = batchXml(
            $zip,
            'xl/sharedStrings.xml',
            true
        );

        $shared = [];

        if ($sharedDoc) {

            foreach (
                batchNodes($sharedDoc, 'si') as $item
            ) {

                if (count($shared) >= 50000) {
                    throw new InvalidArgumentException(
                        'Demasiados textos en el Excel.'
                    );
                }

                $shared[] = batchText($item);
            }
        }

        // ==================================
        // OBTENER HOJAS
        // ==================================

        $sheets = batchNodes(
            $workbook,
            'sheet'
        );

        if ($sheets->length > 100) {
            throw new InvalidArgumentException(
                'Máximo 100 hojas.'
            );
        }

        $all = [];
        $rowCount = 0;

        // ==================================
        // CONFIGURACIÓN DE FECHAS
        // ==================================

        $props = batchNodes(
            $workbook,
            'workbookPr'
        )->item(0);

        $date1904 = (
            $props instanceof DOMElement &&
            in_array(
                strtolower(
                    $props->getAttribute('date1904')
                ),
                ['1', 'true'],
                true
            )
        );

        // ==================================
        // PROCESAR CADA HOJA
        // ==================================

        foreach ($sheets as $sheet) {

            $rid = $sheet->getAttributeNS(
                'http://schemas.openxmlformats.org/officeDocument/2006/relationships',
                'id'
            );

            if ($rid === '') {

                $rid = $sheet->getAttributeNS(
                    'http://purl.oclc.org/ooxml/officeDocument/relationships',
                    'id'
                );
            }

            $entry = null;

            // ==================================
            // LOCALIZAR ARCHIVO DE HOJA
            // ==================================

            foreach (
                batchNodes($rels, 'Relationship') as $rel
            ) {

                if (
                    $rel->getAttribute('Id') !== $rid
                ) {
                    continue;
                }

                if (
                    $rel->getAttribute('TargetMode') === 'External' ||
                    !preg_match(
                        '~/worksheet$~',
                        $rel->getAttribute('Type')
                    )
                ) {
                    throw new InvalidArgumentException(
                        'Hoja inválida.'
                    );
                }

                $target = $rel->getAttribute(
                    'Target'
                );

                $entry = strpos($target, '/') === 0
                    ? ltrim($target, '/')
                    : 'xl/' . $target;

                if (
                    !preg_match(
                        '~^xl/worksheets/[A-Za-z0-9_.-]+\.xml$~D',
                        $entry
                    )
                ) {
                    throw new InvalidArgumentException(
                        'Ruta de hoja no permitida.'
                    );
                }

                break;
            }

            if (!$entry) {
                throw new InvalidArgumentException(
                    'Hoja no disponible.'
                );
            }

            // ==================================
            // LEER XML DE LA HOJA
            // ==================================

            $doc = batchXml(
                $zip,
                $entry
            );

            $rows = [];
            $prev = 0;

            // ==================================
            // RECORRER FILAS
            // ==================================

            foreach (
                batchNodes($doc, 'row') as $r
            ) {

                $raw = $r->getAttribute('r');

                if (
                    !preg_match(
                        '/^[1-9][0-9]{0,6}$/D',
                        $raw
                    )
                ) {
                    throw new InvalidArgumentException(
                        'Fila de Excel inválida.'
                    );
                }

                $index = (int) $raw;

                if ($index <= $prev) {
                    throw new InvalidArgumentException(
                        'Filas duplicadas o desordenadas.'
                    );
                }

                $prev = $index;
                $cells = [];

                // ==================================
                // LEER CELDAS
                // ==================================

                foreach (
                    batchNodes($r, 'c') as $cell
                ) {

                    $ref = $cell->getAttribute('r');

                    if (
                        !preg_match(
                            '/^([A-C])([1-9][0-9]*)$/D',
                            $ref,
                            $m
                        )
                    ) {
                        continue;
                    }

                    if ((int) $m[2] !== $index) {
                        throw new InvalidArgumentException(
                            'Referencia de celda inválida.'
                        );
                    }

                    $col = $m[1];

                    if (isset($cells[$col])) {
                        throw new InvalidArgumentException(
                            'Celda duplicada.'
                        );
                    }

                    // ==================================
                    // DETECTAR FÓRMULAS
                    // ==================================

                    $formula = batchNodes(
                        $cell,
                        'f'
                    )->length > 0;

                    $type = $cell->getAttribute('t');

                    $v = batchNodes(
                        $cell,
                        'v'
                    )->item(0);

                    $value = $v
                        ? $v->textContent
                        : '';

                    // ==================================
                    // TEXTO COMPARTIDO
                    // ==================================

                    if ($type === 's') {

                        if (
                            !ctype_digit($value) ||
                            !array_key_exists(
                                (int) $value,
                                $shared
                            )
                        ) {
                            throw new InvalidArgumentException(
                                'Texto compartido inválido.'
                            );
                        }

                        $value = $shared[
                            (int) $value
                        ];

                    } elseif ($type === 'inlineStr') {

                        $is = batchNodes(
                            $cell,
                            'is'
                        )->item(0);

                        $value = $is instanceof DOMElement
                            ? batchText($is)
                            : '';
                    }

                    $cells[$col] = [
                        'value' => $value,
                        'type' => $type,
                        'formula' => $formula
                    ];
                }

                // ==================================
                // IGNORAR FILAS VACÍAS
                // ==================================

                $hasData = array_filter(
                    $cells,
                    static function ($c) {

                        return (
                            preg_match(
                                '/[^\p{Z}\s]/u',
                                $c['value']
                            ) === 1 ||
                            $c['formula']
                        );
                    }
                );

                if ($hasData) {

                    $rows[$index] = $cells;

                    $rowCount++;

                    if (
                        $rowCount >
                        BATCH_ROWS_MAX + 200
                    ) {
                        throw new InvalidArgumentException(
                            'El libro supera el límite de filas.'
                        );
                    }
                }
            }

            // ==================================
            // GUARDAR HOJA PROCESADA
            // ==================================

            $all[] = [
                'rows' => $rows,
                'name' => $sheet->getAttribute('name')
            ];
        }

        // ==================================
        // RESULTADO
        // ==================================

        return [
            'sheets' => $all,
            'date1904' => $date1904
        ];

    } finally {

        $zip->close();
    }
}