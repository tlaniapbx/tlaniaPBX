# TECHNICAL_DEBT — registro de deuda técnica

Severidad: CRITICAL (seguridad/datos/llamadas en riesgo) · HIGH (función rota o comportamiento incorrecto) · MEDIUM (degradación, vendor, robustez) · LOW (estilo, backlog). Estados: pendiente / en corrección / corregido, pendiente de validación / verificado / resuelto (no deuda) / no aplica.

> Actualizado 2026-11-15 con línea base estática + mapa del explorador (Fase 2 estática completada). Evidencia path:line en ASTERISK24_COMPATIBILITY.md y PHP85_COMPATIBILITY.md.

## Registro

| ID | Sev | Ubicación | Descripción | Fuente | Estado |
|---|---|---|---|---|---|
| TD-1 | HIGH | `core/functions.inc.php:2086` | String hex `'0x68'` (sniff PHPCompatibility, rama muerta Asterisk < 1.4) | phpcs E1 | **verificado** — corregido a `'104'`; phpcs scoped exit 0 + dialplan_engine_test ALL PASS |
| TD-2 | LOW | `userman/functions.inc/auth/issabelpbx.php` | Archivo vacío (0 bytes) también en master upstream — stub de origen, no regresión | phpcs W6 + git | resuelto como hallazgo; **verificación funcional del login userman → Fase 6** |
| TD-3 | MEDIUM | `framework/.../pear/PEAR.php` + `DB.php:1005` | Vendor PEAR: E2 track_errors (resuelto: no-op probado, phpcs:ignore documentado), E3 debug_backtrace mutado (**aceptado**, único ERROR repo, logging interno), E_USER_ERROR deprecado 8.4 (W1), dl() (W2) | phpcs | E2 resuelto; E3/W1/W2 aceptados como deuda de vendor (no se reestructura PEAR sin decisión) |
| TD-4 | — | 29 hits `\beach\(` | **Falso positivo**: todos jQuery `.each(` en JS dentro de PHP | explorador | **resuelto — no deuda** |
| TD-5 | — | 27 hits `mysql_*` | **Falso positivo**: nombres de columnas/comentarios; 0 llamadas ext/mysql | explorador | **resuelto — no deuda** |
| TD-6 | — | `strftime` 3 archivos | **Resuelto**: 0 uso vivo; cdr/page.cdr.php:1143 tiene shim propio | explorador | **resuelto — no deuda** |
| TD-7 | MEDIUM | superfecta_base.php:1250; superfecta/agi/phpagi.php:1779; framework/agi-bin/phpagi.php:1782 | debug_backtrace con parámetro por referencia (`NeedsInspection`) | phpcs W3 | **verificado — falso positivo heurístico**: lectura de los 3 sitios (2026-11-15): ningún parámetro se muta (`$levelname`/`$level_name` son variables distintas; sin `&`); la copia framework de phpagi ya documenta el patrón de ola previa. Aceptado sin churn |
| TD-8 | LOW | 8 nombres `__*` reservados (directory.lib.php ×4, page.agi ×2, core/install.php ×2) | estilo; funcionan | phpcs W4 | backlog — al tocar archivo |
| TD-9 | LOW | build/5.0/files/rqlite.php | curl_close() deprecado 8.5 (árbol legacy fuera del pipeline) | phpcs W5 | no aplica |
| TD-10 | — | ext_macro 318 / chan_sip 98 / Macro( 50 hits | Clasificado: emisión Gosub-only verificada; chan_sip 100% tras gate `core_chan_sip_available()` | explorador | **resuelto** — detalles en ASTERISK24_COMPATIBILITY.md |
| TD-11 | LOW | extensions.class.php:1402-1404, :1614-1696, :1273; phpagi :810-818 | Código muerto confirmado con cero llamadores (ext_deadagi, ext_mysql_*, MeetMeAdmin, helpers SIPAddHeader) | explorador | pendiente borrado quirúrgico (Fase 5) con tests de regresión |
| TD-12 | MEDIUM | `framework/amp_conf/astetc/cbmysql.conf:11-12` | `ConfApp=MeetMe` — si el callback conf carga en Ast 24, confbridge pediría MeetMe | explorador | pendiente verificación runtime (Fase 6) |
| TD-13 | HIGH | dahdiconfig (+ sangoma.module:134-136) | DAHDI kernel/userspace en AlmaLinux 10 sin probar; probes exec() | explorador | pendiente — irrelevante sin HW DAHDI; decidir soporte (Fase 6) |
| TD-14 | MEDIUM | dashboard/phpsysinfo/class.Linux.inc.php | parsing /proc de kernels EL10 sin verificar | explorador | pendiente runtime (Fase 6) |
| TD-15 | MEDIUM | digium_phones | `res_digium_phone` para Asterisk 24: disponibilidad sin verificar | explorador | pendiente (Fase 6) |
| TD-16 | MEDIUM | core/functions.inc.php (9.4k líneas) | Volumen + gates chan_sip centralizados: superficie de regresión grande; los gates están verificados | explorador | deuda estructural — reducir gradualmente en Fase 5 |

## Deuda arquitectónica pendiente de clasificar (Fase 5)

- Duplicación phpagi (framework/amp_conf/agi-bin + superfecta/agi) y copias legacy (XML_Parser/XML_Unserializer, rain.tpl/Net_Growl en superfecta).
- superfecta: superficie vendorizada grande (300+ sources) — frágil aunque limpio en PHP.
- Framework: extensiones legacy PHP4-style de PEAR ya con shims delegantes (verificado, sin riesgo vivo).

## Regla de oro (misión §4.2, §8)

Ningún borrado sin verificación de cero llamadores + tests. Ninguna refactorización cosmética sin beneficio verificable.
