# CHANGELOG — programa de modernización Tlania

Formato: unidades de trabajo commiteadas en `modernization` (Conventional Commits). El historial previo del port (PHP 8/EL10, olas T0–T23v) está en `odd/tasks/issabelpbx-el10.md`, no se duplica aquí.

## [1.3.1] — 2026-11-20 — Migración: avisos al restaurar un respaldo antiguo, y log de Asterisk sin ruido

- **Respaldo sintético estilo EL8 restaurado en la VM** (ver MIGRATION_GUIDE.md §3.2): el restore funciona, pero dejaba sin aviso las extensiones y troncales `chan_sip` (sin endpoint PJSIP) y el dialplan custom con `Macro()`. `backupengine` ahora lo avisa (`system 5.0.0-24`); no reescribe nada.
- **Log de Asterisk sin `tries to include nonexistent context`** (`2.12.0-20`): cada contexto generado incluye su `-custom` y varios módulos incluyen contextos que solo existen con colas, conferencias o grupos, así que cada recarga dejaba entre 8 y 20 avisos (decenas de miles de líneas al día). El generador crea un encabezado vacío para los includes que nadie define y `extensions.conf` trae los suyos. De paso, `callforward` y `parking` construyen los hints de dispositivo también para PJSIP (antes solo `sip` e `iax2`). Medido en la VM: 0 avisos por recarga.
- **`sip2pjsip`: conversor de dispositivos `chan_sip` a PJSIP** (`2.12.0-22`, `/usr/libexec/issabelpbx/sip2pjsip`): simulación por defecto, `--apply` guarda las filas originales y convierte en una transacción; probado en la VM hasta el registro SIP con el secreto original. El aviso de `backupengine` (`system 5.0.0-25`) lo menciona. No convierte troncales. Desde `2.12.0-23` la actualización del paquete lo ejecuta (`--upgrade`: plan en `/var/log/asterisk/sip2pjsip-<fecha>.log`, aplica solo si hay algo que convertir, aviso en el dashboard con los ids omitidos; idempotente).
- **`res_phoneprov` descargado** (`2.12.0-21`): ningún módulo usa el provisionamiento HTTP de Asterisk (los teléfonos van por `endpointconfig2`) y sin `serveraddr` avisaba en cada carga. `modules.conf` descarga `res_phoneprov.so` y `res_pjsip_phoneprov_provider.so`; un sitio que lo quiera lo reactiva con `load =>` en `modules_custom.conf`. Solo aplica a instalaciones nuevas o con `modules.conf` sin modificar. Quedan, a propósito, los avisos de arranque de `res_hep` (desactivado por diseño) y el override `macro-hangupcall` de Issabel.

## [1.3.0] — 2026-11-19 — Tlania: basada en Issabel, comentarios en español, tema `tenant` eliminado

- **Atribución.** Tlania se describe como distribución de código abierto basada en Issabel (los 18 README y el `Summary` del spec del framework dejan de derivarla de Elastix) y cada repo tiene una sección "Créditos y licencia" que la acredita. La modernización se atribuye a Evert Daniel Romero Garrido (README, `docs/modernization/README.md` y las entradas de changelog de los 19 specs). Licencias, cabeceras de copyright y los `Obsoletes/Provides/Conflicts: elastix-*` (compatibilidad de paquetes) no se tocaron.
- **Comentarios en español.** Se tradujeron los comentarios de todo el código propio de los 19 repos (unos 1.000 archivos, 12 escritores en paralelo). Solo cambiaron comentarios: se comprobó archivo por archivo contra `HEAD` (tokens PHP, AST de Python y comparación línea a línea). Quedan en su idioma las cabeceras de licencia y autor, el código de terceros, el código comentado y los comentarios dentro de cadenas que generan código o configuración. Las pruebas que ubicaban código por el texto de un comentario usan ahora el texto en español.
- **Tema `tenant` eliminado** (`framework 2bf14a2`): `tania3` es el tema por defecto y de respaldo; los CSS de `tania*` y `farsi_rtl` cargan sus propias imágenes. Los ids HTML `tenant-help` y `tenant-sticky` se conservan (nombres de elementos, no el tema).
- **DAHDI sin tarjeta, validado en la VM** (TD-13): compila, carga, crea spans dinámicos y la GUI los muestra; la prueba corrigió la página `dahdi` con spans nuevos (`2.12.0-17`) y el aviso `stir_shaken` de Asterisk 24 (`2.12.0-18`).
- **WebRTC con un navegador real, validado**: registro por WSS y llamada al `*43` con DTLS-SRTP e ICE conectados (298 paquetes enviados, 248 recibidos); la prueba queda en `tests/real-server/webrtc/`.
- **Llamada saliente real por la pasarela SIP del laboratorio, validada**: `ANSWERED`, 12 s hablados. Destapó dos errores corregidos (`2.12.0-19`): sección `auth` vacía en troncales sin autenticación y `trunkbalance` con `mysqli`.
- **SEC-24, `/etc` con dueño `asterisk`** (`framework 2da1e27`): defecto heredado de `paloConfig`, hallado al validar en la VM (ver SECURITY_AUDIT.md).
- **CI:** comentarios del workflow y del script en español; `main` de los 19 forks en verde con PHP 8.5.

