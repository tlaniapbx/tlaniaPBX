# TEST_RESULTS — resultados de pruebas con evidencia

Este documento reúne los resultados reales de las pruebas del programa de modernización, con el comando o la suite usada y el resultado observado. Las pruebas están ordenadas por tipo y, dentro de cada tipo, de forma cronológica. El plan de pruebas está en [TEST_PLAN.md](TEST_PLAN.md).

Estados válidos: Verificado / Corregido, pendiente de validación / No probado / Bloqueado / No compatible. Nunca se declara exitosa una prueba que no se ejecutó.

## 1. Línea base estática (2026-11-15)

### Sintaxis PHP (`php -l`): Verificado

- Entorno: PHP 8.5.12 CLI.
- Comando: `git ls-files -z '*.php' | while read -d '' f; do php -l "$f" … done` (barrido completo).
- Resultado: **571 archivos, 0 fallos**. Los 571 PHP versionados compilan sin errores de sintaxis en PHP 8.5.12.
- Criterio de aceptación «código PHP instalable con sintaxis válida al 100 %»: cumplido. Cubre `.php`; los `.inc`, `.agi` y `.module` se validan con phpcs y con la ejecución E_ALL.

### Compatibilidad con PHP 8.3 a 8.5 (PHPCompatibility): Verificado después de las correcciones

- Comando: `tools/phpcs/vendor/bin/phpcs --standard=tools/phpcs/phpcs.xml --runtime-set testVersion 8.3-8.5 --report=summary tlaniaPBX`. El archivo `phpcs.xml` trae `testVersion 8.3-8.4` por defecto; como el destino es PHP 8.5, se fuerza 8.3-8.5.
- Línea base antes de corregir: **3 errores y 22 advertencias en 14 archivos** (salida 2).
- Después de corregir (2026-11-15): **1 error y 22 advertencias en 13 archivos**.
  - `core/functions.inc.php:2194` (cadena hexadecimal `'0x68'`): corregido a `'104'` (rama muerta de Asterisk anterior a 1.4). Verificado: `php -l` correcto, phpcs acotado con salida 0 y `dialplan_engine_test.php` ALL PASS (19 aserciones).
  - `PEAR.php:53` (`track_errors`, eliminado en PHP 8.0): es un no-op comprobado y se documenta con `phpcs:ignore`; la línea del código de terceros queda intacta. Regresión: `db_connect_test.php` ALL PASS.
  - Queda `PEAR.php:908` (`debug_backtrace` con parámetro modificado, matiz del registro interno de PEAR): aceptado como deuda de código de terceros; no se reestructura el manejo de errores interno de PEAR.
- La clasificación completa de las 22 advertencias está en [PHP85_COMPATIBILITY.md](PHP85_COMPATIBILITY.md) y [TECHNICAL_DEBT.md](TECHNICAL_DEBT.md).

### Búsquedas manuales por patrón (señales, no sustituyen al analizador)

- `each(`: 29 apariciones en 13 archivos. PHPCompatibility no las marcó; se revisaron a mano y todas son `.each(` de jQuery en JavaScript.
- `mysql_*`: 27 apariciones; son nombres de columnas y comentarios, no llamadas a la extensión eliminada.
- `ereg` y `split`: las coincidencias eran `.split(` de JavaScript.
- `strftime()`: 3 archivos (`cdr/page.cdr.php`, `hotelwakeup/functions.inc.php`, `logfiles/views/settings.php`); no hay uso vivo, `cdr/page.cdr.php` define su propia función de compatibilidad.

### Arnés de regresión inicial

| Prueba | Resultado | Estado |
|---|---|---|
| Arnés completo `framework/tests/` (7 de shell y 4 de PHP, 11 en total) | **11/11 PASS** | **Verificado**; es la línea base de regresión del programa |
| Inspección de los 3 sitios de `debug_backtrace` | sin modificación de parámetros: falso positivo heurístico | **Verificado** (sin cambios de código) |

Las dos correcciones iniciales (cadena hexadecimal y `track_errors`) cambian 2 líneas en total y se verificaron contra este arnés (`dialplan_engine` y `db_connect`, ambas ALL PASS).

## 2. Suites de regresión por ciclo de correcciones

Cada corrección se acompaña de una prueba que falla antes de corregir y pasa después. Las ejecuciones son sobre el repositorio, sin servidor real.

