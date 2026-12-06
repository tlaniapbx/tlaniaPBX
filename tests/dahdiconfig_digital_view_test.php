<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * PBA-047 (registro de fallas de la interfaz, tlania-docs): en Config Hardware DAHDi, los encabezados de la
 * tabla «Hardware digital» (SPAN, ALARMAS, FRAMING/CODING, CANALES USADOS/TOTAL, CANAL-D, SEÑALIZACIÓN,
 * ACCIÓN) se enciman. mainstyle.css fija table-layout: fixed a toda table.table, así que las siete columnas
 * miden lo mismo y una palabra que no cabe (FRAMING/CODING, SEÑALIZACIÓN) invade la columna vecina. La tabla
 * lleva la clase notfixed (table-layout: auto), como las del CDR y bulkdids, y cada columna mide lo que su
 * encabezado; si la tabla queda más ancha que la caja, se desplaza dentro de un .table-container de Bulma.
 *
 * Uso: php tests/dahdiconfig_digital_view_test.php
 */
error_reporting(E_ALL);
$fails = 0;
function check($name, $ok, $detail = '')
{
    global $fails;
    echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n";
    if (!$ok) $fails++;
}
function __($s) { return $s; }

class FakeDigitalCards
{
    public function get_spans()
    {
        return array(1 => array('name' => 'WCTDM/0', 'devicetype' => 'Digium TE121', 'manufacturer' => 'Digium',
            'description' => 'T1/E1 Card', 'dsid' => '1', 'alarms' => 'OK', 'framing' => 'CCS', 'coding' => 'HDB3',
            'totchans' => 31, 'reserved_ch' => 16, 'signalling' => 'pri_cpe'));
    }
}

$dahdi_cards = new FakeDigitalCards();
$warnings = array();
set_error_handler(function ($no, $str, $file, $line) use (&$warnings) { $warnings[] = "$str ($line)"; return true; });
ob_start();
include dirname(__DIR__).'/dahdiconfig/views/dahdi_digital_hardware.php';
$html = ob_get_clean();
restore_error_handler();
check('digital hardware view renders without PHP warnings', count($warnings) === 0, implode('; ', array_slice($warnings, 0, 3)));

$doc = new DOMDocument();
@$doc->loadHTML('<?xml encoding="UTF-8"?><body>'.$html.'</body>');
$table = $doc->getElementById('digital_cards_table');
$classes = $table ? preg_split('/\s+/', trim($table->getAttribute('class'))) : array();
check('the digital cards table exists', $table !== NULL);
check('the digital cards table opts out of table-layout: fixed (class notfixed)', in_array('notfixed', $classes, TRUE),
    implode(' ', $classes));
check('the digital cards table keeps its table is-striped classes',
    in_array('table', $classes, TRUE) && in_array('is-striped', $classes, TRUE), implode(' ', $classes));
check('the digital cards table scrolls inside a Bulma .table-container',
    $table !== NULL && $table->parentNode instanceof DOMElement && $table->parentNode->getAttribute('class') === 'table-container');
check('the seven column headers are still there', $table !== NULL && $table->getElementsByTagName('th')->length === 7);
check('the span row is listed', strpos($html, 'Digium - T1/E1 Card [1]') !== FALSE);

// La regla que hace falta sigue en mainstyle.css: table.table fija, table.table.notfixed automática.
$css = file_get_contents(dirname(__DIR__).'/framework/amp_conf/htdocs/admin/assets/css/mainstyle.css');
check('mainstyle.css still lets table.table.notfixed use table-layout: auto',
    preg_match('/table\.table\.notfixed\s*\{[^}]*table-layout:\s*auto/s', $css) === 1);

echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