## [1.2.0] — 2026-11-19 — Servidor real AlmaLinux 10, módulos completos y CI

Commits citados como `repo hash`.

**Validación en el servidor real (VM AlmaLinux 10.3, SELinux enforcing)**
- Batería de punta a punta para un servidor instalado (`issabelPBX c6a5da65`, `fa0a368f`, `ecc075bf`, `b009ff43`, `5db97e3d`): GUI, llamadas, CDR, grabaciones, servicios, webmail y SELinux. Etapa 11 sin falsos negativos por contadores de nftables (`24eb2f8b`). La extensión del teléfono físico (7904) queda fuera del rango de prueba (`69254706`).
- Validados con llamadas reales: `Alert-Info` en los INVITE (TD-30), fax con identificador de llamada hostil (TD-17), `cbmysql.conf` inerte (TD-12).
- SELinux: prosody y el helper de fail2ban (`framework 61356eb`), desinstalación limpia (`fd1198f`), montajes FAT del spool (`storage 067256d`).
- php-fpm se recarga cuando un paquete instala archivos web (`framework 08e7da8`); el reloj de rpm dejaba código viejo en opcache.

**issabelPBX**
- `install_amp` instala 76 de los 78 módulos (16 nuevos; una sola vez en actualizaciones); 12 páginas que el login de Issabel no mostraba (TD-55, `d508a161`). `installed-config.md5` con modo fijo (`ea12e217`).
- Dashboard: refresco AJAX roto y tasas de red en 0 con refresco ≥ 10 s (TD-14, `3326c684`, `3782f837`).
- Traducciones con `%S` que mataban páginas en PHP 8; `%S` en el changelog del spec que rompía rpmbuild (`3326c684`, `2fd4849a`, `6880e5cf`).
- Paging bajo Gosub, retorno de IVR, PJSIP TLS en 5061 (`6d997087`, `030fbf66`); CEL con MariaDB estricta (`46602d5b`); troncales PJSIP con registro (`bca5c241`); grabaciones solo con id entero (`1771f5d9`).
- Hook de dahdiconfig y lecturas del instalador como el usuario correcto (`aa01d1d7`, `e5fbe597`).

**Correo**
- Envío autenticado en el puerto 587 (STARTTLS + SASL) y su regla de firewall (`email_admin 6459fac`, `security 6f02b3b`).
- Webmail Roundcube de EPEL en Correo → Webmail, con fail2ban (`email_admin ff0d819`, `97214ab`, `91aa72a`).
- Sin contraseñas en claro en `email.db`; el respaldo guarda `sasldb2` (`email_admin 0995248`, `system f455333`, `40def35`, `9a1e1b7`). Mapas EL8 convertidos a lmdb (`ccc557e`); crons quitados al desinstalar (`4cc3020`).

