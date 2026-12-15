<?php

declare(strict_types=1);

$output = __DIR__ . '/../output/pdf/roadmap_integracion_ml_alegra_insectmes.pdf';
$dir = dirname($output);
if (!is_dir($dir)) {
    mkdir($dir, 0777, true);
}

function latin(string $text): string
{
    return $text;
}

function wrapText(string $text, int $width = 92): array
{
    $lines = [];
    foreach (preg_split('/\R/', $text) as $paragraph) {
        $paragraph = trim($paragraph);
        if ($paragraph === '') {
            $lines[] = '';
            continue;
        }
        $words = preg_split('/\s+/', $paragraph);
        $line = '';
        foreach ($words as $word) {
            $candidate = $line === '' ? $word : $line . ' ' . $word;
            if (strlen($candidate) > $width && $line !== '') {
                $lines[] = $line;
                $line = $word;
            } else {
                $line = $candidate;
            }
        }
        if ($line !== '') {
            $lines[] = $line;
        }
    }
    return $lines;
}

function pdfEscape(string $text): string
{
    return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], latin($text));
}

function pageStream(array $title, array $sections): string
{
    $commands = [];
    $commands[] = '0.10 0.18 0.24 rg';
    $commands[] = '30 800 535 24 re f';
    $commands[] = 'BT /F2 16 Tf 1 1 1 rg 42 808 Td (' . pdfEscape($title[0]) . ') Tj ET';
    $commands[] = 'BT /F1 9 Tf 0.25 0.30 0.35 rg 42 785 Td (' . pdfEscape($title[1]) . ') Tj ET';

    $y = 752;
    foreach ($sections as $section) {
        if ($y < 90) {
            break;
        }
        $commands[] = 'BT /F2 12 Tf 0.10 0.18 0.24 rg 42 ' . $y . ' Td (' . pdfEscape($section['heading']) . ') Tj ET';
        $y -= 20;
        foreach (wrapText($section['body'], 92) as $line) {
            if ($line === '') {
                $y -= 8;
                continue;
            }
            $commands[] = 'BT /F1 9.5 Tf 0.16 0.20 0.24 rg 50 ' . $y . ' Td (' . pdfEscape($line) . ') Tj ET';
            $y -= 14;
        }
        $y -= 12;
    }

    $commands[] = 'BT /F1 8 Tf 0.45 0.48 0.52 rg 42 38 Td (InsectMES | Roadmap actualizado | 07-12-2026) Tj ET';
    return implode("\n", $commands) . "\n";
}

