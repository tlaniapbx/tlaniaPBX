# TECHNICAL_DEBT — registro de deuda técnica

Severidad: CRITICAL (seguridad/datos/llamadas en riesgo) · HIGH (función rota o comportamiento incorrecto) · MEDIUM (degradación, vendor, robustez) · LOW (estilo, backlog). Estados: pendiente / en corrección / corregido, pendiente de validación / verificado / no aplica.

> Clasificación preliminar con evidencia estática (2026-11-15). La Fase 2 (mapa de riesgos del explorador + triage manual each/mysql_ + Asterisk 24) amplía este registro; las filas se marcan con su fuente.

## Registro

| ID | Sev | Ubicación | Descripción | Fuente | Estado |
|---|---|---|---|---|---|
| TD-1 | HIGH | `core/functions.inc.php:2086` | String numérico hex `'0x68'` (comportamiento eliminado en PHP 7) | phpcs E1 | pendiente (Fase 3) |
| TD-2 | HIGH* | `userman/functions.inc/auth/issabelpbx.php` | `.php` sin código PHP detectado (¿`<?` corto?) — si depende de short_open_tag, el auth serve contenido vacío | phpcs W6 | pendiente inspección (Fase 3) |
| TD-3 | MEDIUM | `framework/.../pear/PEAR.php:53,221,238,777,908` + `DB.php:1005` | Vendor PEAR: ini track_errors eliminado 8.0, E_USER_ERROR deprecado 8.4, dl() legacy, debug_backtrace mutado | phpcs E2/E3, W1/W2 | documentado — parche mínimo o decisión de vendor (Fase 3 decisión) |
| TD-4 | MEDIUM | 29 ocurrencias `\beach\(` en 13 archivos (digium_phones views ×3, recordings, manager, page.modules, backup/views/cron, core routing+advancedsettings+trunks, sipsettings ×2, queues cron) | `each()` deprecado/eliminado — linter no las marcó; triage manual requerido | grep manual | pendiente triage (Fase 3) |
| TD-5 | MEDIUM | 27 ocurrencias API `mysql_*` | ext/mysql eliminado en PHP 7 — clasificar real vs mysqli/PDO-adjacente | grep manual | pendiente triage (Fase 3) |
| TD-6 | MEDIUM | `strftime()` en cdr/page.cdr.php, hotelwakeup/functions.inc.php, logfiles/views/settings.php | deprecada PHP 8.1+ | grep manual | pendiente (Fase 4) |
| TD-7 | MEDIUM | superfecta_base.php:1250, superfecta/agi/phpagi.php:1779, framework/agi-bin/phpagi.php:1782 | debug_backtrace + referencia mutada (inspección) | phpcs W3 | pendiente |
| TD-8 | LOW | 8 nombres `__*` reservados (directory.lib.php ×4, page.agi ×2, core/install.php ×2) | estilo; funcionan | phpcs W4 | backlog — al tocar archivo |
| TD-9 | LOW | build/5.0/files/rqlite.php:1207,1302 | curl_close() deprecado PHP 8.5 | phpcs W5 | no aplica (árbol legacy fuera del pipeline) |
| TD-10 | ? | `ext_macro` (318), `chan_sip` (98), `Macro(` (50), `Monitor(` (14), `MeetMe` (10), `SIPAddHeader` (13), `NoCDR` (5), `SetMusicOnHold` (4), `VALID_EXTEN` (2), `MACRO_EXTEN` (2), `DeadAGI` (1) | Dependencia de APIs de Asterisk eliminadas en 21–23: clasificar emisión viva vs comentario/legacy — **bloquea el criterio Asterisk 24** | grep triage | explorador M5 en curso |

*Severidad TD-2 preliminar: puede bajar a LOW (archivo decorativo) o subir (auth roto) con la inspección.

## Pendientes de abrir (Fase 2+, con evidencia del explorador y auditoría por módulo)

- Seguridad OWASP/CWE por límites root/asterisk/apache (migra a SECURITY_AUDIT.md).
- Deuda arquitectónica (acoplamiento, globals, duplicación phpagi ×2 — ya detectado: `framework/amp_conf/agi-bin/phpagi.php` y `superfecta/agi/phpagi.php`).
- Dependencias: Smarty vendido (framework/html/libs/smarty), PEAR, phpagi — versiones y licencias.
- Infraestructura: scripts SysV vs systemd, EL8-ismos en spec/scripts.

## No corregir sin análisis (misión §4.2, §8)

Refactorizaciones cosméticas que suban riesgo sin beneficio verificable: explícitamente fuera de alcance. Todo fix sale de un hallazgo con ubicación y prueba.