**Seguridad y firewall**
- Reglas nuevas antes del reject final; reglas SIP TCP/TLS en actualizaciones (`security 0a3f4a2`, `b76254f`, `cfcb831`).
- Portknock: los scripts de root no abren bases de asterisk (`security 29790ee`); IPv4 detrás de PPP (`portknock e0efc48`, licencia GPLv3).
- Cambio de contraseña de base de datos con vuelta atrás (`security 5216824`); hardware_detector sin seguir symlinks y DHCP solo-teléfonos cerrado (`system 41559d0`, `053557b`); acceso directo a issabelPBX bloqueado cuando está deshabilitado (`pbx 9253142`); invitaciones de Meet limitadas (`extras edf6f61`); contactos privados (`agenda 10f303c`).

**Teléfonos (endpointconfig2)**
- Grandstream actuales y GXP16xx detectados, `Referer` en su interfaz JSON, servidores de respaldo limpiados al aprovisionar (`f758733`, `21fecd6`, `79c6937`); sesión liberada durante los event streams (`fd142a7`).

**Interfaz**
- Temas `tania`, `tania2` y `tania3` (`framework 61e5473`).
- Traducciones al portugués que no compilaban (`security ae8d2ab`, `reports b942d4d`); colores del visor de log (`reports 66a5d98`); varios fixes menores (`security 3b59265`, `system dc5903f`, `pbx 464bfc9`).

**Empaquetado y CI**
- Actualizaciones de RPM que salteaban las migraciones de base de datos (`endpointconfig2 65a7ec0`, `agenda 9fcf2bb`); `reports` requiere `issabel-pbx` (`d7a462b`).
- CI propia en los 19 forks: RPM y pruebas en `almalinux:10` en cada push a `main`, PHP 8.5 y bajo pedido 8.3 (ver TEST_PLAN.md). Destapó pruebas que solo pasaban en la máquina de desarrollo (`pbx 8c543dd`, `reports 03813d3`, `prosody-auth 4972011`, `issabelPBX 80f4dada`).

## [1.1.0] — 2026-11-18 — Contraseñas, jQuery 3 y endurecimiento

- **Contraseñas web:** PBKDF2-SHA256 con sal en lugar de MD5, mismo costo para usuarios inexistentes, 2FA en tiempo constante con 5 intentos (`framework 787961d`, `1229603`, `79f360d`); prosody y el servidor de contactos de teléfonos verifican el hash nuevo (`prosody-auth a523b41`, `endpointconfig2 937802d`); firstboot lo genera (`firstboot 298f166`, `f70741c`).
- **sudoers:** el usuario web ya no puede correr cualquier archivo como root; reglas de servicios con argumentos fijos (`framework 5124f91`, `88f2171`).
- **jQuery 3.7.1, jQuery UI 1.14.2 y Bootstrap 3.4.1**, sin jQuery Migrate, con el JavaScript de todos los módulos portado (`framework e33fdcb`, `e01d838` y un commit por fork).
- **SELinux enforcing** en EL10 (`framework 6effbb8`); fuera los repos yum de EL8 (`883967c`); `date.timezone` desde el sistema (`64eb801`).
- **Respaldos:** restauración con cuenta MariaDB limitada a la base, sin `root@'%'`, vistas con DEFINER, hash del admin conservado (`system f300bd6`, `7dcc453`, `0a3c5a8`, `e97740c`, `8e0ac6d`).
- **Seguridad:** inyección CSV, replay de portknock, bans compartidos de fail2ban, carrera del symlink de certbot, XSS almacenado en monitoreo (`framework 40b3788`, `security 057ab75`, `pbx dbcc0c0`); `/tmp/ipbx.lang` solo si es de root (`config_helpers 272a34f`, `firstboot 193c22f`).
- packetbl sobrevive a SIGPIPE y acota el reporte al RBL (`packetbl d22bd71`); llamadas de recordatorio con flite (`agenda 267b5f9`).
- **Del 17-11 (tarde):** exportación PDF con TCPDF 6.11.4 incluido (`framework 133eb31`, `ac8be98`); gráficos con Chart.js 4.6.1 en lugar de JpGraph (`framework 8418cc6`, `email_admin 48e57b0`, `system 0aad15c`); tokens CSRF en todos los módulos `sec_*` (`security e979067`); texto a voz con flite donde no hay festival (`pbx 26ec5a8`); defectos de la corrida funcional de la GUI (`framework f82e95f`, `pbx 438145a`, `system cc975a2`, `reports 660c76b`, `agenda 9f309ff`, `endpointconfig2 df8575d`, `security 9222173`).