### Hallazgos de seguridad (2026-11-15)

Cinco escritores en paralelo, con superficies de edición disjuntas; commits `69a7dd01`, `5d351d25`, `ab85dbe0`, `89b33670` y `b812542a`.

| Prueba nueva | Aserciones | Antes → después |
|---|---|---|
| `fax_shell_safety_test.php` | 22 | 17 fallos → ALL PASS |
| `music_upload_safety_test.php` | 30 | falla (función ausente) → ALL PASS |
| `manager_cli_safety_test.php` | 23 | 14 fallos → ALL PASS |
| `syscall_args_safety_test.php` | 19 | 6 fallos → ALL PASS |
| `wql_conf_motif_safety_test.php` | 27 | 3 fallos → ALL PASS |

- Arnés completo: **21/21 PASS** (7 de shell y 14 de PHP, con las 5 pruebas nuevas).
- PHPCompatibility global estable en **1 error y 22 advertencias** (código de terceros aceptado); los archivos nuevos no agregaron hallazgos.
- `php -l` en los 16 archivos de módulos modificados: sin errores.
- Estado en ese momento: corregido, pendiente de validación en ejecución real (`FILTER()` en vivo, cambio de `ASTCONFAPP`, llamada de fax real). Esa validación se hizo después (sección 3).

### Seguimiento de seguridad y código muerto (2026-11-15)

| Unidad | Commit | Prueba | Resultado |
|---|---|---|---|
| Escape de `deny` y `permit` en `manager` | `e4e4af34` | `manager_cli` con 32 aserciones | falla → pasa |
| Código muerto del generador de dialplan | `ba9b830f` | `dead_api_removal` con 25 aserciones | 8 clases eliminadas (111 líneas; emisión idéntica); `exec_sipaddheader` se conserva por llamadores vivos |
| Saneamiento en `dictate` y `recordings` | `4bce9bbb` | `syscall_args` con 32 aserciones | falla → pasa; protección inactiva `str_replace('..')` reemplazada |
| Migración de `SIPAddHeader` en los AGI | `dbb995ab` | prueba nueva con 33 aserciones | falla → pasa; arnés 23/23 |

Arnés completo después de esta tanda: **22/22 PASS**; phpcs global estable con 1 error y 22 advertencias.

### Correcciones del tránsito de llamadas y compuerta E_ALL (2026-11-15)

| Unidad | Commit | Resultado |
|---|---|---|
| Arnés E_ALL (94 archivos: 20 del framework y 74 de módulos) | `97fd2fb4` | salida 1 en la línea base (2 hallazgos) → **salida 0** tras corregir |
| `ivr`: errata de tabla y parametrización | `4ae26a43` | suite de 41 aserciones: 29 fallos → ALL PASS |
| `queues`: TypeError de PHP 8 y escapes posicionales | `4e593052` | (misma suite) |
| `findmefollow`: `GotoIf`, hints PJSIP y protección | `ba6a712c` | (misma suite) |
| `paging`: `SPAGE` alcanza dispositivos PJSIP | `0e578271` | (misma suite) |
| `voicemail`: protección de IMAP y `switch` muerto | `d644c3a7` | (misma suite) |
| `ringgroups`: protección con `isset` | `47dd2a86` | (misma suite) |
| `ext_meetme`: errata al podar opciones (reproducida en vivo: caía `ac`) | `f39fb88b` | (misma suite) |
| Suite `callpath_fixes_test` (41 aserciones) | `eda11fdb` | ALL PASS |

- Arnés completo: **25/25 PASS**; phpcs global estable con 1 error y 22 advertencias; compuerta E_ALL con **salida 0** (0 hallazgos vivos en 94 archivos; `db_connect`, que requiere ejecución real, y el código de terceros de PEAR se excluyen por diseño).
- Defectos adyacentes aplazados en ese momento: SQL vecino en `ivr`, `findmefollow`, `paging` y `queues`; la lectura de `FOLLOWME_AUTO_CREATE` en `:531`; y la interfaz sin escapar de `queue_conf`.

### SQL adyacente parametrizado (2026-11-15)

