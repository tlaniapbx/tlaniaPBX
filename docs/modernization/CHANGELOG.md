# CHANGELOG — historial de cambios del programa de modernización

Formato: unidades de trabajo registradas como commits en la rama `modernization` (Conventional Commits). Cada versión resume los cambios por tema; los hashes permiten localizar el commit exacto. El detalle commit por commit está en [COMMITS.md](COMMITS.md). El trabajo previo de portado a EL10 (PHP 8 y endurecimiento de `install_amp` y privilegios) no se duplica aquí.

## [1.3.1] — 2026-11-20 — Migración: avisos al restaurar un respaldo antiguo, y log de Asterisk sin ruido

- **Respaldo sintético estilo EL8 restaurado en la VM** (ver [MIGRATION_GUIDE.md](MIGRATION_GUIDE.md), sección 3.2): el restore funciona, pero dejaba sin aviso las extensiones y troncales `chan_sip` (sin endpoint PJSIP) y el dialplan custom con `Macro()`. `backupengine` ahora lo avisa (`system 5.0.0-24`); no reescribe nada.
- **Log de Asterisk sin `tries to include nonexistent context`** (`2.12.0-20`): cada contexto generado incluye su `-custom` y varios módulos incluyen contextos que solo existen con colas, conferencias o grupos, así que cada recarga dejaba entre 8 y 20 avisos (decenas de miles de líneas al día). El generador crea un encabezado vacío para los includes que nadie define y `extensions.conf` trae los suyos. De paso, `callforward` y `parking` construyen los hints de dispositivo también para PJSIP (antes solo `sip` e `iax2`). Medido en la VM: 0 avisos por recarga.
- **`sip2pjsip`: conversor de dispositivos `chan_sip` a PJSIP** (`2.12.0-22`, `/usr/libexec/tlaniapbx/sip2pjsip`): simulación por defecto, `--apply` guarda las filas originales y convierte en una transacción; probado en la VM hasta el registro SIP con el secreto original. El aviso de `backupengine` (`system 5.0.0-25`) lo menciona. No convierte troncales. Desde `2.12.0-23` la actualización del paquete lo ejecuta (`--upgrade`: plan en `/var/log/asterisk/sip2pjsip-<fecha>.log`, aplica solo si hay algo que convertir, aviso en el dashboard con los ids omitidos; idempotente).
- **`res_phoneprov` descargado** (`2.12.0-21`): ningún módulo usa el provisionamiento HTTP de Asterisk (los teléfonos van por `endpointconfig2`) y sin `serveraddr` avisaba en cada carga. `modules.conf` descarga `res_phoneprov.so` y `res_pjsip_phoneprov_provider.so`; un sitio que lo quiera lo reactiva con `load =>` en `modules_custom.conf`. Solo aplica a instalaciones nuevas o con `modules.conf` sin modificar. Quedan, a propósito, los avisos de arranque de `res_hep` (desactivado por diseño) y el override `macro-hangupcall` de Tlania.

## [1.3.0] — 2026-11-19 — Tlania: basada en Issabel, comentarios en español, tema `tenant` eliminado

