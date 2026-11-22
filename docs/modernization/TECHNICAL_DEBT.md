# TECHNICAL_DEBT — registro de deuda técnica

Severidad: CRITICAL (seguridad/datos/llamadas en riesgo) · HIGH (función rota o comportamiento incorrecto) · MEDIUM (degradación, vendor, robustez) · LOW (estilo, backlog). Estados: pendiente / en corrección / corregido, pendiente de validación / verificado / resuelto (no deuda) / no aplica.

> Actualizado 2026-11-15 con línea base estática + mapa del explorador (Fase 2 estática completada). Evidencia path:line en ASTERISK24_COMPATIBILITY.md y PHP85_COMPATIBILITY.md.

## Registro

| ID | Sev | Ubicación | Descripción | Fuente | Estado |
|---|---|---|---|---|---|
| TD-1 | HIGH | `core/functions.inc.php:2086` | String hex `'0x68'` (sniff PHPCompatibility, rama muerta Asterisk < 1.4) | phpcs E1 | **verificado** — corregido a `'104'`; phpcs scoped exit 0 + dialplan_engine_test ALL PASS |
| TD-2 | LOW | `userman/functions.inc/auth/tlaniapbx.php` | Archivo vacío (0 bytes) también en master upstream — stub de origen, no regresión | phpcs W6 + git | resuelto como hallazgo; **verificación funcional del login userman → Fase 6** |
| TD-3 | MEDIUM | `framework/.../pear/PEAR.php` + `DB.php:1005` | Vendor PEAR: E2 track_errors (resuelto: no-op probado, phpcs:ignore documentado), E3 debug_backtrace mutado (**aceptado**, único ERROR repo, logging interno), E_USER_ERROR deprecado 8.4 (W1), dl() (W2) | phpcs | E2 resuelto; E3/W1/W2 aceptados como deuda de vendor (no se reestructura PEAR sin decisión) |
| TD-4 | — | 29 hits `\beach\(` | **Falso positivo**: todos jQuery `.each(` en JS dentro de PHP | explorador | **resuelto — no deuda** |
| TD-5 | — | 27 hits `mysql_*` | **Falso positivo**: nombres de columnas/comentarios; 0 llamadas ext/mysql | explorador | **resuelto — no deuda** |
| TD-6 | — | `strftime` 3 archivos | **Resuelto**: 0 uso vivo; cdr/page.cdr.php:1143 tiene shim propio | explorador | **resuelto — no deuda** |
| TD-7 | MEDIUM | superfecta_base.php:1250; superfecta/agi/phpagi.php:1779; framework/agi-bin/phpagi.php:1782 | debug_backtrace con parámetro por referencia (`NeedsInspection`) | phpcs W3 | **verificado — falso positivo heurístico**: lectura de los 3 sitios (2026-11-15): ningún parámetro se muta (`$levelname`/`$level_name` son variables distintas; sin `&`); la copia framework de phpagi ya documenta el patrón de ola previa. Aceptado sin churn |
| TD-8 | LOW | 8 nombres `__*` reservados (directory.lib.php ×4, page.agi ×2, core/install.php ×2) | estilo; funcionan | phpcs W4 | backlog — al tocar archivo |
| TD-9 | LOW | build/5.0/files/rqlite.php | curl_close() deprecado 8.5 (árbol legacy fuera del pipeline) | phpcs W5 | no aplica |
| TD-10 | — | ext_macro 318 / chan_sip 98 / Macro( 50 hits | Clasificado: emisión Gosub-only verificada; chan_sip 100% tras gate `core_chan_sip_available()` | explorador | **resuelto** — detalles en ASTERISK24_COMPATIBILITY.md |
| TD-11 | LOW | extensions.class.php:1402-1404, :1614-1696, :1273, :877-879; phpagi :810-818 | Código muerto confirmado con cero llamadores | explorador | **corregido parcial** (Wave SEC-2): 8 clases muertas eliminadas (111 líneas, cero llamadores probados por grep, engine tests byte-idénticos); phpagi `exec_sipaddheader` RETENIDO — llamadores vivos → TD-30 |
| TD-12 | MEDIUM | `framework/amp_conf/astetc/cbmysql.conf:11-12` | `ConfApp=MeetMe` — si el callback conf carga en Ast 24, confbridge pediría MeetMe | explorador | **cerrado** (2026-11-19, VM Asterisk 24.0.0): `cbmysql.conf` es inerte — ningún módulo de Asterisk lo lee (`app_meetme` no existe) y el módulo `conference` de Tlania reserva sobre ConfBridge; "cbmysql" ahí es solo un nombre de columna |
| TD-13 | HIGH | dahdiconfig (+ sangoma.module:134-136) | DAHDI kernel/userspace en AlmaLinux 10 sin probar; probes exec() | explorador | **mitigado (2026-11-16)**: paquete de parches commiteado `patches/dahdi-3.4.0-modern-kernels/` — serie de 7 parches que compila dahdi-linux 3.4.0 (upstream final, jun-2024) contra kernel 7.3.4/gcc 16 (exit 0, 33 .ko); vpmadt032 blob opt-in (IBT), opvxa1200 con ccflags-y. BUILD vs EL10 **verificado** (kernel-devel 6.12.0-264.16.1: serie 8 parches → exit 0, 33 .ko, test reproducible dahdi_el10_build_test.sh ALL PASS); parche 7200 (from_timer wrapper para EL10) commiteado. **Runtime sin tarjeta verificado (2026-11-19)** en la VM AlmaLinux 10.3 (kernel 6.12.0-264.16.1): los 33 `.ko` compilan contra ese kernel, `dahdi.ko` 3.4.0 carga (major 196, `/dev/dahdi`), `dahdi_dynamic` + `dahdi_dynamic_loc` crean dos spans de 24 canales, `dahdi_cfg` configura 48 canales, `dahdi_scan` los lista (`active=yes`, `alarms=OK`), la página `dahdi` de la GUI los muestra y la descarga de los módulos es limpia; 0 oops, 0 avisos del kernel, 0 AVC de SELinux. La prueba encontró un defecto de la GUI con spans nuevos (`2.12.0-17`). Falta: decisión HW keep/drop, dahdi-tools RPM, drivers de tarjetas con hardware real |
| TD-14 | MEDIUM | dashboard/phpsysinfo/class.Linux.inc.php | parsing /proc de kernels EL10 sin verificar | explorador | **cerrado** (2026-11-19, AlmaLinux 10 / kernel EL10): carga, CPU (0 % en reposo, 100 % con 2 núcleos ocupados), memoria, swap, discos y red coinciden con `/proc`, `free` y `df`. Se corrigió que las tasas de red quedaban en 0 con refrescos de 10 s o más (tlaniaPBX 2.12.0-14, `framework/tests/dashboard_netrate_test.php`) |
| TD-15 | MEDIUM | digium_phones | `res_digium_phone` para Asterisk 24: disponibilidad sin verificar | explorador | **cerrado** (2026-11-19): Sangoma publica `res_digium_phone` (DPMA 3.6.13) para Asterisk 24 x86_64 en downloads.digium.com. El módulo `digium_phones` viene en el RPM pero se instala a mano (TD-55) y el laboratorio no tiene teléfonos Digium serie D: sin prueba funcional |
| TD-16 | MEDIUM | core/functions.inc.php (9.4k líneas) | Volumen + gates chan_sip centralizados: superficie de regresión grande; los gates están verificados | explorador | deuda estructural — reducir gradualmente en Fase 5 |
| TD-17 | CRITICAL | fax/functions.inc.php:397,399 | SEC-1: caller-ID del llamante entrante en System(fax2mail…) — solo quita `'`; $(), backticks sobreviven | auditoría profunda | **corregido** `69a7dd01` y **validado en vivo** (2026-11-19): fax real SendFAX→ReceiveFAX con caller-ID `x$(touch …)y` / `` `touch …` ``: `fax2mail.php` corrió y envió el correo, no se ejecutó nada (`tests/real-server/fax_td17.sh`, 8/8). Desde TD-55 `install_amp` instala el módulo `fax` |
| TD-18 | HIGH | music/page.music.php:127,249-318 | SEC-2: filename subido → traversal + strings de shell en sox/lame/rm | auditoría profunda | **corregido** `5d351d25` — whitelist + escapeshellarg ×6 + @unlink; test 30 PASS |
| TD-19 | HIGH | motif/ | SEC-3: chan_motif eliminado en A21+; emite Motif/ sin gate; unserialize ×7 | auditoría profunda | **corregido** `b812542a` — gate mod_loaded + notice admin; 9 unserialize con allowed_classes=false; test 27 PASS |
| TD-20 | HIGH | manager/functions.inc.php:80,235 + page.manager.php:95 | SEC-4: SQL interpolado + secreto AMI reflejado en HTML | auditoría profunda | **corregido** `ab85dbe0` — placeholders `?` en get/del + manager_html_escape(); test 23 PASS. Follow-up SEC-11 (deny/permit) |
| TD-21 | HIGH | asterisk-cli/functions.inc.php:10 | SEC-5: POST crudo → AMI Command; newlines encadenan acciones | auditoría profunda | **corregido** `ab85dbe0` — cli_sanitize_command() quita CR/LF; dead code eliminado |
| TD-22 | HIGH | dictate/functions.inc.php:70 | SEC-6: ${DICTEMAIL}/${NAME} en shell | auditoría profunda | **corregido** `89b33670` — helpers whitelist + FILTER dialplan; almacenamiento sanitizado. Follow-up SEC-12 (DICTFILE/DICTFMT) |
| TD-23 | HIGH | callback/functions.inc.php:134 | SEC-7: ${CALL}/${DESTINATION} en System(callback…&) | auditoría profunda | **corregido** `89b33670` — whitelists + FILTER; SLEEP→int |
| TD-24 | HIGH | timeconditions/functions.inc.php:200 | SEC-8: ${CALLERID(number)} en System(schedtc.php…) | auditoría profunda | **corregido** `89b33670` — whitelist + FILTER |
| TD-25 | MEDIUM | conferences/functions.inc.php:237 | SEC-9: MeetMe( emitible con ASTCONFAPP=app_meetme sin app cargada | auditoría profunda | **corregido** `b812542a` — conferences_effective_confapp() hace flip a ConfBridge con warning one-shot; convergencia con paging a verificar en lab |
| TD-26 | MEDIUM | writequeuelog/functions.inc.php:15-17 | SEC-10: filas de BD sin sanitizar en args de QueueLog | auditoría profunda | **corregido** `b812542a` — writequeuelog_sanitize_dialplan_arg() |
| TD-27 | LOW | manager/page.manager.php | SEC-11: deny/permit reflejados sin escapar (admin-only) | writers SEC | **corregido** (Wave SEC-2) — test renderiza la página real con fila hostil; pendiente validación runtime |
| TD-28 | MEDIUM | dictate (${DICTFILE}/${DICTFMT}) + recordings (${RECFILE}) | SEC-12: candidatos shell no cubiertos por la auditoría nombrada | writers SEC | **corregido** (Wave SEC-2) — helpers + FILTER + storage whitelist; guard muerto reemplazado; test 32 PASS; pendiente validación runtime |
| TD-29 | LOW (doc) | fax/ | SEC-13: whitelist FILTER ASCII — acentos caen en el email de fax | writers SEC | aceptado/documentado |
| TD-30 | MEDIUM | dialparties.agi:118,111 + directory.agi:135 + ambas copias phpagi | SEC-14: `exec_sipaddheader`/`set_alertinfo` (API chan_sip) con llamadores vivos en el AGI de routing — no-op en Ast 24 sin chan_sip; migrar a HASH(__SIPHEADERS)/func-apply-sipheaders | worker SEC-2 W3 | **corregido** (Wave SEC-2) y **validado en vivo** (2026-11-19): `Alert-Info` del grupo de timbrado en el INVITE real a cada miembro y heredado por Local FMPR/FMGL (grupo 7911 → sígueme 7905 → 7903); etapa 05 `rg`/`followme` |
| TD-31 | HIGH | ivr/functions.inc.php:812 | `UPDATE ivr_entires` typo — cambios de destino de IVR nunca se aplicaban | auditoría Fase 4 | **corregido** (F4-A) |
| TD-32 | HIGH | queues/functions.inc/cron.php:67 | `in_array` con args invertidos → TypeError fatal PHP 8 en retrieve_conf con cron_random | auditoría Fase 4 | **corregido** (F4-A) |
| TD-33 | HIGH | findmefollow/functions.inc.php:170 | label malformado de GotoIf — pisa __ALERT_INFO en llamadas con alert | auditoría Fase 4 | **corregido** (F4-A) |
| TD-34 | MEDIUM | paging/agi-bin/page.agi:152 | SPAGE saltaba todos los dispositivos PJSIP (feature muerto en Ast 24) | auditoría Fase 4 | **corregido** (F4-A) — PJSIP_ENDPOINT in-AGI; lab → Fase 6 |
| TD-35 | MEDIUM | findmefollow/functions.inc.php:69 | hints toggle fmf sin tech pjsip (sin BLF en PJSIP-only) | auditoría Fase 4 | **corregido** (F4-A) |
| TD-36 | MEDIUM | queues queue_conf.php:173,191 | escape de coma descartado → args posicionales corridos | auditoría Fase 4 | **corregido** (F4-A) |
| TD-37 | LOW | voicemail/functions.inc.php:859,990-1027 | condición duplicada imap + switch muerto de 35 líneas | auditoría Fase 4 | **corregido** (F4-A) |
| TD-38 | LOW | ringgroups/functions.inc.php:437 + findmefollow:568 | claves de config sin isset (ruido E_ALL) | barrido E_ALL | **corregido** (F4-A) — compuerta E_ALL exit 0 |
| TD-39 | LOW | queues dialplan.php:101 | escape de ; descartado en QREGEX | auditoría Fase 4 | **corregido** (F4-A) |
| TD-40 | LOW | extensions.class.php:1296 | `$stra[$i]` typo en pruning de opciones ConfBridge | auditoría Fase 4 | **corregido** (F4-A) — reproducido y pineado por test |
| TD-41 | MEDIUM | sitios SQL adyacentes (ver SEC-16) | interpolaciones restantes en ivr/findmefollow/paging/queues | writer F4-A | **corregido** (F4-B) — todos los sitios nombrados parametrizados; test 78 asserts |
| TD-42 | LOW | paging_get_devs():735 + findmefollow_get() | escapeSimple (válido) no migrado a placeholders por consistencia | writer F4-B | **corregido** (F4-C) — además el UPDATE de findmefollow_get interpolaba grptime/pre_ring/needsconf SIN escapar (valores derivados de ASTDB): los 5 campos ahora bindean; suite 82 asserts |

## Deuda arquitectónica pendiente de clasificar (Fase 5)

- Duplicación phpagi (framework/amp_conf/agi-bin + superfecta/agi) y copias legacy (XML_Parser/XML_Unserializer, rain.tpl/Net_Growl en superfecta).
- superfecta: superficie vendorizada grande (300+ sources) — frágil aunque limpio en PHP.
- Framework: extensiones legacy PHP4-style de PEAR ya con shims delegantes (verificado, sin riesgo vivo).

## Regla de oro (misión §4.2, §8)

Ningún borrado sin verificación de cero llamadores + tests. Ninguna refactorización cosmética sin beneficio verificable.

## Tier-3 + Wave F4-E — hallazgos funcionales corregidos (2026-11-16)

| ID | Sev | Ubicación | Descripción | Estado |
|---|---|---|---|---|
| TD-43 | HIGH | `asternicivr/page.asternic.php:4` | función inexistente → pantalla blanca PHP 8 (heredado de upstream `b97c524a`) | corregido `be45a416` (aviso admin + return) |
| TD-44 | HIGH | `customerdb:117` + `inventorydb:128` | drawListMenu firma vieja → rnav/Add muertos | corregido `c0443a2b` |
| TD-45 | HIGH | `phpagiconf/` | save borraba credenciales AMI de phagi.conf | corregido `be45a416` |
| TD-46 | HIGH | `tts/agi-bin/tlania-tts.agi:166` | switch sin break → hasta 5 execs por síntesis | corregido `96e5433e` |
| TD-47 | HIGH | `superfecta/sources/source-Send_to_YAC.module:35` | shell_exec con CNAM remoto | corregido `da332fed` |
| TD-48 | HIGH | `backup/bin/restore.php` | RCE por hooks del tarball + items inyectables | corregido `914d584a` |
| TD-49 | MEDIUM | superfecta (sql2, exec args, getConfig+processors) | orden deshabilitados no ejecutado; sinks sin quoting; SQL crudo | corregido `da332fed` |
| TD-50 | MEDIUM | backup (divisiones, familia de sinks, unserialize) | DivByZero PHP 8; quoting; allowed_classes | corregido `914d584a` (objeto `--opts` intacto: necesario) |
| TD-51 | MEDIUM | tts functions.inc (dialplan + key) | texto corrompía conf; key `description`→`tts_description` | corregido `96e5433e` |
| TD-52 | MEDIUM | cidlookup CRUD + digium conf writes | SQL crudo; inyección de directivas | corregido `96e5433e` |
| TD-53 | LOW backlog | adjacentes de writers (ver SEC-23) | diferidos por L13 | **corregido** `9bd1a107` |


## Hallazgos runtime (Fase 6, I6) y packaging (2026-11-16)

| ID | Sev | Ubicación | Descripción | Estado |
|---|---|---|---|---|
| TD-54 | LOW/MEDIUM | customerdb:155, inventorydb:165, manager/functions.inc.php:233, superfecta/page.superfecta.php:222 | Hallazgos E_ALL en runtime (undefined $tabindex ×2, null-offset, explode(null) ×7) — invisibles al barrido include | **corregido** `9bd1a107` |
| TD-55 | MEDIUM (empaquetado) | `framework/install_amp`, `libtlaniapbx.install.php` | `install_amp` instalaba 60 de los 78 módulos del RPM; los otros 18 no aparecían en ningún lado | **corregido** (2026-11-19) `d508a161`: instala 16 más (nuevas instalaciones y, una sola vez, actualizaciones: `admin.pkg_modules_batch`); 12 `module.xml` declaran `<embedcategory>` (sin ella el login de Tlania respondía "no encontrado"); `motif` y `digium_phones` quedan manuales (sin `chan_motif`/`res_xmpp` en Asterisk 24; DPMA es un binario aparte). Verificado en la VM: 76 módulos, 12 páginas dentro de Tlania, un módulo borrado no vuelve. `backup` en la 1ª instalación: corregido en `fd40c239`. Al probarlo apareció `ea12e217`: con umask 077, `installed-config.md5` quedaba 0600 y cada `install_amp` posterior fallaba |

## TD-56 y TD-54 (sipheaders) — sesión de revisión, 2026-11-16

- **TD-56 corregido**: causa raíz `module_uninstall()` borraba la fila del módulo sin invalidar la lista cacheada (`module_xml` `mod_serialized`), a diferencia de `module_install()` y `_module_setenabled()`; `module_getinfo(false, MODULE_STATUS_ENABLED)` seguía devolviendo el módulo y `retrieve_conf` ejecutaba sus `*_check_extensions()` contra tablas borradas. Además `die_tlaniapbx()` formateaba los argumentos del backtrace con `trim()`/`htmlspecialchars()`, y un array lanzaba `TypeError` en PHP 8 que ocultaba el error real. Verificado en el lab: desinstalar `queues` + `retrieve_conf` → exit 0. Prueba `framework/tests/module_uninstall_cache_test.php`.
- **TD-54 (`func-apply-sipheaders-custom`) — por diseño, sin cambio**: no es un caso aislado; `extensions.class.php` añade `include => <ctx>-custom` a todos los contextos generados (gancho heredado de FreePBX para `extensions_custom.conf`) y Asterisk avisa en cada recarga por cada `-custom` no definido. Definirlos vacíos en `extensions_additional.conf` chocaría con los que el admin defina; es ruido de log benigno.


## Cierre del backlog `tlaniapbx-el10` (triage 2026-11-18)

El triage del backlog (`odd/tasks/tlaniapbx-el10.md`, ítems I1–I126) verificó contra el código **107 ítems corregidos**. Evidencia por commit: `ca912bae` I64 · `8ab9a01d` I4, I58, I60, I61, I65 · `7e6a14ce` I57, I67 · `3d49eb66` I54, I68, I70–I72 · `4aa2c33f` I69, I78 · `4c94f5d5` I73, I79, I81 · `8309fc83` I74, I75, I83 · `5743699b` I25, I46, I76, I94, I95, I97, I102, I117 · `56189d78` I86, I90, I91, I96, I110, I123, I124 · `1fd87225` I44, I89, I92 · `0248e093` I98 · `c6bf157c` I107, I113, I115 · `cba30504` I119–I121 · `c357b110` I122 · `561c1165` I3 · `db2f66b8` I5 · `2f920b0d` I6 · `34ce0bac` I11 · `32c27695` I14 · `aa3a6e97` I18 · `46a50b10` I20 · `f01ba62f` I30, I47 · `908da47d` I31 · `d124c07f` I38, I48, I53 · `bc030a9b` I39 · `cfc5df23` I42 · `908e236d` I52, I56. Los 43 restantes (I1, I2, I8–I10, I13, I15, I16, I19, I21–I24, I26–I28, I32, I33, I35–I37, I40, I43, I45, I49–I51, I55, I59, I62, I63, I66, I80, I84, I99–I101, I103, I106, I108, I109, I111, I112) con evidencia `path:line` en el propio backlog. Corregidos en esta sesión:

| ID | Sev | Ubicación | Descripción | Estado |
|---|---|---|---|---|
| TD-57 (I104) | LOW | `tlaniaPBX.spec` (hoy `debian/tlaniapbx.install`), `dahdiconfig/bin/tlaniapbx_engine_hook_dahdiconfig` | El hook de dahdiconfig solo se instalaba en AMPBIN y el engine (root) solo carga hooks de `/usr/libexec/tlaniapbx`: arranque/parada de DAHDI se saltaba sin aviso | **corregido** — el RPM instala el hook root:root 0755 en `%{_libexecdir}/tlaniapbx`; como root solo ejecuta `DAHDIEXEC` si él y sus directorios son de root y nadie más puede escribirlos, solo entrega `/etc/dahdi/system.conf` (con `chown -h`) y no hace nada sin el módulo instalado; prueba `framework/tests/dahdiconfig_hook_test.sh` |
| TD-58 (N49) | LOW | `framework/amp_conf/agi-bin/phpagi-asmanager.php` | `ConfbridgeUnmute()` no enviaba `Channel` (obligatorio en AMI) | **corregido** — firma `($conference, $channel)` como `ConfbridgeMute()`; prueba `framework/tests/asmanager_confbridge_test.php`. Pendiente: la copia `superfecta/agi/phpagi-asmanager.php` (fuera del alcance de esta sesión) |
| TD-60 (nuevo) | MEDIUM | `framework/install_amp` (`ask_overwrite`) | Con stdin al final (RPM `%post`, `--scripted`), un archivo con md5 distinto hacía un bucle infinito de preguntas | **corregido** — sin respuesta se conserva el archivo instalado con un WARNING (`--force-overwrite` lo reemplaza); prueba `framework/tests/install_root_reads_test.sh` |
| TD-59 (I82) | LOW | `fax/functions.inc.php` | Con AMI caído, el fax supone res_fax/ReceiveFAX (`'assumed'`) sin dejar rastro | **corregido** — aviso NOTICE una vez por ejecución en el log de TlaniaPBX; prueba `framework/tests/t16d_fixes_test.php` |

Quedan abiertos por decisión (menores, sin defecto en runtime): I7 (entradas obsoletas en `upgrades/2.11.0.md5`, solo consulta), I12 (`core/etc/sip.conf` inerte sin chan_sip), I17 (sin generador `pjsip_notify`; el estático cubre check-cfg/reboot), I41 (heurística de h-unwinding, teórica), I77 (`cdr/module.xml` sin dependencia de framework; mismo RPM), I114 (`chmod u+x` no sigue AGIs enlazados, solo instalaciones `--make-links`); I34 e I105 pertenecen a `docker/` y `firstboot`.