## [1.0.0] — 2026-11-17 — Cierre de la sesión de revisión

- Análisis estático nivel 1 (ShellCheck, gitleaks, PHPStan) y sus correcciones (`abb67324`, `0897ed36`, `11f9362f`).
- Pruebas de transporte y seguridad (TLS, SRTP, WebRTC, AMI) (`3b3344a2`) y los defectos que encontraron (`d3c701df`): TLS en instalaciones nuevas y cliente AMI con Asterisk caído; mensajes del CDR con `__()` (`eccebded`).
- Decisiones registradas en MODERNIZATION_STATUS.md (`8547e569`).
- Prueba completa final en Docker: todo en verde (ver TEST_RESULTS.md).

## [0.9.0] — 2026-11-17 — Todos los módulos migrados; pendientes del plan cerrados

- Validación módulo por módulo: 78/78 frente a upstream; 18 opcionales migrados (`08e91dca`) y 60 por defecto (`2f920b0d`, 160/160 páginas); TD-55: backup/bulkextensions/bulkdids por defecto (`fd40c239`).
- Puntos explícitos de la misión: regex costosas en reportes CDR (`90b81905`) y contraseña AMI con caracteres especiales de punta a punta (`1fd87225`, verificado en vivo).
- Endurecimiento: troncales PJSIP sin auth identificadas solo por IP (`6d988fbd`); escape de etiquetas del menú en ~60 módulos (`a4156b19`).
- Pendientes diferidos cerrados: TD-56 (`412fc285`), SEC-23/TD-53/TD-54 (`9bd1a107`), lote del triage (`5743699b`), instalador/motor (`56189d78`), framework (`281c84ca`, `be0258e9`); firstboot `774a16c`.
- Regresión final: batería 23/23, smoke 27/27, CRUD 25/25, páginas 160/160, upgrade PASS.

## [0.8.0] — 2026-11-16 — Defectos de la revisión corregidos y pendientes cerrados

- Correcciones R1–R9 de las regresiones que introdujeron los fixes SEC/TD (backup, writequeuelog, recordings, digium_phones, paging, customerdb/inventorydb, tts, phpagiconf) y defectos extra: dictate/fax `FILTER()` con `-` final, gettext sin extensión, cron `custom` de colas, SQL en miscdests, puerto de troncales PJSIP ignorado. Detalle en SECURITY_AUDIT.md.
- Pruebas nuevas: escenarios SIPp G/H/I (auth rechazada, transferencia, saliente), CRUD web, actualización RPM, y suites unitarias por cada fix.
- RPM 2.12.0-8 (el Release no se había subido desde antes del programa).
- Regresión final: arnés 37/37, PHP 8.3 real OK, batería 18/18, smoke 27/27, CRUD web 25/25, upgrade 93/0.

## [0.7.1] — 2026-11-16 — Revisión independiente y corrección

- `queues/functions.inc/cron.php`: TD-32 seguía roto tras `8687b080` (el `case 'hourly'` reiniciaba `$cron` y todas las frecuencias aleatorias perdían `command`); día del mes aleatorio limitado a 1..28. Prueba nueva `framework/tests/queues_cron_test.php` (`32d5a185`).
- `tests/sipp/mission_scenarios.sh`: preflight que aborta ante datos ajenos, limpieza solo de filas marcadas, clave de MariaDB fuera del script, sondeos en lugar de esperas fijas (`32d5a185`, `f8f98e10`).
- Verificado en Docker: batería de misión 15/15 (dos corridas), smoke 27/27, arnés 32/32. Escenarios 1, 5, 11, 12 y 14 pasan a Verificado.
- MODERNIZATION_STATUS.md reescrito con estados respaldados por evidencia: el informe 0.7.0 declaraba cumplidos el registro PJSIP, la actualización RPM y los escenarios esenciales sin pruebas ejecutadas (`5fc7e9ae`).

## [0.7.0] — 2026-11-16 — Informe final consolidado del programa