- **Atribución.** Tlania se describe como distribución de código abierto basada en Issabel (los 18 README y el `Summary` del spec del framework dejan de derivarla de Elastix) y cada repo tiene una sección "Créditos y licencia" que la acredita. La modernización se atribuye a Evert Daniel Romero Garrido (README, `docs/modernization/README.md` y las entradas de changelog de los 19 specs). Licencias, cabeceras de copyright y los `Obsoletes/Provides/Conflicts: elastix-*` (compatibilidad de paquetes) no se tocaron.
- **Comentarios en español.** Se tradujeron los comentarios de todo el código propio de los 19 repos (unos 1.000 archivos, 12 escritores en paralelo). Solo cambiaron comentarios: se comprobó archivo por archivo contra `HEAD` (tokens PHP, AST de Python y comparación línea a línea). Quedan en su idioma las cabeceras de licencia y autor, el código de terceros, el código comentado y los comentarios dentro de cadenas que generan código o configuración. Las pruebas que ubicaban código por el texto de un comentario usan ahora el texto en español.
- **Tema `tenant` eliminado** (`framework 2bf14a2`): `tania3` es el tema por defecto y de respaldo; los CSS de `tania*` y `farsi_rtl` cargan sus propias imágenes. Los ids HTML `tenant-help` y `tenant-sticky` se conservan (nombres de elementos, no el tema).
- **DAHDI sin tarjeta, validado en la VM:** compila, carga, crea spans dinámicos y la GUI los muestra; la prueba corrigió la página `dahdi` con spans nuevos (`2.12.0-17`) y el aviso `stir_shaken` de Asterisk 24 (`2.12.0-18`).
- **WebRTC con un navegador real, validado**: registro por WSS y llamada al `*43` con DTLS-SRTP e ICE conectados (298 paquetes enviados, 248 recibidos); la prueba queda en `tests/real-server/webrtc/`.
- **Llamada saliente real por la pasarela SIP del laboratorio, validada**: `ANSWERED`, 12 s hablados. Destapó dos errores corregidos (`2.12.0-19`): sección `auth` vacía en troncales sin autenticación y `trunkbalance` con `mysqli`.
- **`/etc` con dueño `asterisk`** (`framework 2da1e27`): defecto heredado de `paloConfig`, hallado al validar en la VM (ver [SECURITY_AUDIT.md](SECURITY_AUDIT.md)).
- **CI:** comentarios del workflow y del script en español; `main` de los 19 forks en verde con PHP 8.5.

## [1.2.0] — 2026-11-19 — Servidor real AlmaLinux 10, módulos completos y CI

Commits citados como `repo hash`.

**Validación en el servidor real (VM AlmaLinux 10.3, SELinux enforcing)**
- Batería de punta a punta para un servidor instalado (`tlaniaPBX c6a5da65`, `fa0a368f`, `ecc075bf`, `b009ff43`, `5db97e3d`): GUI, llamadas, CDR, grabaciones, servicios, webmail y SELinux. Etapa 11 sin falsos negativos por contadores de nftables (`24eb2f8b`). La extensión del teléfono físico (7904) queda fuera del rango de prueba (`69254706`).
- Validados con llamadas reales: `Alert-Info` en los INVITE, fax con identificador de llamada hostil y `cbmysql.conf` inerte.
- SELinux: prosody y el helper de fail2ban (`framework 61356eb`), desinstalación limpia (`fd1198f`), montajes FAT del spool (`storage 067256d`).
- php-fpm se recarga cuando un paquete instala archivos web (`framework 08e7da8`); el reloj de rpm dejaba código viejo en opcache.

**tlaniaPBX**
- `install_amp` instala 76 de los 78 módulos (16 nuevos; una sola vez en actualizaciones); 12 páginas que el login de Tlania no mostraba (`d508a161`). `installed-config.md5` con modo fijo (`ea12e217`).
- Dashboard: refresco AJAX roto y tasas de red en 0 con refresco de 10 s o más (`3326c684`, `3782f837`).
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
- Cambio de contraseña de base de datos con vuelta atrás (`security 5216824`); hardware_detector sin seguir symlinks y DHCP solo-teléfonos cerrado (`system 41559d0`, `053557b`); acceso directo a tlaniaPBX bloqueado cuando está deshabilitado (`pbx 9253142`); invitaciones de Meet limitadas (`extras edf6f61`; Meet se retiró después, EXT-001); contactos privados (`agenda 10f303c`).

**Teléfonos (endpointconfig2)**
- Grandstream actuales y GXP16xx detectados, `Referer` en su interfaz JSON, servidores de respaldo limpiados al aprovisionar (`f758733`, `21fecd6`, `79c6937`); sesión liberada durante los event streams (`fd142a7`).

**Interfaz**
- Temas `tania`, `tania2` y `tania3` (`framework 61e5473`).
- Traducciones al portugués que no compilaban (`security ae8d2ab`, `reports b942d4d`); colores del visor de log (`reports 66a5d98`); varios fixes menores (`security 3b59265`, `system dc5903f`, `pbx 464bfc9`).