| Sitio | Decisión |
|---|---|
| `ivr_change_destination`, `ivr_delete`, `ivr_save_entries` (DELETE) | placeholders `?` y validación de errores; se elimina el doble escape del id |
| `findmefollow_change_destination`, `check_destinations` (`IN()` con `array_fill`), `recordings_usage` (3 sitios) y `destinations` | placeholders `?` y validación de errores |
| `paging_get_config` (`page_number`) | `getCol` con `?` (el orden de columnas y parámetros se verificó contra PEAR) |
| `FOLLOWME_AUTO_CREATE:531` | protección con `isset` |
| `queue_conf` (`iface`) | seguro por construcción (entrada con lista blanca e INSERT preparado), documentado con 4 aserciones de fijación y sin cambios de código |

- Suite `callpath_fixes_test`: de 41 a **78 aserciones** (25 fallos antes de las correcciones); arnés **25/25**; compuerta E_ALL con salida 0; phpcs sin hallazgos nuevos. Quedaba pendiente el `escapeSimple` válido de `paging_get_devs` y `findmefollow_get`, resuelto después (82 aserciones, arnés 25/25).

### Módulos de nivel 3 y de riesgo medio (2026-11-16)

| Suite | Aserciones | Resultado |
|---|---|---|
| `tier_wave_db_fixes_test.php` (`customerdb` e `inventorydb`) | 50 | 37 fallos → ALL PASS |
| `tier_wave_pages_fixes_test.php` (`phpagiconf` y `asternicivr`) | 24 | 16 fallos → ALL PASS |
| `superfecta_fixes_test.php` | 44 | ALL PASS (el estado fallido se capturó contra una copia sin corregir) |
| `backup_fixes_test.php` | 84 | 54 fallos → ALL PASS |
| `tts_cid_digium_fixes_test.php` | 72 | 44 fallos → ALL PASS |

- Arnés completo: **30/30 PASS** (27 más las 5 suites nuevas); más de 275 aserciones de esta tanda.
- Compuerta E_ALL: **salida 0** (0 hallazgos vivos en 94 archivos). phpcs global estable con 1 error y 22 advertencias.
- Commits: `c0443a2b`, `be45a416` (nivel 3) y `da332fed`, `914d584a`, `96e5433e` (riesgo medio).

## 3. Validación en ejecución real en el laboratorio Docker (2026-11-16)

Entorno: `docker/` compose (proyecto `tlania-dev`), imagen instalada `tlania/tlaniapbx:alma10` reconstruida desde este repositorio, Asterisk **24.0.0**, PHP **8.5.12**, MariaDB activa.

### Instalación limpia: Verificado

- `tlania-docker-init` terminó `install_amp --scripted` (los cerca de 80 módulos se instalan en unos 5 min; la primera corrida del smoke tropezó con una carrera de tiempos, por lo que el smoke necesita esperar el fin de la instalación).
- Smoke completo (segunda pasada): **27/27 PASS**. Servicios systemd, httpd, php-fpm, mariadb y asterisk activos; `chan_sip` ausente; PJSIP en 5060; SQLite de acl, menú y settings; inicio de sesión por https, inicio de sesión de administración y página de administración (`display=extensions`); `ampusers` con admin; y **SIPp con 20 llamadas a 600 y 5 de eco con RTP a 601**.

### Dialplan generado y recarga: Verificado

- `retrieve_conf` termina con salida 0.
- `extensions_additional.conf` generado: **0** coincidencias de `Macro(`, `DeadAGI(`, `MYSQL(`, `VALID_EXTEN`, `SetMusicOnHold` y `NoCDR(`.
- `Gosub(macro-` presente (la migración de Macro a Gosub está en vivo).
- `FILTER(` presente (correcciones de fax, callback y timeconditions) y `__SIPHEADERS` presente.
- `dialplan reload` sin errores.

### Registros E_ALL al navegar los módulos: Verificado (2026-11-16)

Método: inicio de sesión con curl (`AUTHTYPE=database`) y GET de los 14 módulos tocados; se compara el registro `/var/log/asterisk/tlaniapbx.log` antes y después. Los 7 módulos que el RPM no instalaba se instalaron desde el árbol de trabajo (`module_admin install`, como asterisk) para poder navegarlos.

