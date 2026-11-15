# PHP85_COMPATIBILITY — compatibilidad PHP 8.5 (destino) y PHP 8.3 (piso)

Fuente de evidencia: línea base 2026-11-15 (TEST_RESULTS.md). PHP local de desarrollo: 8.5.12. Herramienta: PHPCompatibility 10.0.0-alpha2, `testVersion 8.3-8.5` (override del 8.3-8.4 del phpcs.xml).

## Resumen

| Verificación | Resultado | Estado |
|---|---|---|
| Sintaxis (php -l) sobre 571 PHP versionados, PHP 8.5.12 | 571 OK / 0 fail | **Verificado** |
| PHPCompatibility 8.3–8.5 (651 archivos) | 3 ERROR + 22 WARNING en 14 archivos | **ejecutada — correcciones pendientes** |
| Ejecución real E_ALL por módulo | sin resultados aún | **No probado** (Fase 4) |
| PHPUnit (no existe suite aún) | — | **No probado** |

## Hallazgos ERROR

| # | Ubicación | Sniff / problema | Clasificación | Disposición |
|---|---|---|---|---|
| E1 | `core/functions.inc.php:2086` | `RemovedHexadecimalNumericStrings` — string `'0x68'` | **código vivo — core** (rama muerta Asterisk < 1.4) | **CORREGIDO Y VERIFICADO 2026-11-15**: reemplazado por `'104'` (mismo valor); php -l OK, phpcs scoped exit 0, dialplan_engine_test.php ALL PASS |
| E2 | `framework/.../libraries/pear/PEAR.php:53` | `track_errors` ini deprecado 7.2, eliminado 8.0 | vendor (PEAR 1.10.18 vendido) | **RESUELTO 2026-11-15**: la línea vendor se deja intacta y se documenta como no-op probado en PHP ≥ 8.0 con `phpcs:ignore` + comentario; regresión `db_connect_test.php` ALL PASS |
| E3 | `framework/.../libraries/pear/PEAR.php:908` | `ArgumentFunctionsReportCurrentValue.Changed` | vendor | **ACEPTADO como deuda TD-3** (nuance de logging interno de PEAR): queda como único ERROR repo, visible a propósito; no se reestructura el manejo de errores de PEAR sin decisión de vendor |

## Hallazgos WARNING relevantes

| # | Ubicación | Problema | Clasificación | Disposición |
|---|---|---|---|---|
| W1 | PEAR.php:221,238 + DB.php:1005 | `trigger_error(E_USER_ERROR)` deprecado en PHP 8.4 | vendor | Documentar; el vendor se toca solo con parche mínimo justificado |
| W2 | PEAR.php:777 ×2 | `dl()` deprecado desde 5.3 | vendor (rama no tomada en runtime moderno) | Documentar |
| W3 | superfecta/includes/superfecta_base.php:1250; superfecta/agi/phpagi.php:1779; framework/amp_conf/agi-bin/phpagi.php:1782 | `debug_backtrace` + parámetro por referencia (`NeedsInspection`) | código vivo (AGI callerID + phpagi dupes) | **VERIFICADO 2026-11-15**: inspección de los 3 sitios — ningún parámetro se muta; heurística conservadora del sniff; aceptado sin cambio (TD-7) |
| W4 | directory/agi-bin/directory.lib.php ×4; paging/agi-bin/page.agi ×2; core/install.php ×2 | nombres `__*` reservados (estilo; funcionan) | código vivo | Backlog LOW — renombrar al tocar cada archivo |
| W5 | build/5.0/files/rqlite.php:1207,1302 | `curl_close()` deprecado en PHP 8.5 | árbol legacy `build/5.0` (fuera del pipeline activo) | Nota — no corregir salvo que se re-active el árbol |
| W6 | framework/amp_conf/astetc/vm_email.inc, vm_general.inc; userman/functions.inc/auth/issabelpbx.php | `NoCodeFound` — sin código PHP detectable (¿short open tags?) | mixto: los .inc son config de voicemail (no PHP); **userman auth .php exige inspección** | Inspección inmediata en Fase 3: si userman/auth/issabelpbx.php depende de `<?` corto, el auth de userman puede servir archivos vacíos con `short_open_tag=Off` |

## Discrepancias tool vs grep — RESUELTAS por el explorador (Fase 2)

- `each()`: grep crudo 29 → **0 reales**: todos son jQuery `.each(` en vistas (JS). No deuda.
- `mysql_*`: grep crudo 27 → **0 llamadas ext/mysql**: nombres de columnas (cidlookup, dynroute) y comentarios. No deuda.
- `strftime()`: 0 uso vivo; `cdr/page.cdr.php:1143` define shim propio. No deuda.
- Constructores PHP4: **0 riesgos vivos**; shims que delegan a `__construct` verificados (issabelpbx_conf.class.php:186→201, PEAR.php:194→160, XML_Parser.php:183→199); `function AGI(` en phpagi es método AMI, no ctor.
- `${var}` interpolación: 0 real (literales de Asterisk en strings simples o JS).
- `utf8_encode/decode`: 0 built-ins; shim propio con `mb_convert_encoding` (superfecta_base.php:484-499).
- Parámetros nullable implícitos tipados: 0.

**Conclusión PHP 8.5/8.3 (estática): el código vivo está esencialmente limpio.** El ERROR restante a nivel repo es vendor (PEAR). La validación definitiva es ejecución E_ALL por módulo (Fase 4) — No probado.

## Deprecaciones de terceros inevitables (misión §5)

PEAR DB 1.12.3 + PEAR.php 1.10.18 vendidos en `framework/amp_conf/htdocs/admin/libraries/pear/`: W1/W2/E2/E3. Acción: mantener parche mínimo local y registrar en TECHNICAL_DEBT.md hasta reemplazo mayor (fuera de alcance de este programa sin decisión del equipo).

## W6 — resuelto

- `vm_email.inc` / `vm_general.inc`: plantillas de config de voicemail, no PHP — no aplica.
- `userman/functions.inc/auth/issabelpbx.php`: **vacío (0 bytes) también en master upstream** (stub de origen, `git log` = Initial commit). No es regresión; la verificación funcional del login userman va a las pruebas E2E (Fase 6).

## Próximo hito de esta área

Fase 3 restante: TD-7 (inspección debug_backtrace) y decisión TD-3 (vendor PEAR). Fase 4: corrida E_ALL por módulo con log a `/var/log/asterisk/issabelpbx.log` para cero warnings propios.