**Empaquetado y CI**
- Actualizaciones de RPM que salteaban las migraciones de base de datos (`endpointconfig2 65a7ec0`, `agenda 9fcf2bb`); `reports` requiere `tlania-pbx` (`d7a462b`).
- CI propia en los 19 forks: RPM y pruebas en `almalinux:10` en cada push a `main`, PHP 8.5 y bajo pedido 8.3 (ver [TEST_PLAN.md](TEST_PLAN.md)). Destapó pruebas que solo pasaban en la máquina de desarrollo (`pbx 8c543dd`, `reports 03813d3`, `prosody-auth 4972011`, `tlaniaPBX 80f4dada`).

## [1.1.0] — 2026-11-18 — Contraseñas, jQuery 3 y endurecimiento

- **Contraseñas web:** PBKDF2-SHA256 con sal en lugar de MD5, mismo costo para usuarios inexistentes, 2FA en tiempo constante con 5 intentos (`framework 787961d`, `1229603`, `79f360d`); prosody y el servidor de contactos de teléfonos verifican el hash nuevo (`prosody-auth a523b41`, `endpointconfig2 937802d`); firstboot lo genera (`firstboot 298f166`, `f70741c`).
- **sudoers:** el usuario web ya no puede correr cualquier archivo como root; reglas de servicios con argumentos fijos (`framework 5124f91`, `88f2171`).
- **jQuery 3.7.1, jQuery UI 1.14.2 y Bootstrap 3.4.1**, sin jQuery Migrate, con el JavaScript de todos los módulos portado (`framework e33fdcb`, `e01d838` y un commit por fork).
- **SELinux enforcing** en EL10 (`framework 6effbb8`); fuera los repos yum de EL8 (`883967c`); `date.timezone` desde el sistema (`64eb801`).
- **Respaldos:** restauración con cuenta MariaDB limitada a la base, sin `root@'%'`, vistas con DEFINER, hash del admin conservado (`system f300bd6`, `7dcc453`, `0a3c5a8`, `e97740c`, `8e0ac6d`).
- **Seguridad:** inyección CSV, replay de portknock, bans compartidos de fail2ban, carrera del symlink de certbot, XSS almacenado en monitoreo (`framework 40b3788`, `security 057ab75`, `pbx dbcc0c0`); `/tmp/ipbx.lang` solo si es de root (`config_helpers 272a34f`, `firstboot 193c22f`).
- packetbl sobrevive a SIGPIPE y acota el reporte al RBL (`packetbl d22bd71`); llamadas de recordatorio con flite (`agenda 267b5f9`).
- **Del 17-11 (tarde):** exportación PDF con TCPDF 6.11.4 incluido (`framework 133eb31`, `ac8be98`); gráficos con Chart.js 4.6.1 en lugar de JpGraph (`framework 8418cc6`, `email_admin 48e57b0`, `system 0aad15c`); tokens CSRF en todos los módulos `sec_*` (`security e979067`); texto a voz con flite donde no hay festival (`pbx 26ec5a8`); defectos de la corrida funcional de la GUI (`framework f82e95f`, `pbx 438145a`, `system cc975a2`, `reports 660c76b`, `agenda 9f309ff`, `endpointconfig2 df8575d`, `security 9222173`).

## [1.0.0] — 2026-11-17 — Cierre de la revisión

- Análisis estático (ShellCheck, gitleaks y PHPStan) y sus correcciones (`abb67324`, `0897ed36`, `11f9362f`).
- Pruebas de transporte y seguridad (TLS, SRTP, WebRTC, AMI) (`3b3344a2`) y los defectos que encontraron (`d3c701df`): TLS en instalaciones nuevas y cliente AMI con Asterisk caído; mensajes del CDR con `__()` (`eccebded`).
- Decisiones registradas en [MODERNIZATION_STATUS.md](MODERNIZATION_STATUS.md) (`8547e569`).
- Prueba completa final en Docker: todo en verde (ver [TEST_RESULTS.md](TEST_RESULTS.md)).

## [0.9.0] — 2026-11-17 — Todos los módulos migrados y pendientes cerrados