- `customerdb`: «Add Customer» se renderiza. `phpagiconf`: el campo `asman_user` se restauró. `asternicivr`: muestra un aviso sin error fatal. `backup`, `inventorydb`, `fax` y `superfecta`: muestran contenido real.
- El registro creció en 131 líneas, con **4 hallazgos en ejecución real**, invisibles al análisis estático (no bloqueantes, ya corregidos en `9bd1a107`): `$tabindex` sin definir en `customerdb/page.customerdb.php` e `inventorydb`, acceso a un índice nulo en `manager/functions.inc.php` y `explode(null)` en `superfecta/page.superfecta.php` (7 veces).
- Hallazgo de empaquetado: el RPM instalaba solo 57 de 82 módulos; los 7 auditados que faltaban no venían empaquetados. Se corrigió después (el RPM instala 76 de 78).
- `module_admin install backup` fallaba en la primera corrida (`escapeSimple` de PEAR lanzaba un TypeError con una conexión nula) y funcionaba en la segunda; también se corrigió después.

### Escenarios de la auditoría de tránsito de llamadas A1 a A5: Verificado (2026-11-16)

Método: datos mínimos por SQL en el laboratorio (módulos `ringgroups` y `queues` instalados para la prueba y desinstalados al terminar), `retrieve_conf`, aserciones sobre el dialplan generado y una llamada de prueba con `channel originate`.

| Escenario | Evidencia en ejecución real | Estado |
|---|---|---|
| A2: cola 800 con `cron_random=1` y `cron_schedule=annually`, luego `retrieve_conf` | termina con salida **0** (antes de la corrección: TypeError fatal); `[800]` con `name=Queue 800` en `queues_additional.conf` | **Verificado** |
| A1: ringgroup 800 con miembro PJSIP/600, llamada con `channel originate Local/800@from-internal` | `[ext-group]` genera el 800 con Gosub y blkvm; la llamada ejecutó la ruta completa y colgó limpio por `h@from-internal` (CHANUNAVAIL esperado: sipp apagado) | **Verificado** (ruta; el audio requiere sipp activo) |
| A5: `findmefollow` para la extensión 600 con `dring` y dispositivo PJSIP | `GotoIf` con etiqueta **fija** `$[${PRIORITY}+2])` en la línea 824 (el defecto generaba `+2])}`); hint `*21600 → Custom:FOLLOWME600` presente | **Verificado** |
| A3: IVR 1 con entrada `ext-local,600,1` | contexto `[ivr-1]` generado; la corrección desplegada en el webroot (`UPDATE ivr_entries SET dest = ?`) | **Verificado** (generación; el cambio de destino por la GUI se probó en el nivel web) |
| A4: paging 8001 con miembro 600 | contexto con 20 referencias a 8001; `page.agi` desplegado con la rama PJSIP | **Verificado** (configuración y generación; la llamada `SPAGE` con sipp activo se probó después) |

### Hallazgos nuevos de esta corrida

- Si un módulo se desinstala y su directorio queda en el webroot, `retrieve_conf` falla (`queues_check_extensions()` consulta tablas eliminadas y llama a `die_tlaniapbx`). Se reprodujo en el laboratorio al desinstalar `queues`. Está corregido (ver [TECHNICAL_DEBT.md](TECHNICAL_DEBT.md)).
- `include => func-apply-sipheaders-custom` se genera siempre pero el contexto `-custom` no existe: produce un aviso en cada recarga (ruido benigno, `extensions.class.php`, generación de `include => …-custom`). Se resolvió después con la creación de encabezados vacíos para los contextos incluidos que nadie define.

El laboratorio se restauró tras las pruebas (datos de prueba eliminados, `retrieve_conf` con salida 0); es efímero por diseño: cada `up` es un primer arranque.

### Los 17 escenarios funcionales

Método general: datos por SQL, `retrieve_conf`, `channel originate` y aserciones sobre `/var/log/asterisk/full` y el dialplan generado; los escenarios con medios y DTMF usan escenarios SIPp propios. **Estado final: los 17 están verificados** (ver las secciones 4 y 5, donde se cerraron los parciales).