$pages = [
    [
        ['Roadmap actualizado', 'Integracion Mercado Libre + Alegra + InsectMES'],
        [
            ['heading' => 'Estado actual', 'body' => 'La base del primer paso ya esta implementada y configurada en el entorno local. Las credenciales se mantienen fuera del codigo y no se incluyen en este documento.'],
            ['heading' => 'Listo y fuera del backlog', 'body' => 'Aplicacion de Mercado Libre identificada y configurada en el proyecto. Credenciales existentes de Alegra cargadas. Validacion real de la API de Alegra completada con respuesta HTTP 200.'],
            ['heading' => 'Flujo construido', 'body' => 'Mercado Libre puede alimentar la cola de ventas; InsectMES conserva el pedido, cliente, productos y factura; Alegra queda disponible para alta de contactos y emision de facturas.'],
            ['heading' => 'Operacion local', 'body' => 'Migraciones aplicadas, endpoints ALEGRA-CONTACTS y ALEGRA-INVOICES activos, interfaz de integraciones disponible en InsectMES, pruebas automatizadas y compilacion completadas.'],
        ],
    ],
    [
        ['Siguientes entregables', 'Pendientes para cerrar el primer paso en ambiente real'],
        [
            ['heading' => '1. OAuth de Mercado Libre', 'body' => 'Autorizar la cuenta vendedora y almacenar el access token y refresh token de forma segura. El Client ID y Client Secret de la aplicacion ya estan configurados; falta completar la autorizacion de la cuenta.'],
            ['heading' => '2. Redirect URI y webhook', 'body' => 'Definir una URL publica HTTPS, registrarla en Mercado Libre y apuntar el webhook al endpoint del proyecto. La URL local solo debe usarse para pruebas controladas.'],
            ['heading' => '3. Prueba de venta completa', 'body' => 'Ejecutar una venta real o de prueba: venta en Mercado Libre, recepcion del evento, consulta de la orden, alta o reutilizacion del cliente en Alegra, mapeo de producto y emision de factura.'],
            ['heading' => '4. Reglas contables y de catalogo', 'body' => 'Confirmar SKU, impuestos, moneda, almacen, precio, descuentos, envio, metodo de pago y fechas. Validar que una repeticion no cree clientes, pedidos ni facturas duplicadas.'],
            ['heading' => '5. Observabilidad', 'body' => 'Revisar reintentos, errores y conciliacion desde InsectMES; dejar un worker o scheduler activo para procesar la cola y alertar fallos de Alegra o Mercado Libre.'],
        ],
    ],
    [
        ['Fase 2 y salida a produccion', 'Portal de facturas y despliegue seguro'],
        [
            ['heading' => 'Portal de facturas', 'body' => 'Landing separada para que el comprador consulte su factura mediante un enlace firmado que incluya la orden y una caducidad de 72 horas. El enlace debe ser de un solo uso o revocable y no debe exponer datos sensibles.'],
            ['heading' => 'Mensajeria en Mercado Libre', 'body' => 'Al confirmarse la entrega, enviar el aviso al comprador con la ventana de 72 horas y el enlace unico. Registrar entrega, apertura, solicitud, expiracion y reactivacion.'],
            ['heading' => 'Interface InsectMES', 'body' => 'Mostrar facturas emitidas, estado del enlace, errores de entrega y una accion autorizada para reactivar la ventana cuando el mensaje no haya llegado.'],
            ['heading' => 'Produccion', 'body' => 'Publicar con HTTPS, variables secretas en el proveedor de despliegue, backups, logs sin tokens, cron o worker permanente, politica de reintentos y una prueba de recuperacion.'],
            ['heading' => 'Criterio de cierre', 'body' => 'El primer paso se considera cerrado cuando una venta de prueba se refleja sin duplicados en Mercado Libre, InsectMES y Alegra, con evidencia de cliente, orden, producto, factura y trazabilidad.'],
        ],
    ],
];

$objects = [
    1 => '<< /Type /Catalog /Pages 2 0 R >>',
    2 => '',
];
$kids = [];
$font1 = 9;
$font2 = 10;

foreach ($pages as $index => $page) {
    $pageObject = 3 + ($index * 2);
    $streamObject = $pageObject + 1;
    $kids[] = $pageObject . ' 0 R';
    $objects[$pageObject] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 ' . $font1 . ' 0 R /F2 ' . $font2 . ' 0 R >> >> /Contents ' . $streamObject . ' 0 R >>';
    $stream = pageStream($page[0], $page[1]);
    $objects[$streamObject] = '<< /Length ' . strlen($stream) . " >>\nstream\n" . $stream . 'endstream';
}

$objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($pages) . ' >>';
$objects[$font1] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
$objects[$font2] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';

$pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
$offsets = [0];
foreach ($objects as $number => $object) {
    $offsets[$number] = strlen($pdf);
    $pdf .= $number . " 0 obj\n" . $object . "\nendobj\n";
}
$xref = strlen($pdf);
$pdf .= "xref\n0 " . (max(array_keys($objects)) + 1) . "\n";
$pdf .= "0000000000 65535 f \n";
for ($i = 1; $i <= max(array_keys($objects)); $i++) {
    $pdf .= sprintf('%010d 00000 n ', $offsets[$i]) . "\n";
}
$pdf .= "trailer\n<< /Size " . (max(array_keys($objects)) + 1) . " /Root 1 0 R /Info << /Title (Roadmap ML Alegra InsectMES) /Author (InsectMES) >> >>\nstartxref\n" . $xref . "\n%%EOF\n";

file_put_contents($output, $pdf);
echo "Generated: {$output}\n";