- Validación módulo por módulo: 78/78 frente al proyecto original; 18 módulos opcionales migrados (`08e91dca`) y 60 por defecto (`2f920b0d`, 160/160 páginas); `backup`, `bulkextensions` y `bulkdids` pasan a instalarse por defecto (`fd40c239`).
- Puntos explícitos de aceptación: expresiones regulares costosas en los reportes CDR (`90b81905`) y contraseña AMI con caracteres especiales de punta a punta (`1fd87225`, verificado en vivo).
- Endurecimiento: troncales PJSIP sin autenticación identificadas solo por IP (`6d988fbd`); escape de las etiquetas del menú en unos 60 módulos (`a4156b19`).
- Pendientes diferidos cerrados: la lista de módulos cacheada tras desinstalar uno (`412fc285`), los defectos menores adyacentes y los hallazgos E_ALL en ejecución real (`9bd1a107`), el lote de correcciones del instalador y del motor (`5743699b`, `56189d78`), el framework (`281c84ca`, `be0258e9`) y `firstboot` (`774a16c`).
- Regresión final: batería 23/23, smoke 27/27, CRUD 25/25, páginas 160/160, actualización PASS.

## [0.8.0] — 2026-11-16 — Defectos de la revisión corregidos y pendientes cerrados

- Se corrigieron las regresiones que introdujeron las correcciones de seguridad (`backup`, `writequeuelog`, `recordings`, `digium_phones`, `paging`, `customerdb`/`inventorydb`, `tts`, `phpagiconf`) y otros defectos: `FILTER()` con `-` final en `dictate` y `fax`, gettext sin la extensión, cron `custom` de colas, SQL en `miscdests` y puerto de troncales PJSIP ignorado. Detalle en [SECURITY_AUDIT.md](SECURITY_AUDIT.md).
- Pruebas nuevas: escenarios SIPp G, H e I (auth rechazada, transferencia, saliente), CRUD web, actualización RPM y suites unitarias por cada corrección.
- RPM 2.12.0-8 (el Release no se había subido desde antes del programa).
- Regresión final: arnés 37/37, PHP 8.3 real OK, batería 18/18, smoke 27/27, CRUD web 25/25, actualización 93/0.

## [0.7.1] — 2026-11-16 — Revisión independiente y corrección

- `queues/functions.inc/cron.php`: el cron aleatorio de las colas seguía roto tras `8687b080` (el `case 'hourly'` reiniciaba `$cron` y todas las frecuencias aleatorias perdían `command`); el día del mes aleatorio se limita a 1..28. Prueba nueva `framework/tests/queues_cron_test.php` (`32d5a185`).
- `tests/sipp/mission_scenarios.sh`: verificación previa que aborta ante datos ajenos, limpieza solo de las filas marcadas, clave de MariaDB fuera del script y sondeos en lugar de esperas fijas (`32d5a185`, `f8f98e10`).
- Verificado en Docker: batería funcional 15/15 (dos corridas), smoke 27/27, arnés 32/32. Los escenarios de registro, IVR, cola, buzón y música en espera pasan a Verificado.
- [MODERNIZATION_STATUS.md](MODERNIZATION_STATUS.md) se reescribió con estados respaldados por evidencia: el informe anterior declaraba cumplidos el registro PJSIP, la actualización RPM y los escenarios esenciales sin pruebas ejecutadas (`5fc7e9ae`).

## [0.7.0] — 2026-11-16 — Informe final consolidado

- Informe final consolidado en [MODERNIZATION_STATUS.md](MODERNIZATION_STATUS.md): resultados por área, criterios de aceptación, pendientes con su método y decisiones abiertas.
- Estado del programa en ese momento: auditoría y correcciones de código completas, validación en ejecución real parcial (10 de 17 escenarios verificados) y deuda estructural pendiente.
- Se incorporó el conjunto completo de escenarios de ejecución real (`runtime-compose.yaml`, `runtime_scenarios.sh`, `mission_scenarios.sh` y 4 XML de sipp) para reproducir la validación en cualquier momento.

## [0.6.1] — 2026-11-16 — DAHDI compilable contra EL10

- Parche 7200: envoltura de `from_timer` para kernels EL10 (RHEL 6.12 incorporó el cambio de nombre por debajo de la versión 6.16 que usaba la protección); backport del commit 276c914 del proyecto original.
- Prueba reproducible `dahdi_el10_build_test.sh`: extracción limpia + serie de 8 parches → salida 0 y 33 `.ko` contra `kernel-devel 6.12.0-264.16.1.el10_3 x86_64_v2`.
- Solo compilación: la ejecución con hardware real seguía pendiente.

## [0.6.0] — 2026-11-16 — Entrega fusionada a main