| # | Escenario | Estado final | Evidencia |
|---|---|---|---|
| 1 | Registro PJSIP | **Verificado**: REGISTER con autenticación digest de 600 desde sipp, contacto presente | `tests/sipp/mission_scenarios.sh`, escenario A, 2 corridas |
| 2 | Llamada interna 600 → 601 | **Verificado** | smoke: 20 llamadas a 600 y 5 de eco con RTP a 601 |
| 3 | Llamada entrante | **Verificado**: ruta entrante por DID (escenario J) | `mission_scenarios.sh` |
| 4 | Llamada saliente | **Verificado**: troncal PJSIP con su puerto propio, CDR por la troncal (escenario I) | `mission_scenarios.sh` |
| 5 | IVR | **Verificado**: originate a `[ivr-1]` y DTMF por INFO dtmf-relay, el dígito 1 se enruta por `1@ivr-1` | registro completo y escenario F |
| 6 | Ringgroup | **Verificado** (A1) | originate y registro completo |
| 7 | Cola | **Verificado**: cola con agente (escenario K) | `mission_scenarios.sh` |
| 8 | Buzón de voz | **Verificado**: `*98` ejecutó `app-dialvm: Asking for mailbox` sin errores | registro completo |
| 9 | Transferencia | **Verificado**: transferencia ciega por REFER hacia `from-internal-xfer` (escenario H) | `mission_scenarios.sh` |
| 10 | Música en espera | **Verificado**: RTP medido (escenario L) | `mission_scenarios.sh` |
| 11 | Grabación | **Verificado**: MixMonitor sobre una llamada 600 → 601 activa, `.wav` de 81964 bytes | escenario C |
| 12 | Desvío (CF) | **Verificado**: `DB(CF/600)=601` y `GosubIf(...cf,1)` en `macro-dial-one` atienden `PJSIP/601`, sin canal a 600 | escenario D |
| 13 | Parqueo | **Verificado**: parqueo real con recuperación del espacio 71 (escenario M) | `mission_scenarios.sh` |
| 14 | Conferencia | **Verificado**: sala 8999 (tabla `meetme`) abre `ConfBridge` con 1 participante | escenario E |
| 15 | Colgado durante Gosub | **Verificado**: `h@from-internal` y el `h` de `ivr-1` se ejecutaron sin errores | registro completo |
| 16 | Fallo de autenticación PJSIP | **Verificado**: autenticación rechazada (escenario G) | `mission_scenarios.sh` |
| 17 | Recuperación de conexiones | **Verificado**: `systemctl restart asterisk` deja activos Asterisk, transportes y servicios | pruebas de reinicio |

Transversal CDR/CEL: **Verificado**. 29 filas ANSWERED y 1 NO ANSWER persistidas en `asteriskcdrdb.cdr` (ODBC hacia MariaDB); CEL con registro habilitado para todos los eventos.

### Depuración del registro PJSIP (historial, superado)

Los escenarios de registro con autenticación (1) y de rechazo de autenticación (16) tardaron en verificarse. Durante varias sesiones el REGISTER de sipp no completaba el intercambio y terminaba sin respuesta, con un `403 Forbidden` sin desafío 401 o sin trazas en Asterisk. Se descartaron, con evidencia, estas hipótesis: identifies y endpoints mal cargados (todo verificado con `pjsip list identifies` y `pjsip list aors`), etiquetas SIP inválidas (corregidas), tráfico que no llegaba (tcpdump en `eth0` del contenedor mostró los paquetes) y el comportamiento de `identify` frente a REGISTER. Además se registraron dos hallazgos de laboratorio: `pjsip reload` no existe en Asterisk 24 (se usa `module reload res_pjsip.so`) y un identify por red intercepta por especificidad (`/32` gana a `/25`).

La causa probable de los bloqueos se identificó en la revisión (sección 4): el endpoint de prueba `sipp` de la imagen se identifica por `172.30.0.0/24` (red de `tlania-dev`), mientras el proyecto `tlania-runtime` usa `172.31.0.0/24`, así que el tráfico hacia el puerto 5060 de ese proyecto no tenía endpoint. Además, el laboratorio compartido lo recreaba otra sesión de trabajo cada pocos minutos, lo que borraba los datos de prueba. Para evitarlo se diseñó el proyecto compose dedicado `tlania-runtime` (red `172.31.0.0/24`, puertos propios y el servicio `sipptest` con IP fija). Con él, el registro con autenticación quedó verificado.

### Batería con scripts sobre el proyecto dedicado (2026-11-16)

`docker/tests/runtime_scenarios.sh` sobre `tlania-runtime` dio **8 PASS y 2 FAIL**. Los 2 FAIL fueron artefactos de medición del propio script, con la realidad comprobada a mano:

1. «CDR=0»: la consulta corrió antes de la confirmación de ODBC; la tabla tiene **25 filas ANSWERED** persistidas por ODBC hacia MariaDB. El delta 0 de los `originate` por canales Local sin respuesta es la semántica normal del CDR (sin fila).
2. «originate sin evidencia»: la búsqueda quedó fuera de la ventana del registro por el ruido de las recargas; el originate ejecutó `ivr-1` (búsqueda dirigida: 2 coincidencias).