- El informe final consolidado en MODERNIZATION_STATUS.md (los resultados por fase, los criterios de aceptación §15, las pendientes con método, las decisiones abiertas).
- El programa Tlania Fases 1–4 completas; Fase 5 backlog; Fase 6 parcial (10/17 verificados); Fase 7 informe este documento.
- El rig de escenarios runtime completo (runtime-compose.yaml + runtime_scenarios.sh + mission_scenarios.sh + 4 XMLs sipp) para reproducir la validación en cualquier momento.

## [0.6.1] — 2026-11-16 — DAHDI compilable contra EL10 (TD-13 build)

- Patch 7200: wrapper `from_timer` para kernels EL10 (RHEL 6.12 backportó el rename por debajo del gate 6.16) — backport de upstream 276c914.
- Test reproducible `dahdi_el10_build_test.sh`: fresh extract + serie 8 parches → exit 0, 33 .ko contra kernel-devel 6.12.0-264.16.1.el10_3 x86_64_v2.
- BUILD-ONLY: runtime con HW real sigue pendiente (TD-13/Fase 6).

## [0.5.4] — 2026-11-16 — Batería de misión: matriz de los 17 escenarios

- I2 idempotencia (diff=0) + I6 navegación E_ALL (14 módulos, hallazgos → TD-54).
- 17 escenarios: 8 verificados/parciales (interna, entrante, IVR, ringgroup, buzón, MoH, colgado-en-Gosub, recuperación + parking parcial) + CDR/CEL verificados; 9 pendientes con método documentado (sipp XML custom, llamada activa, trunk).
- TD-55: RPM instala 57/82 módulos (decisión M10). TD-56: retrieve muere con dir de módulo desinstalado. TD-54: hallazgos E_ALL runtime.

## [0.5.3] — 2026-11-16 — Escenarios A1–A5 verificados en runtime

- A2 cola cron_random: retrieve exit 0 (TD-32); A1 ringgroup: path ext-group→macro-dial→PJSIP ejecutado con originate; A5: GotoIf fijo + hint *21600 (TD-33/35); A3: [ivr-1] + fix desplegado (TD-31); A4: paging 8001 + page.agi pjsip (TD-34).
- TD-56 nuevo: retrieve_conf muere si queda el dir de un módulo desinstalado (usage registry consulta tablas eliminadas).

## [0.6.0] — 2026-11-16 — Entrega fusionada a main

- `main` avanzada por fast-forward a `b1e629ab` = todo el contenido de `modernization` (84+ commits del programa: SEC-1..22, TD-1..56, DAHDI, arnés 30/30, runtime smoke 27/27).
- PRs #1–#3 cerrados como superados (squash por área); #4 fusionado. Merge autorizado por el humano.

## [0.5.2] — 2026-11-16 — I2/I6 verificados + hallazgos runtime y packaging

- I2: retrieve_conf idempotente (diff=0 entre corridas). I6: navegación E_ALL de 14 módulos → 4 hallazgos runtime (TD-54, backlog).
- TD-55: el RPM instala 57/82 módulos (los 7 auditados faltantes instalados desde fuente para el test); decisión de packaging en M10. backup install flaky en 1ª corrida (PEAR escapeSimple TypeError) documentado.

## [0.5.1] — 2026-11-16 — Entrega: 4 PRs apilados por áreas

- Fase 6 runtime: install limpio + smoke **27/27** con imagen instalada (Asterisk 24/PHP 8.5.12, 25 llamadas SIPp con RTP).
- TEST_PLAN.md real (6 niveles con criterios).
- Entrega autorizada: PRs #1–#4 apilados por áreas (framework → módulos → DAHDI → docs), squash por área con SHAs de trazabilidad. Merge = decisión del equipo.
- Nota de infraestructura: el push requería helper de credencial explícito (el helper global de gh está autenticado con otra cuenta).

## [0.5.0] — 2026-11-16 — Fase 4 completa: tier-3 (F4-D) + módulos MEDIUM (F4-E)