- `main` avanzó por fast-forward a `b1e629ab`, con todo el contenido de `modernization` (más de 84 commits del programa: correcciones de seguridad, de deuda técnica y de DAHDI, arnés 30/30 y smoke de ejecución real 27/27).
- Los PR #1 a #3 se cerraron como superados (squash por área) y el #4 se fusionó, con autorización del responsable del proyecto.

## [0.5.4] — 2026-11-16 — Matriz de los 17 escenarios funcionales

- Idempotencia de `retrieve_conf` (diff = 0) y navegación E_ALL de 14 módulos, que reveló hallazgos en ejecución real.
- 17 escenarios: 8 verificados o parciales (interna, entrante, IVR, ringgroup, buzón, música en espera, colgado dentro de Gosub y recuperación, más parqueo parcial) y CDR/CEL verificados; 9 pendientes con su método documentado (XML de sipp personalizados, llamada activa y troncal).
- Hallazgos de empaquetado: el RPM instalaba 57 de 82 módulos y `retrieve_conf` fallaba si quedaba el directorio de un módulo desinstalado.

## [0.5.3] — 2026-11-16 — Escenarios A1 a A5 verificados en ejecución real

- A2, cola con `cron_random`: `retrieve_conf` termina con salida 0. A1, ringgroup: se ejecutó la ruta `ext-group` → `macro-dial` → PJSIP con un originate. A5: `GotoIf` corregido y hint `*21600`. A3: `[ivr-1]` y corrección desplegada. A4: paging 8001 y `page.agi` con PJSIP.
- Hallazgo nuevo: `retrieve_conf` fallaba si quedaba el directorio de un módulo desinstalado (el registro de uso consultaba tablas eliminadas).

## [0.5.2] — 2026-11-16 — Idempotencia verificada y hallazgos de ejecución real y empaquetado

- `retrieve_conf` es idempotente (diff = 0 entre corridas). La navegación E_ALL de 14 módulos produjo 4 hallazgos en ejecución real, registrados como deuda.
- El RPM instalaba 57 de 82 módulos (los 7 auditados que faltaban se instalaron desde el código fuente para la prueba). La instalación de `backup` fallaba de forma intermitente en la primera corrida (`escapeSimple` de PEAR lanzaba un TypeError); quedó documentado.

## [0.5.1] — 2026-11-16 — Entrega: 4 PR apilados por áreas

- Ejecución real: instalación limpia y smoke **27/27** con la imagen instalada (Asterisk 24, PHP 8.5.12, 25 llamadas SIPp con RTP).
- [TEST_PLAN.md](TEST_PLAN.md) real, con 6 niveles y criterios de aceptación.
- Entrega autorizada: PR #1 a #4 apilados por áreas (framework, módulos, DAHDI y documentación), con squash por área y los SHA de trazabilidad. La fusión es decisión del equipo.
- Nota de infraestructura: el push requería un helper de credenciales explícito (el helper global de gh estaba autenticado con otra cuenta).

## [0.5.0] — 2026-11-16 — Módulos de nivel 3 y de riesgo MEDIUM

- Auditoría profunda de los 82 árboles completada; 8 suites de regresión nuevas en la semana (arnés 30/30).
- `customerdb` e `inventorydb` (firma de `drawListMenu`, SQL y `extract`), `phpagiconf` (borraba las credenciales AMI) y `asternicivr` (error fatal con PHP 8) (`c0443a2b`, `be45a416`).
- `superfecta` (comandos, SQL y fuente dinámica), `backup` (ejecución remota de código por hooks del tarball; ahora requiere `--allow-restore-hooks`), `tts` (`switch` sin `break` y corrupción del dialplan), `cidlookup` (SQL) y `digium_phones` (inyección en la configuración) (`da332fed`, `914d584a`, `96e5433e`).
- Diferidos y no bloqueantes: defectos menores adyacentes que los escritores reportaron fuera de su alcance.

## [0.4.3] — 2026-11-15 — SQL restante de paging y findmefollow