### Nivel web en el proyecto dedicado: Verificado (2026-11-16)

Inicio de sesión con `AUTHTYPE=database` (curl y sesión) y navegación por **15 páginas de módulos** (`customerdb`, `inventorydb`, `phpagiconf`, `asternicivr`, `manager`, `fax`, `superfecta`, `ivr`, `queues`, `findmefollow`, `paging`, `backup`, `core`, `extensions`, `advancedsettings`): **todas devuelven HTTP 200** con contenido renderizado. Registro E_ALL después de navegar: **0 líneas nuevas**, lo que verifica en vivo las correcciones de los módulos de nivel 3 y de riesgo medio. Los tamaños de página idénticos (27989 bytes en los módulos con lista vacía) corresponden al shell del framework y el menú con contenido vacío, patrón normal en instalaciones sin configuración.

### Compilación de DAHDI contra kernel-devel de EL10: Verificado (2026-11-16)

- Contenedor efímero `almalinux/10-init:10.2` con `kernel-devel-6.12.0-264.16.1.el10_3.x86_64_v2`.
- Serie completa de 8 parches (Buildroot 0001, 0003 a 0006, más 7000, 7100 y el nuevo 7200): extracción limpia, `make modules`, **salida 0 y 33 `.ko`** (`dahdi`, `wcte13xp`, `xpp`, etc.).
- El parche 7200 es un backport del commit 276c914ea7d5 del proyecto original: el kernel 6.12 de EL10 incorporó el cambio de nombre `from_timer` → `timer_container_of` por debajo de la versión 6.16 de la protección del conjunto de Buildroot, por lo que se agrega una envoltura con `RHEL_VERSION_GE(9,8)`.
- Prueba reproducible: `framework/tests/dahdi_el10_build_test.sh` (ALL PASS, 10/10 aserciones).
- En ese momento fue solo compilación; la carga de módulos sin tarjeta se verificó después en la VM (ver [TECHNICAL_DEBT.md](TECHNICAL_DEBT.md)).

## 4. Revisión y verificación en Docker (2026-11-16)

Una revisión independiente de los 13 commits sin publicar (`2ff60f56..4c777e67`, revisión con 4 lentes, aprobada con 13 advertencias no bloqueantes) encontró los siguientes problemas, que se corrigieron en la misma tanda:

- **El cron aleatorio de las colas seguía roto.** `8687b080` quitó los `$cron=array()` de `annually` a `daily` pero dejó el de `case 'hourly'`, al que caen todos por la continuación entre casos, de modo que ninguna frecuencia aleatoria conservaba `command`. Además el día del mes era `rand(1, 31)` (fechas imposibles, como el 31 de febrero). La corrección en `queues/functions.inc/cron.php` (sin reinicios, día 1 a 28) viene con `framework/tests/queues_cron_test.php`: **9 fallos → ALL PASS**, con 500 sorteos dentro de rango y regresión de los caminos fijos, personalizados y `never`.
- **`tests/sipp/mission_scenarios.sh` podía borrar datos ajenos** (la limpieza hacía `DELETE ... WHERE id=1` sin filtro). Ahora una verificación previa aborta (salida 2) si los identificadores de la batería tienen filas sin su marca, y la limpieza solo borra filas marcadas. La clave root de MariaDB ya no está en el script: se lee de `/etc/tlania.conf` del contenedor (o de `MYSQL_ROOT_PW`) y viaja por `MYSQL_PWD`. Las esperas fijas de los escenarios B a E se reemplazaron por sondeos con plazo.

Evidencia (imagen `tlania/tlaniapbx:alma10` reconstruida con la corrección; Asterisk 24.0.0, PHP 8.5.12, MariaDB 11.8.8):