- Auditoría profunda de los 82 árboles completada; 8 suites de regresión nuevas en la semana (arnés 30/30).
- F4-D: SEC-17/18 — customerdb/inventorydb drawListMenu + SQL + extract; phpagiconf borraba credenciales AMI; asternicivr fatal PHP 8 (`c0443a2b`, `be45a416`).
- F4-E: SEC-19..22 + funcionales HIGH — superfecta sinks/SQL/fuente dinámica; backup RCE por hooks de tarball (opt-in `--allow-restore-hooks`); tts fall-through + dialplan corruption; cidlookup SQL; digium conf injection (`da332fed`, `914d584a`, `96e5433e`).
- Diferidos no bloqueantes: SEC-23/TD-53 (adjacentes de writers, directiva L13).

## [0.4.3] — 2026-11-15 — Wave F4-C

- TD-42 cerrado: paging_get_devs y findmefollow_get a placeholders `?` + IsError; el UPDATE de findmefollow_get interpolaba grptime/pre_ring/needsconf sin escapar (ASTDB-derived) — 5 campos bindean.
- Suite callpath_fixes_test 78 → **82 asserts**; arnés 25/25; E_ALL gate exit 0; phpcs sin hallazgos nuevos.

## [0.4.2] — 2026-11-16 — Paquete DAHDI 3.4.0 para kernels modernos

- Serie de 7 parches commiteada en `patches/dahdi-3.4.0-modern-kernels/` (buildroot 0001/0003-0006 + 7000 propio: `.o_shipped`→cp + objtool-exclude + loader opt-in por IBT; 7100 propio: opvxa1200 `ccflags-y` + `DAHDI_SPAN_OPS` incondicional).
- Validación: tarball limpio → serie → `make modules` **exit 0, 33 .ko** contra kernel 7.3.4/gcc 16 (más nuevo que EL10).
- README con receta, knobs y notas de empaquetado EL10 (EPEL no trae dahdi → RPM propio en M10); pr77 como referencia (conflicta, cobertura equivalente).

## [0.4.1] — 2026-11-15 — Wave F4-B

- SEC-16/TD-41 cerrado: ivr (change_destination/delete/save_entries), findmefollow (4 funciones + guard :531), paging (page-group) — todos a placeholders `?` + IsError; queue_conf iface documentado safe-by-construction con pins.
- Suite callpath_fixes_test 41 → **78 asserts** RED(25)→GREEN; arnés 25/25; E_ALL gate exit 0.
- Investigación DAHDI registrada (TD-13): upstream oficial 3.4.0 (jun 2024); backports necesarios para kernels 6.x; fork Openvox con builds actuales; EPEL 10 no lo trae — decisión HW sigue abierta.

## [0.4.0] — 2026-11-15 — Fase 4-A: fixes de tránsito de llamada + compuerta E_ALL

- Harness E_ALL (94 archivos include-sweep, `97fd2fb4`): baseline exit 1 → **exit 0** tras las correcciones.
- 13 fixes en 6 módulos + generador (8 commits, `4ae26a43`..`eda11fdb`): ivr tabla typo (destinos nunca se aplicaban) + SQLi parametrizada; queues TypeError PHP 8 en retrieve_conf + escapes posicionales; findmefollow GotoIf malformado (pisaba __ALERT_INFO) + hints pjsip; paging SPAGE llega a PJSIP; voicemail guard imap + switch muerto; ringgroups guard; ext_meetme pruning typo.
- Suite callpath_fixes_test (41 asserts) RED(29)→GREEN; arnés **25/25 PASS**; phpcs estable 1E+22W.
- Adjacentes diferidos: SEC-16/TD-41 (SQL adyacente), FOLLOWME_AUTO_CREATE:531, queue_conf iface.

## [0.3.1] — 2026-11-15 — Wave SEC-2

- `e4e4af34` SEC-11: manager deny/permit escapados (test renderiza la página real con fila hostil; 32 asserts).
- `ba9b830f` TD-11: 8 clases muertas del generador eliminadas (111 líneas, cero llamadores probados, emisión byte-idéntica); `exec_sipaddheader` RETENIDO por llamadores vivos → TD-30/SEC-14.
- `4bce9bbb` SEC-12: DICTFILE/DICTFMT/RECFILE sanitizados (patrón doble capa), guard muerto de recordings reemplazado, auditoría de flujo por variable.
- TD-30: migración `SIPAddHeader`→`HASH(__SIPHEADERS)` en dialparties.agi + directory.agi (hook b() agregado al dialopts de macro-dial; twins phpagi con `set_sipheader()`; 33 asserts RED→GREEN; test nuevo en el arnés → 23/23).
- Arnés 23/23 PASS; phpcs estable 1E+22W.

