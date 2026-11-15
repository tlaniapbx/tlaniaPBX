# PHP85_COMPATIBILITY — compatibilidad PHP 8.5 (destino) y PHP 8.3 (piso)

Fuente de evidencia: línea base 2026-11-15 (TEST_RESULTS.md). PHP local de desarrollo: 8.5.12. Herramienta: PHPCompatibility 10.0.0-alpha2, `testVersion 8.3-8.5` (override del 8.3-8.4 del phpcs.xml).

## Resumen

| Verificación | Resultado | Estado |
|---|---|---|
| Sintaxis (php -l) sobre 571 PHP versionados, PHP 8.5.12 | 571 OK / 0 fail | **Verificado** |
| PHPCompatibility 8.3–8.5 (651 archivos) | 3 ERROR + 22 WARNING en 14 archivos | **ejecutada — correcciones pendientes** |
| Ejecución real E_ALL por módulo | sin resultados aún | **No probado** (Fase 4) |
| PHPUnit (no existe suite aún) | — | **No probado** |

## Hallazgos ERROR (corregir en Fase 3, prioridad por impacto)

| # | Ubicación | Sniff / problema | Clasificación | Disposición |
|---|---|---|---|---|
| E1 | `core/functions.inc.php:2086` | `RemovedHexadecimalNumericStrings` — string `'0x68'` usado como número (soporte eliminado en PHP 7; hoy evalúa a 0) | **código vivo — core** | Corregir en Fase 3 (M6): convertir a entero `0x68` o int-cast explícito según el uso real |
| E2 | `framework/.../libraries/pear/PEAR.php:53` | `track_errors` ini deprecado 7.2, eliminado 8.0 | vendor (PEAR 1.10.18 vendido) | Documentar; evaluar parche local del vendor (sin `$php_errormsg` el flujo asociado ya no captura errores) |
| E3 | `framework/.../libraries/pear/PEAR.php:908` | `ArgumentFunctionsReportCurrentValue.Changed` (debug_backtrace con parámetro mutado) | vendor | Documentar; riesgo bajo (logging) |

## Hallazgos WARNING relevantes

| # | Ubicación | Problema | Clasificación | Disposición |
|---|---|---|---|---|
| W1 | PEAR.php:221,238 + DB.php:1005 | `trigger_error(E_USER_ERROR)` deprecado en PHP 8.4 | vendor | Documentar; el vendor se toca solo con parche mínimo justificado |
| W2 | PEAR.php:777 ×2 | `dl()` deprecado desde 5.3 | vendor (rama no tomada en runtime moderno) | Documentar |
| W3 | superfecta/includes/superfecta_base.php:1250; superfecta/agi/phpagi.php:1779; framework/amp_conf/agi-bin/phpagi.php:1782 | `debug_backtrace` + parámetro por referencia (`NeedsInspection`) | código vivo (AGI callerID + phpagi dupes) | Inspección en Fase 3/4 |
| W4 | directory/agi-bin/directory.lib.php ×4; paging/agi-bin/page.agi ×2; core/install.php ×2 | nombres `__*` reservados (estilo; funcionan) | código vivo | Backlog LOW — renombrar al tocar cada archivo |
| W5 | build/5.0/files/rqlite.php:1207,1302 | `curl_close()` deprecado en PHP 8.5 | árbol legacy `build/5.0` (fuera del pipeline activo) | Nota — no corregir salvo que se re-active el árbol |
| W6 | framework/amp_conf/astetc/vm_email.inc, vm_general.inc; userman/functions.inc/auth/issabelpbx.php | `NoCodeFound` — sin código PHP detectable (¿short open tags?) | mixto: los .inc son config de voicemail (no PHP); **userman auth .php exige inspección** | Inspección inmediata en Fase 3: si userman/auth/issabelpbx.php depende de `<?` corto, el auth de userman puede servir archivos vacíos con `short_open_tag=Off` |

## Discrepancias tool vs grep (triage manual requerido)

- `each()`: grep `\beach\(` = **29 en 13 archivos**; PHPCompatibility no reportó `each()` — clasificar a mano (comentario vs llamada) antes de Fase 3.
- `mysql_*`: grep = **27 llamadas API real**; el linter no las marcó (sniff ext/mysql puede estar fuera del standard alpha2) — clasificar mysqli/PDO-adjacentes vs ext/mysql real.
- `strftime()` en 3 archivos: deprecación PHP 8.1+; decidir reemplazo (`date()`/IntlDateFormatter) al tocar.

## Deprecaciones de terceros inevitables (misión §5)

PEAR DB 1.12.3 + PEAR.php 1.10.18 vendidos en `framework/amp_conf/htdocs/admin/libraries/pear/`: W1/W2/E2/E3. Acción: mantener parche mínimo local y registrar en TECHNICAL_DEBT.md hasta reemplazo mayor (fuera de alcance de este programa sin decisión del equipo).

## Próximo hito de esta área

Fase 3 (M6): E1 + inspección W6 + triage each()/mysql_*. Fase 4: corrida E_ALL por módulo con log a `/var/log/asterisk/issabelpbx.log` para cero warnings propios.