| Prueba | Resultado |
|---|---|
| Arnés `framework/tests/` (32 suites, con la nueva) | **32/32 PASS** |
| `php -l` de todos los PHP versionados (8.5.12) | 0 errores |
| `mission_scenarios.sh` en `tlania-runtime` (corridas 1 y 2) | **15/15 PASS** las dos veces; crontab `38 21 25 3 * .../queue_reset_stats.php --id=800` |
| Verificación previa con un IVR ajeno (`ivr_details` id 1 `CustomerIVR`) | aborta con salida 2; la fila y su entrada quedaron intactas |
| `docker/tests/smoke.sh` en `tlania-dev` (stack por defecto) | **27/27 PASS** (20 llamadas SIPp a 600 y 5 con RTP a 601) |
| `smoke.sh` contra `tlania-runtime` | 25/27: las 2 llamadas SIPp fallan por el identify `172.30.0.0/24` del endpoint de prueba (configuración del laboratorio, no del producto) |

### Cierre de pendientes y regresión final (2026-11-16)

Imagen `tlania/tlaniapbx:alma10` reconstruida con todas las correcciones hasta `1f0395a3` (Asterisk 24.0.0, PHP 8.5.12, MariaDB 11.8.8).

| Prueba | Resultado | Evidencia |
|---|---|---|
| Arnés `framework/tests/` (PHP 8.5.12) | **37/37 PASS** | incluye suites nuevas de la revisión (ssh de `backup`, `recordings`, XSS de customer e inventory, SQL de `miscdests`, puerto de troncales PJSIP) |
| Suites PHP en **PHP 8.3.36 real** (`php:8.3-cli`, sin ext-gettext) | **todas PASS**, `php -l` con 0 errores | antes de `7acb4565`, 94 archivos incluidos morían con `Cannot redeclare __()` |
| Batería `tests/sipp/mission_scenarios.sh` (`tlania-runtime`) | **18/18 PASS** | escenarios nuevos G (auth rechazada), H (transferencia ciega por REFER hacia `from-internal-xfer`) e I (saliente por troncal PJSIP con su puerto, CDR por la troncal) |
| Smoke `docker/tests/smoke.sh` (`tlania-dev`) | **27/27 PASS** | |
| CRUD web `tests/web/crud_test.sh` (`tlania-dev`) | **25/25 PASS** (3 corridas) | sesión, `Referer`; alta, lectura, aplicar, edición y baja de una extensión PJSIP, un ring group y un destino misc, con verificación en la base, el dialplan, PJSIP y ASTDB; registros PHP sin errores nuevos |
| Actualización RPM `tests/upgrade/rpm_upgrade_test.sh` | **93 PASS / 0 FAIL** | `bca33d33` (2.12.0-7) → HEAD con `dnf upgrade` sin `--nodeps` y reinstalación; datos, secretos (hash), `*_custom.conf` y configuraciones editadas intactos; sin líneas duplicadas |

Defectos que estas pruebas encontraron y se corrigieron: puerto de troncales PJSIP ignorado (`1f0395a3`), SQL con id interpolado en `miscdests` (`487b2851`) y Release del spec sin subir desde antes del programa (`adc6b78c`, ahora 2.12.0-8).

Escenarios funcionales en este punto: **13 verificados** (1, 2, 4, 5, 6, 8, 9, 11, 12, 14, 15, 16 y 17) y **4 parciales** (3 entrante sin DID formal, 7 cola sin agentes, 10 música en espera sin escucharse y 13 parqueo sin parqueo real).

### Escenarios parciales cerrados y regresión (2026-11-16)

Imagen reconstruida con `a4156b19` (escape de las etiquetas del menú lateral en unos 60 módulos). Batería `mission_scenarios.sh` **22/22** (escenarios nuevos J, entrante por DID; K, cola con agente; L, música en espera con RTP medido; y M, parqueo con recuperación del espacio 71), smoke **27/27**, CRUD web **25/25** y arnés **38/38**. Los 17 escenarios funcionales quedan **Verificados**.

### Validación de módulos y regresión final (2026-11-17)

Imagen reconstruida desde la capa `framework` (incluye `firstboot` `774a16c`) con todo hasta `1fd87225`. AlmaLinux 10, PHP 8.5.12, MariaDB 11.8.8, Asterisk 24.0.0.