## [0.3.0] — 2026-11-15 — Wave SEC: los 10 hallazgos de seguridad corregidos

- 5 writers paralelos (superficies disjuntas): `69a7dd01` fax SEC-1 (CRITICAL) · `5d351d25` music SEC-2 · `ab85dbe0` manager SEC-4 + asterisk-cli SEC-5 · `89b33670` callback/dictate/timeconditions SEC-6/7/8 · `b812542a` writequeuelog SEC-10 + conferences SEC-9 + motif SEC-3.
- 5 tests de regresión nuevos (121 assertions totales) con evidencia RED→GREEN; arnés completo **21/21 PASS**; phpcs global estable 1E+22W.
- Estado honesto: **Corregido, pendiente de validación runtime** (Fase 6 lab).
- Follow-ups registrados: SEC-11 (deny/permit escaping), SEC-12 (DICTFILE/DICTFMT + RECFILE), SEC-13 (doc fax ASCII).
- MODULE_AUDIT 82/82 tiers + SECURITY_AUDIT.md producidos con la auditoría profunda.

## [0.2.1] — 2026-11-15 — Fase 3 estática cerrada

- Arnés completo `framework/tests/`: **11/11 PASS** — línea base de regresión del programa.
- TD-7 cerrado sin cambio: los 3 sitios debug_backtrace no mutan parámetros (falso positivo heurístico, verificado por lectura).
- Decisión de entrega registrada: chained PRs por área (elección del humano); DAHDI/TD-13 sigue pendiente.
- Auditoría profunda de los 61 árboles restantes lanzada en background (Fase 4).

## [0.2.0] — 2026-11-15 — Fase 2 estática completada + primeros bloqueadores corregidos

- Mapa de riesgos del explorador integrado: PHP 8.5 vivo esencialmente limpio (falsos positivos resueltos: each()=jQuery, mysql_*=columnas, strftime=shim, ctors PHP4=shims); chan_sip 100% gated; ext_macro emite solo Gosub.
- ASTERISK24_COMPATIBILITY.md producido con evidencia path:line; TECHNICAL_DEBT.md TD-1..TD-16; MODULE_AUDIT.md con tiers (21 árboles).
- **fix TD-1**: `core/functions.inc.php:2086` `'0x68'`→`'104'` — phpcs scoped exit 0, dialplan_engine_test ALL PASS.
- **fix TD-3/E2**: `PEAR.php` track_errors no-op documentado con phpcs:ignore — db_connect_test ALL PASS.
- phpcs global: 3E+22W → **1E+22W** (restante: vendor aceptado TD-3/E3).

## [0.1.1] — 2026-11-15 — Línea base estática (Fase 1 cerrada)

- php -l sweep: 571/571 sin errores de sintaxis (PHP 8.5.12) — criterio de aceptación de sintaxis cumplido y documentado.
- PHPCompatibility 8.3–8.5: 3 ERROR + 22 WARNING en 14 archivos (exit 2), detalle y clasificación en PHP85_COMPATIBILITY.md y TECHNICAL_DEBT.md (TD-1…TD-10).
- Corrección de conteo: 82 árboles top-level (no 84); matriz MODULE_AUDIT generada por script.

## [0.1.0] — 2026-11-15 — Fase 1 Descubrimiento

- Creado `docs/modernization/` con los 12 documentos obligatorios de la misión + este changelog.
- Inventario completo versionado: 1921 archivos clasificados (INVENTORY.md + INVENTORY_FILES.md generado), 84 módulos descubiertos + framework + build.
- Línea base estática lanzada: `php -l` sweep (571 PHP, PHP 8.5.12) y PHPCompatibility `testVersion 8.3-8.5` sobre el repo completo (resultados a TEST_RESULTS.md al finalizar).
- Matriz MODULE_AUDIT.md generada con los 84 módulos en estado inicial "en auditoría".
- Triage inicial crudo documentado (señales, no hallazgos): ver MODERNIZATION_STATUS.md §Problemas encontrados.
- Sin cambios de código todavía.