- `paging_get_devs` y `findmefollow_get` pasan a placeholders `?` con validación de errores; el UPDATE de `findmefollow_get` interpolaba `grptime`, `pre_ring` y `needsconf` sin escapar (valores derivados de ASTDB) y ahora los 5 campos usan parámetros.
- La suite `callpath_fixes_test` pasa de 78 a **82 aserciones**; arnés 25/25; compuerta E_ALL con salida 0; phpcs sin hallazgos nuevos.

## [0.4.2] — 2026-11-16 — Paquete DAHDI 3.4.0 para kernels modernos

- Serie de 7 parches en `patches/dahdi-3.4.0-modern-kernels/` (Buildroot 0001/0003-0006, más el 7000 propio: `.o_shipped` → `cp`, exclusión de objtool y cargador opcional por IBT; y el 7100 propio: `ccflags-y` en `opvxa1200` y `DAHDI_SPAN_OPS` incondicional).
- Validación: tarball limpio → serie → `make modules` con **salida 0 y 33 `.ko`** contra kernel 7.3.4 y gcc 16 (más reciente que EL10).
- README con la receta, las opciones y las notas de empaquetado para EL10 (EPEL no trae `dahdi`, por lo que se necesita un RPM propio); el parche de referencia del proyecto original se conserva solo como documentación (entra en conflicto, con cobertura equivalente).

## [0.4.1] — 2026-11-15 — SQL parametrizado en ivr, findmefollow y paging

- `ivr` (cambio de destino, borrado y guardado de entradas), `findmefollow` (4 funciones y una protección) y `paging` (grupo de paging) pasan a placeholders `?` con validación de errores; el `iface` de `queue_conf` se documenta como seguro por construcción y se fija con pruebas.
- La suite `callpath_fixes_test` pasa de 41 a **78 aserciones** (25 fallaban antes de las correcciones); arnés 25/25; compuerta E_ALL con salida 0.
- Investigación de DAHDI: la versión oficial del proyecto original es la 3.4.0 (junio de 2024); los kernels 6.x necesitan backports; el fork Openvox tiene compilaciones actuales; EPEL 10 no la trae. La decisión sobre el hardware seguía abierta.

## [0.4.0] — 2026-11-15 — Correcciones de tránsito de llamadas y compuerta E_ALL

- Arnés E_ALL (barrido de 94 archivos, `97fd2fb4`): de salida 1 en la línea base a **salida 0** tras las correcciones.
- 13 correcciones en 6 módulos y en el generador (8 commits, `4ae26a43` a `eda11fdb`): `ivr` (typo de tabla que impedía aplicar los cambios de destino, más SQL parametrizado), `queues` (TypeError de PHP 8 en `retrieve_conf` y escapes de argumentos posicionales), `findmefollow` (`GotoIf` mal formado que pisaba `__ALERT_INFO`, más hints PJSIP), `paging` (SPAGE llega a PJSIP), `voicemail` (protección de IMAP y `switch` muerto), `ringgroups` (protección de configuración) y `ext_meetme` (typo al podar opciones).
- Suite `callpath_fixes_test` (41 aserciones, 29 fallaban antes); arnés **25/25**; phpcs estable con 1 error y 22 advertencias.
- Defectos adyacentes aplazados en ese momento: SQL vecino, la protección de `FOLLOWME_AUTO_CREATE` en `:531` y el `iface` de `queue_conf`.

## [0.3.1] — 2026-11-15 — Segunda tanda de correcciones de seguridad

- `e4e4af34`: `deny` y `permit` de `manager` escapados (la prueba renderiza la página real con una fila hostil; 32 aserciones).
- `ba9b830f`: 8 clases muertas del generador eliminadas (111 líneas, cero llamadores comprobados, emisión idéntica byte por byte); `exec_sipaddheader` se conserva por tener llamadores vivos.
- `4bce9bbb`: `DICTFILE`, `DICTFMT` y `RECFILE` saneados (patrón de doble capa), protección muerta de `recordings` reemplazada y auditoría del flujo por variable.
- Migración de `SIPAddHeader` a `HASH(__SIPHEADERS)` en `dialparties.agi` y `directory.agi` (se agregó el hook `b()` a `dialopts` de `macro-dial`; los gemelos de phpagi usan `set_sipheader()`; 33 aserciones, con prueba nueva en el arnés → 23/23).
- Arnés 23/23; phpcs estable con 1 error y 22 advertencias.