| Prueba | Resultado |
|---|---|
| Módulos: `master` del proyecto original frente a `modernization` | **78 / 78**; ninguno falta ni sobra (`userman` tampoco tiene `module.xml` en el original: es una biblioteca, no un módulo) |
| Instalación nueva | **60 módulos habilitados** (57 más `backup`, `bulkextensions` y `bulkdids`); se crea «Default backup» |
| 18 módulos opcionales (`tlania-runtime`) | los 18 se instalan, generan dialplan y se renderizan; 10 corregidos (`08e91dca`); no son probables en el laboratorio: hardware DAHDI, `res_digium_phones`, `chan_motif`, pares DUNDi y envío de correo |
| 60 módulos por defecto: `tests/web/module_pages_test.sh` | **160/160** páginas en instalación limpia (207/207 con datos de prueba); 23 módulos corregidos (`2f920b0d`) |
| Batería `mission_scenarios.sh` | **23/23** (incluye J0: INVITE que suplanta una troncal sin autenticación desde otra IP, rechazado) |
| Smoke | **27/27** |
| CRUD web (filtro de registro corregido a `\[PHP[A-Z-]*\]`) | **25/25** |
| Actualización RPM `bca33d33` → HEAD | **PASS** |
| Contraseña AMI en vivo | `Pw\x "q" $y&z ok` se guarda (rc 0), llega exacta a `manager.conf` y `retrieve_conf` autentica (rc 0, 0 fallas AMI); `bad;pw` se rechaza (rc 10) y no llega a `manager.conf` |
| Arnés `framework/tests/` | todo PASS |

## 5. Análisis estático, transporte y seguridad, y prueba completa final (2026-11-17)

**Análisis estático** (`abb67324`, `0897ed36`, `11f9362f`): ShellCheck v0.10.0 (20 scripts), gitleaks v8.21.2 (árbol e historial) y PHPStan 2.1.17 nivel 2 (`phpVersion` 8.3, terceros excluidos; la configuración y la línea base están en `tools/phpstan/`, fuera de los repositorios). Corrigió errores fatales de PHP 8 (claves sin comillas en `hotelwakeup`, `trunkbalance`, `daynight` y `voicemail`, llamadas sin argumentos y funciones inexistentes), variables erróneas (`superfecta` nunca usaba el número, pausas de cola al cerrar sesión, etc.), `start_asterisk` y `tlaniapbx_engine`, que no detectaban un arranque fallido, y la contraseña AMI `amp111` por defecto en la instalación interactiva. Las credenciales por defecto del proyecto original que `retrieve_conf` compara para avisar se conservan a propósito.

**Transporte y seguridad: `tests/sipp/transport_scenarios.sh`** (`3b3344a2`). Cubre TLS (HTTPS, transporte PJSIP TLS, REGISTER y llamada por TLS), SRTP (SDES, `RTP/SAVP` con `a=crypto` y 488 ante una oferta sin cifrar), WebRTC (ws y wss, REGISTER por WS y WSS, INVITE con `UDP/TLS/RTP/SAVPF` y huella DTLS del certificado) y AMI (secreto correcto e incorrecto, usuario de solo lectura sin `Command` ni `Originate`, filtrado de eventos y reconexión tras reiniciar Asterisk o con Asterisk detenido). Encontró 3 defectos, corregidos en `d3c701df`: la semilla `certtfile` (errata) dejaba sin transporte TLS las instalaciones nuevas, faltaba el `method` de TLS (OpenSSL 3 rechaza el método por defecto de pjproject) y el cliente AMI fallaba con un error fatal `fwrite(false)` con Asterisk caído (más el puerto como texto en `fsockopen`). Resultado: **30 PASS, 0 FAIL y 2 INFO** en dos corridas seguidas. Los INFO: PJSIP no restringe un endpoint TLS a TLS en REGISTER, y el medio DTLS/ICE de WebRTC no es comprobable con sipp.

**Prueba completa final** sobre imágenes reconstruidas (capas `framework`, con `firstboot`, y `tlaniapbx`): batería 23/23, transporte 30/30, smoke 27/27, CRUD web 25/25, páginas de módulos 160/160, contraseña AMI en vivo correcta, 60 módulos habilitados, `dnf-makecache.timer` enmascarado, actualización RPM PASS, arnés PHP 8.5 52/52 y suites PHP 8.3 42/42 (E_ALL con 0 hallazgos; deben ejecutarse como usuario sin privilegios y con `git` disponible). Una corrección posterior (`eccebded`, mensajes del CDR con `__()`) se verificó con una reconstrucción adicional.

## 6. Validación en el servidor real

Las pruebas en una VM AlmaLinux 10.3 con SELinux enforcing, un teléfono físico Grandstream GXP1610, una pasarela SIP y un navegador real están descritas en [install-el10/12-pruebas-modulos.md](install-el10/12-pruebas-modulos.md).