## [0.3.0] — 2026-11-15 — Los 10 hallazgos de seguridad corregidos

- 5 escritores en paralelo con superficies de edición disjuntas: `69a7dd01` fax (CRITICAL) · `5d351d25` music · `ab85dbe0` manager y asterisk-cli · `89b33670` callback, dictate y timeconditions · `b812542a` writequeuelog, conferences y motif.
- 5 pruebas de regresión nuevas (121 aserciones en total) que fallaban antes y pasan después; arnés completo **21/21**; phpcs global estable con 1 error y 22 advertencias.
- Estado en ese momento: **corregido, pendiente de validación en ejecución real**.
- Seguimiento registrado: escape de `deny`/`permit`, saneamiento de `DICTFILE`/`DICTFMT`/`RECFILE` y documentación de la limitación ASCII de fax.
- [MODULE_AUDIT.md](MODULE_AUDIT.md) con los 82 árboles clasificados y [SECURITY_AUDIT.md](SECURITY_AUDIT.md) producidos con la auditoría profunda.

## [0.2.1] — 2026-11-15 — Análisis estático cerrado

- Arnés completo `framework/tests/`: **11/11** en verde, como línea base de regresión del programa.
- Se cerró sin cambios el hallazgo de `debug_backtrace`: los 3 sitios no mutan parámetros (falso positivo heurístico, verificado por lectura).
- Decisión de entrega registrada: PR encadenados por área, elegidos por el responsable del proyecto; DAHDI seguía pendiente.
- Se lanzó en segundo plano la auditoría profunda de los 61 árboles restantes.

## [0.2.0] — 2026-11-15 — Auditoría estática completada y primeros bloqueadores corregidos

- Mapa de riesgos integrado: PHP 8.5 esencialmente limpio en el código vivo (falsos positivos resueltos: `each()` es jQuery, `mysql_*` son columnas, `strftime` tiene su propia función de compatibilidad y los constructores PHP4 delegan a `__construct`); `chan_sip` está 100 % detrás de compuertas; `ext_macro` emite solo Gosub.
- [ASTERISK24_COMPATIBILITY.md](ASTERISK24_COMPATIBILITY.md) producido con evidencia ruta:línea, [TECHNICAL_DEBT.md](TECHNICAL_DEBT.md) y [MODULE_AUDIT.md](MODULE_AUDIT.md) con la clasificación de 21 árboles.
- **Corrección:** `core/functions.inc.php:2194`, `'0x68'` → `'104'`; phpcs acotado con salida 0 y `dialplan_engine_test` ALL PASS.
- **Corrección:** `PEAR.php`, `track_errors` documentado como no-op con `phpcs:ignore`; `db_connect_test` ALL PASS.
- phpcs global: de 3 errores y 22 advertencias a **1 error y 22 advertencias** (queda el código de terceros de PEAR aceptado).

## [0.1.1] — 2026-11-15 — Línea base estática

- Barrido de `php -l`: 571/571 sin errores de sintaxis (PHP 8.5.12); el criterio de aceptación de sintaxis queda cumplido y documentado.
- PHPCompatibility 8.3–8.5: 3 errores y 22 advertencias en 14 archivos (salida 2); detalle y clasificación en [PHP85_COMPATIBILITY.md](PHP85_COMPATIBILITY.md) y [TECHNICAL_DEBT.md](TECHNICAL_DEBT.md).
- Corrección del conteo: 82 árboles de primer nivel (no 84); la matriz [MODULE_AUDIT.md](MODULE_AUDIT.md) se generó con un script.

## [0.1.0] — 2026-11-15 — Descubrimiento

- Se creó `docs/modernization/` con la documentación base del programa y este historial.
- Inventario completo de lo versionado: 1921 archivos clasificados ([INVENTORY.md](INVENTORY.md) e [INVENTORY_FILES.md](INVENTORY_FILES.md), generado), 84 módulos descubiertos más el framework y `build`.
- Línea base estática: barrido de `php -l` (571 PHP, PHP 8.5.12) y PHPCompatibility `testVersion 8.3-8.5` sobre todo el repositorio.
- Matriz [MODULE_AUDIT.md](MODULE_AUDIT.md) generada con los 84 módulos en estado inicial «en auditoría».
- Sin cambios de código todavía.
