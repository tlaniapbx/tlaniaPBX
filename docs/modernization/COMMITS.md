# COMMITS — historial de commits de la rama de modernización

Este documento resume, agrupados por tema, los 101 commits de la rama `modernization` respecto a `main` (`bca33d33`), hasta el commit `d2c9a292` (2026-11-16). Cada entrada indica el hash, el tipo y el alcance del commit (en formato Conventional Commits) y explica en español qué cambió y por qué. El mensaje original completo de cada commit se consulta con `git show <hash>`. Para un resumen por versión, véase [CHANGELOG.md](CHANGELOG.md).

## Contenido

1. [Instalador, motor y privilegios (root y asterisk)](#1-instalador-motor-y-privilegios-root-y-asterisk)
2. [Base de datos, CDR y búsquedas MySQL](#2-base-de-datos-cdr-y-búsquedas-mysql)
3. [Análisis estático y primeras correcciones](#3-análisis-estático-y-primeras-correcciones)
4. [Correcciones de seguridad](#4-correcciones-de-seguridad)
5. [Correcciones del tránsito de llamadas](#5-correcciones-del-tránsito-de-llamadas)
6. [Módulos de nivel 3 y de riesgo medio](#6-módulos-de-nivel-3-y-de-riesgo-medio)
7. [DAHDI en kernels modernos](#7-dahdi-en-kernels-modernos)
8. [Documentación y validación en ejecución real](#8-documentación-y-validación-en-ejecución-real)

---

## 1. Instalador, motor y privilegios (root y asterisk)

Objetivo de este grupo: que el instalador y el motor de `amportal`, que corren como root, no ejecuten ni escriban nada que el usuario `asterisk` pueda manipular, y que detener Asterisk bajo systemd no corte las llamadas activas.

### Detención y arranque de Asterisk

| Commit | Cambio |
|---|---|
| `486dbeb8` `fix(engine)` | Bajo systemd, `amportal stop` y `restart` usaban `systemctl stop`, cuyo SIGTERM corta las llamadas activas, y siempre imprimían «Asterisk Stopped». Ahora el motor y `start_asterisk` envían primero `core stop gracefully` y esperan hasta `ASTSTOPTIMEOUT` (120 s por defecto en `start_asterisk`); si se agota, envían `core stop now` y solo después detienen la unidad. Nunca informan «Stopped» con Asterisk todavía en ejecución (salida 1) ni inician un segundo Asterisk. Evidencia: con una unidad atascada, la salida pasó de 0 a 1 con «[FATAL] Could not stop Asterisk», y en la VM un `restart` terminó en 8 s. |
| `2efc1f4a` `fix(framework)` | Protege el bucle de espera de la detención: un `ASTSTOPTIMEOUT` vacío desplazaba los argumentos y el bucle no terminaba mientras hubiera llamadas. Ahora los argumentos van entre comillas y la función usa 120 s y 2 s cuando los valores están vacíos o no son numéricos. También restringe los permisos de un `odbc.ini` existente. |
| `8393b295` `fix(framework)` | `call_hook` devuelve 1 cuando no hay un hook definido y era el último comando de cinco acciones de ciclo de vida, por lo que `amportal start`, `stop`, `restart` y `chown` salían con 1 aunque funcionaran. Ahora las llamadas son `call_hook ... \|\| true`. |
| `91452553` `fix(framework)` | La sonda `Restart=` usaba `systemctl show -p Restart --value`, que requiere systemd 230 o posterior; ahora lee `Restart=<valor>` y quita el prefijo, lo que funciona en cualquier versión. Amplía además la lista de nombres de variables de shell rechazados. |

### Lectura de la configuración

| Commit | Cambio |
|---|---|
| `632ca043` `fix(amportal)` | `gen_amp_conf.php` imprimía `export K=escapeshellcmd(v)`, que no es seguro para ejecutar: descartaba los valores con espacios y convertía `;` en `\;`. Ahora imprime `export K='v'` con `escapeshellarg()` y solo para nombres de variable válidos; `amportal` carga el resultado con `eval` en lugar de comillas invertidas. |
| `3d49eb66` `fix(framework)` | Valida la salida de `gen_amp_conf.php` antes de que `amportal` la evalúe: recorta los valores, escribe los saltos de línea como `$'\n'` para que cada configuración ocupe una línea y omite los valores con bytes nulos (que hacían fallar `escapeshellarg` en PHP 8). |
| `8309fc83` `fix(framework)` | `/etc/amportal.conf` es editable por `asterisk` (0660), pero `amportal` y el motor lo ejecutaban con `.` como root en cinco ramas de respaldo, así que ese usuario podía hacer que root ejecutara código. Ahora se lee como datos, no se ejecuta. |
| `4b2b5159` `fix(framework)` | La lectura de `amportal.conf` era cuadrática (una línea de 16k tardaba unos 19 s y podía colgar a root); pasa a tiempo lineal y conserva más nombres de configuración. |
| `5e79852e` `fix(framework)` | Al crear `/etc/tlaniapbx.conf`, el motor pegaba valores de `amportal.conf` entre comillas simples de PHP sin escapar; una `'` en cualquiera convertía el resto en código PHP que root incluía después. Se agrega `php_single_quoted()`. |
| `d6d5949c` `fix(framework)` | Desde que `gen_amp_conf.php` corre como `asterisk`, su salida está controlada por ese usuario. Root ahora acepta solo nombres de configuración de una lista de permitidos, de modo que una salida bien formada pero hostil no pueda exportar `LD_PRELOAD`, `BASH_ENV`, `PATH` ni `TLANIAPBX_CONF`. |

### Separación de privilegios en el instalador

| Commit | Cambio |
|---|---|
| `4aa2c33f` `fix(framework)` | `amportal` (root) ejecutaba el motor y `gen_amp_conf.php` desde `/var/lib/asterisk/bin`, que `asterisk` puede escribir. El paquete instala ahora copias en `/usr/libexec/tlaniapbx` (root:root 0755) y root ejecuta solo esas. |
| `dc1ae2af` `fix(framework)` | El motor ejecuta los hooks `tlaniapbx_engine_hook_*` como root solo si pertenecen a root y no son escribibles por el grupo ni por otros; si no, los informa por la salida de error y los omite. |
| `ba4c96fd` `fix(install)` | `install_amp` ignoraba un fallo al crear las copias de `/usr/libexec/tlaniapbx` y seguía; ahora se detiene, porque `amportal` se niega a funcionar sin ellas. |
| `0248e093` `fix(install)` | El código de los módulos (`module_admin install`, `enable`, `checkdepends`, `retrieve_conf`, las siete llamadas a `tlaniapbx_setting`) se ejecuta como `asterisk` mediante `install_run_as_user()`, no como root. Antes root ejecutaba el `install.php` de cada módulo desde un árbol escribible por `asterisk`. Además, `chown_asterisk` valida cada ruta contra una lista de permitidas (nunca `/`, `/etc`, `/usr` ni `/var`) y valida los nombres de propietario. |
| `c7ab1814` `fix(install)` | Cierra inyecciones de comandos de root y escrituras a través de enlaces simbólicos que halló una verificación independiente: `amp_mkdir()` ejecutaba `chown -R` sin escapar con una ruta derivada de un archivo escribible por `asterisk`; ahora usa `amp_mkdir_chown()`. |
| `08fb2fa8` `fix(install)` | Agrega a la lista de permitidos el directorio de sesiones PHP del framework y quita la contraseña de la base de datos de la línea de órdenes del `%post` (era visible con `ps` durante toda la instalación); ahora viaja por la variable de entorno `IPBX_INSTALL_DBPASS`. |
| `c6bf157c` `fix(install)` | Root dejó de escribir a través de rutas controladas por `asterisk`: `recursive_copy()` agrupa las operaciones y las ejecuta como `asterisk` con un archivo temporal `O_EXCL` renombrado sobre el destino, de modo que un enlace simbólico plantado se reemplaza y nunca se sigue. |
| `52d90fbb` `fix(install)` | Root solo escribe `amportal` en `AMPSBIN`; un directorio de `asterisk` enlazado a `/usr/local/sbin` ya no permite que root instale allí `retrieve_conf`, `module_admin` y otros. También elimina los `die` que salían con código 0. |
| `c357b110` `fix(install)` | En una instalación nueva, `systemd-tmpfiles` restablece `/var/www/html` a root:root en cada arranque y el proceso de `asterisk` no podía crear `admin/`; la interfaz nunca se instalaba. Root ahora crea el primer directorio faltante (`install_root_prepare_parent()`). |
| `f7625efe` `fix(install)` | El proceso de operaciones de archivos usaba `php -n`, que descarta las extensiones compartidas; en compilaciones donde `json` es compartida habría fallado. Ahora carga el `php.ini` y `php.d` de root y solo limpia `auto_prepend_file` y `auto_append_file`. |
| `cba30504` `fix(install)` | Cada actualización del RPM volvía a ejecutar `install_amp` y sobrescribía todos los archivos, con lo que `res_mysql.conf` y `cbmysql.conf` perdían la contraseña de la base de datos y se acumulaban unos 130 respaldos `.old_<fecha>`. Ahora se conservan las configuraciones modificadas localmente (el archivo nuevo llega como `.ipbxnew`) y la contraseña AMI deja de pasar por la línea de órdenes. |
| `289b694e` `fix(install)` | Corrige una consecuencia de lo anterior: en una instalación nueva se conservaban como «modificados localmente» los ejemplos de Asterisk (`manager.conf`, `modules.conf`), sin usuario AMI ni `#include` de los `*_additional.conf`. Una instalación nueva ahora reemplaza esos ejemplos. |
| `d124c07f` `fix(install)` | `install_odbc_ini()` devuelve `added`, `unchanged` o `error` (antes `false` significaba ambas cosas y `install_amp` imprimía OK tras un fallo), escribe mediante un archivo temporal y `rename`, rechaza `;` en los valores de AMI y exige Asterisk 13 o posterior. |
| `25b3d23a` `fix(framework)` | Nunca deja escritura de grupo en un `odbc.ini` existente: la máscara anterior habría permitido que `asterisk` modificara un archivo cuyas bibliotecas cargan procesos de root. |

### Actualización desde EL8 y registro de errores

| Commit | Cambio |
|---|---|
| `bc030a9b` `fix(spec)` | En una actualización desde EL8, `/etc/cron.hourly/tlaniaPBX` ya existía (lo escribía `retrieve_conf`, sin paquete dueño) y el archivo nuevo quedaba como `.rpmnew` sin usarse. Un `%pretrans` en Lua elimina el archivo anterior solo si su contenido coincide byte por byte con el que escribía `retrieve_conf`. |
| `4d0c6269` `fix(retrieve_conf)` | `retrieve_conf` enlazaba `sip.conf` y `sip_notify.conf` del módulo `core` aunque `chan_sip` no existiera (Asterisk 21 o posterior); ahora los omite cuando `chan_sip` no está disponible. |
| `8ab9a01d` `fix` | Las tres llamadas a `sprintf(__("AMI failure details:"),$line)` no tenían `%s`, así que el detalle nunca se registraba; ahora `ipbx_ami_failure_detail()` lo agrega y enmascara secretos y contraseñas. Además, el fax ya no supone su disponibilidad cuando AMI está caído sin dejar rastro. |
| `a54e88dc` `fix` | Con AMI caído en Asterisk 18 o posterior, el fax suponía `res_fax` y `spandsp` aunque el equipo no tuviera `res_fax_spandsp`; ahora `fax_detect_without_ami()` comprueba el módulo cuando conoce el directorio. |
| `ca912bae` `fix(core)` | Dejan de exportarse `AMPDBPASS` y `AMPMGRPASS` como globales del dialplan: Asterisk registra cada asignación de `[globals]` con su valor, por lo que ambas contraseñas llegaban a `/var/log/asterisk/full` en cada recarga. |
| `6ef281dc` `fix(core)` | Al abrir una ruta entrante inexistente (`display=did&extdisplay=<DID inexistente>`) se registraban avisos de variable no definida; ahora se maneja un destino vacío. |
| `bca33d33` `fix` | Al agregar un buzón sin los campos de opciones, se mostraban avisos y se escribían opciones rotas en `voicemail.conf` (`1001 => 1001,name,,,=`); cada opción toma el valor enviado o `no`, y `indications.conf` ya no se conserva. |

---

## 2. Base de datos, CDR y búsquedas MySQL

| Commit | Cambio |
|---|---|
| `908e236d` `fix(cdr)` | Rechaza un `CDRDBTYPE` no soportado con un mensaje claro (antes producía un índice indefinido y `postgres` se asignaba a `pgsql`, un controlador que no se incluye) y separa `host:puerto` y los sockets unix. `mysql` pasa a usar el controlador `mysqli`; el anterior apuntaba a uno que no existe. |
| `2ae1f9c6` `fix(framework,backup)` | `bootstrap.php` y `backup/bin/restore.php` construían el DSN de `cdrdb` con `CDRDBTYPE` o `AMPDBENGINE`; solo se incluye el controlador `mysqli`, así que el valor habitual `mysql` en instalaciones antiguas fallaba con «DB Error: not found». |
| `7e6a14ce` `fix(cdr)` | Los errores de base de datos se mostraban como CSV o gráficos vacíos; ahora se muestran. `bootstrap.php` acepta direcciones unix `unix(/ruta)`, `[ipv6]:puerto` y `host:puerto`. |
| `4c94f5d5` `fix(framework)` | La biblioteca `db_host_dsn.php` agrupa `tlaniapbx_db_host_dsn()` y `tlaniapbx_cdrdb_dsn()`; `db_connect.php` la usa para construir el DSN de `AMPDB` con unix, IPv6 y puerto. Además informa fallos de contraseña del AGI y restaura `odbc.ini` de forma atómica. |
| `bdacd3e1` `feat(sipsettings)` | El puerto UDP de PJSIP vale 5060 por defecto cuando `chan_sip` no existe (antes 5066, porque `chan_sip` ocupaba 5060). Teléfonos y troncales ya no deben apuntar al 5066 en Asterisk 21 o posterior. |
| `18b7a34f` `feat(cidlookup,dynroute)` | Las fuentes MySQL de `cidlookup` y `dynroute` usaban `MYSQL()` de `app_mysql`, que no existe desde Asterisk 21, así que se omitían; además dejaban la contraseña en el dialplan y en el registro, y pegaban `${CALLERID(num)}` sin escapar en el SQL. Ahora las atiende un AGI propio con `mysqli` (`tlaniapbx-mysql-lookup.php`). |
| `9f66ed0d` `fix(agi)` | El AGI de búsqueda leía cada valor con `GET FULL VARIABLE` y analizaba una respuesta de una sola línea que Asterisk no escapa; un valor con un salto de línea podía alterar otro valor. Ahora los valores se piden codificados en base64. |
| `a48d89de` `fix` | Hallazgos de la prueba en vivo: `extensionsettings` devolvía HTTP 500 sin extensiones, los campos de contraseña de las búsquedas y el caso de integración de la prueba con el DSN. |

---

## 3. Análisis estático y primeras correcciones

| Commit | Cambio |
|---|---|
| `9a926a99` `docs(modernization)` | Estructura inicial de la documentación del programa, inventario completo (1921 archivos versionados clasificados, 82 árboles de primer nivel), matriz de auditoría de módulos y línea base estática (`php -l` 571/571 en PHP 8.5.12; PHPCompatibility 8.3-8.5 con 3 errores y 22 advertencias en 14 archivos). |
| `1abc4c90` `fix(core)` | Escribe el `tos` de SIP como decimal (`'104'` en lugar de `'0x68'`) para eliminar el error de cadena hexadecimal; es una rama muerta en Asterisk 1.4 o posterior. Verificado: `php -l`, phpcs acotado y `dialplan_engine_test.php` ALL PASS. |
| `5b4a083c` `fix(pear)` | Documenta que `ini_set('track_errors')` es un no-op desde PHP 8.0; la línea del código de terceros se deja intacta, con un comentario y `phpcs:ignore`. phpcs global pasa a 1 error y 22 advertencias (el error restante es código de terceros aceptado). |
| `d8fee299` `docs(modernization)` | Cierra la fase estática: integra el mapa de riesgos (`chan_sip` totalmente detrás de compuertas, `ext_macro` solo emite Gosub, emisores muertos sin llamadores) y produce [ASTERISK24_COMPATIBILITY.md](ASTERISK24_COMPATIBILITY.md) y el registro de deuda técnica inicial. |
| `baaef10d` `docs(modernization)` | Cierra la fase de bloqueadores estáticos: arnés completo de `framework/tests` 11/11 como línea base de regresión, inspección de `debug_backtrace` sin cambios, y decisión de entrega en PR encadenados por área. Inicia la auditoría profunda de los 61 árboles restantes. |
| `97fd2fb4` `test(framework)` | Arnés de barrido E_ALL para todos los módulos: carga 94 archivos (20 del framework y 74 `functions.inc.php`) en procesos hijos aislados con `error_reporting=E_ALL`. Primera ejecución: salida 1 con 2 hallazgos (`findmefollow:568` y `ringgroups:437`, claves indefinidas), que fijan la línea base de aceptación. |

---

## 4. Correcciones de seguridad

El análisis de cada hallazgo (vector, CWE y verificación) está en [SECURITY_AUDIT.md](SECURITY_AUDIT.md).

| Commit | Cambio |
|---|---|
| `20cc47e6` `docs(modernization)` | Clasificación de los 82 árboles y auditoría de seguridad. La segunda pasada encontró 7 vulnerabilidades reales: inyección de comandos con el caller-ID entrante en `fax`, traversal de rutas y comandos de shell en la carga de música en espera, inyección SQL y reflejo del secreto AMI en `manager`, encadenamiento de acciones AMI en `asterisk-cli` e inyección de comandos en `callback`, `dictate` y `timeconditions`; además, tecnología obsoleta en `motif` e inyección en el dialplan desde `writequeuelog`. |
| `69a7dd01` `fix(security)` | `fax`: reemplaza el filtrado por listas negras de `STRREPLACE`/`REPLACE` por una lista blanca de `FILTER()` (`A-Za-z0-9 +.():@_<>-`) en la línea `System()` generada, reflejada en PHP por `fax_sanitize_callerid()`. Los caller-ID legítimos siguen siendo legibles. RED 17 fallos → GREEN 22; arnés 21/21. |
| `5d351d25` `fix(security)` | `music`: `music_validate_filename()` (lista blanca alfanumérica, espacio, punto, guion y guion bajo, hasta 100 caracteres, sin separadores) protege los nombres subidos; las rutas de destino se construyen con el nombre validado; las 6 llamadas a `exec()` usan `escapeshellarg()`; los `rm -rf` se reemplazan por `@unlink()` de rutas validadas. 30 aserciones. |
| `ab85dbe0` `fix(security)` | `manager`: `manager_get` y `manager_del` enlazan el nombre con un placeholder `?` y todo eco de secreto o nombre en HTML pasa por `manager_html_escape()`. `asterisk-cli`: `cli_sanitize_command()` quita CR y LF antes de la acción AMI `Command`. 23 aserciones. |
| `89b33670` `fix(security)` | `callback`, `dictate` y `timeconditions`: doble capa de defensa, con ayudantes de lista blanca en PHP para los valores literales del administrador y `FILTER()` de Asterisk para los valores resueltos en ejecución; el tiempo de espera se fuerza a dígitos y el correo de `dictate` se valida con `FILTER_VALIDATE_EMAIL` al guardar. 19 aserciones. |
| `b812542a` `fix(security)` | `writequeuelog` sanea los argumentos de `QueueLog` y `NoOp` que vienen de la base de datos; `conferences` cambia `ASTCONFAPP` a ConfBridge cuando `app_meetme` no está disponible (con un aviso único); `motif` condiciona la emisión de `Motif/` a la disponibilidad de `chan_motif` (eliminado en Asterisk 21) con un aviso al administrador y endurece los 9 `unserialize()` con `allowed_classes=false`. 27 aserciones. |
| `954b3871` `docs(modernization)` | Registra los resultados de la primera tanda (arnés 21/21, phpcs estable) y los hallazgos de seguimiento: escape de `deny`/`permit`, saneamiento de `DICTFILE`, `DICTFMT` y `RECFILE`, y la limitación ASCII de fax. |
| `e4e4af34` `fix(security)` | `manager`: los campos `deny` y `permit` también pasan por `manager_html_escape()`; la prueba renderiza la página real con una fila hostil. 32 aserciones. |
| `ba9b830f` `refactor(dialplan)` | Elimina emisores verificados como muertos: `ext_deadagi`, las cinco clases `ext_mysql_*`, `ext_meetmeadmin` y `ext_sipremoveheader` de `extensions.class.php` (111 líneas, cero llamadores comprobados por búsqueda). La emisión de los caminos vivos es idéntica byte por byte. Se conserva `exec_sipaddheader` de phpagi porque tiene llamadores vivos. |
| `4bce9bbb` `fix(security)` | `dictate` y `recordings`: auditoría de flujo de datos. `DICTFILE` viene del DTMF del llamante, `DICTFMT` de ASTDB escrito por un POST manipulable y `RECFILE` de la base de datos, donde la protección `str_replace('..')` era código muerto. Aplica la doble capa de `89b33670` y reemplaza la protección inactiva. |
| `dbb995ab` `fix(dialplan)` | Migra las llamadas de los AGI `dialparties.agi` y `directory.agi` desde `exec_sipaddheader()` (solo `chan_sip`; no hace nada en Asterisk 24) a `HASH(__SIPHEADERS)`: `set_sipheader()` en las dos copias de phpagi y un hook `b(func-apply-sipheaders^s^1)` en las `dialopts` de `macro-dial`. |
| `99fe25a9` `docs(modernization)` | Cierra esa tanda de correcciones: seguimientos corregidos con pruebas, arnés 23/23 y phpcs estable; toda la seguridad queda pendiente solo de validación en ejecución real. |

---

## 5. Correcciones del tránsito de llamadas

Todas las correcciones de esta sección tienen una prueba que falla antes y pasa después; la suite `callpath_fixes_test` crece de 41 a 82 aserciones.

| Commit | Cambio |
|---|---|
| `4ae26a43` `fix(ivr)` | `ivr_change_destination()` actualizaba `ivr_entires` (errata de tabla) y nunca aplicaba los cambios de destino. También parametriza `ivr_get_details`, `ivr_recordings_usage` e `ivr_check_destinations` (inyección SQL alcanzable por administradores mediante `extdisplay`). |
| `4e593052` `fix(queues)` | `in_array` tenía la aguja y el pajar invertidos y producía un TypeError en `retrieve_conf` con colas `cron_random` semanales o anuales; el escape de comas de los nombres de miembro se asigna en los dos sitios y el escape de `;` de `QREGEX` también. |
| `ba6a712c` `fix(findmefollow)` | La etiqueta mal formada `$[${PRIORITY}+2])}` hacía que las llamadas que ya traían `ALERT_INFO` tomaran la rama equivocada y pisaran `__ALERT_INFO`; los hints de activación por dispositivo incluyen ahora PJSIP; la lectura de `FOLLOWME_AUTO_CREATE` se protege con `isset`. |
| `0e578271` `fix(paging)` | La rama `SPAGE` omitía todo lo que no fuera `sip`; ahora acepta `pjsip` tras comprobar la existencia con `PJSIP_ENDPOINT()` dentro del AGI. |
| `d644c3a7` `fix(voicemail)` | La segunda condición de protección comprobaba `imapuser` por duplicado; ahora comprueba `imappassword` y no se escriben líneas `imappassword=` vacías. Elimina el `switch` inalcanzable de 35 líneas tras el retorno temprano de `voicemail_get_title()`. |
| `47dd2a86` `fix(ringgroups)` | Protección con `isset` para `EXTENSION_LIST_RINGGROUPS` (compuerta E_ALL). |
| `f39fb88b` `fix(meetme)` | `$stra[$i]` → `$str_array[$i]` en `ext_meetme`: las opciones que mezclan variables y literales ya no pierden caracteres literales (reproducido: `ConfBridge(777,${PIN},,)` perdía `ac`). |
| `eda11fdb` `test(callpath)` | Fija las 13 correcciones con 41 aserciones (nombre de tabla, orden de `in_array`, etiqueta de `GotoIf`, ramas PJSIP, escapes, protección IMAP, `switch` muerto, consultas parametrizadas, poda de `ext_meetme` y protecciones E_ALL). 29 fallos → 41 pasan. |
| `f0f2390c` `docs(modernization)` | Registra los resultados de esta tanda, la compuerta E_ALL (salida 0 en 94 archivos) y los seguimientos diferidos de SQL adyacente. |
| `4edb2c0c` `fix(ivr)` | Parametriza el SQL restante de `ivr` (`ivr_change_destination` y `ivr_delete`, y también el `DELETE` de `ivr_save_entries`, donde se elimina el `escapeSimple` del id que doblaba el escape de valores con comillas). |
| `4f80a680` `fix(findmefollow)` | Parametriza `change_destination`, `check_destinations` (`IN()` con `array_fill`), `recordings_usage` y `destinations`, y protege la lectura de `FOLLOWME_AUTO_CREATE` en `:531`. |
| `90042856` `fix(paging)` | Parametriza la consulta del grupo de paging (`getCol(?)`); `paging_get_devs()` conserva `escapeSimple`, resuelto después. |
| `061108d1` `test(callpath)` | Amplía la suite a 78 aserciones: presencia de placeholders, enlace de entradas hostiles mediante una base simulada (el SQL capturado y sus parámetros nunca se interpolan), protección de `:531` y seguridad por construcción de `queue_conf`. |
| `ecbf8c11` `docs(modernization)` | Cierra esa tanda de correcciones (arnés 25/25, E_ALL con salida 0) y registra la investigación de DAHDI: la última versión oficial es 3.4.0 (junio de 2024), necesita backports para kernels 6.x, el fork Openvox ofrece compilaciones actuales y EPEL 10 no lo trae. |
| `13fd79b3` `fix(sql)` | `paging_get_devs` y `findmefollow_get` pasan a placeholders `?`. El `UPDATE` de `findmefollow_get` era peor de lo registrado: `grptime`, `pre_ring` y `needsconf` se interpolaban sin escapar a partir de valores de ASTDB; ahora los 5 campos usan parámetros. Suite de 82 aserciones. |
| `02eb68e7` `docs(modernization)` | Cierra la tanda de SQL restante y deja en marcha dos auditorías profundas en segundo plano (8 árboles sin revisar y 6 módulos de riesgo medio). |

---

## 6. Módulos de nivel 3 y de riesgo medio

| Commit | Cambio |
|---|---|
| `c0443a2b` `fix(modules)` | `customerdb` e `inventorydb` usaban la firma antigua de 6 argumentos de `drawListMenu`: `$skip` indefinido, botón «Add» oculto y enlaces de navegación muertos. Se adaptan a la firma modernizada; se elimina `extract($_REQUEST)`; todo el CRUD se enlaza con `?` y valida errores. 50 aserciones. |
| `be45a416` `fix(modules)` | `phpagiconf`: la interfaz no tenía los campos de usuario y secreto de `asmanager`, así que cada guardado escribía credenciales AMI vacías en `phpagi.conf`; se restauran los campos y `update()` conserva los valores guardados cuando la entrada está vacía. `asternicivr`: `page.asternic.php` llamaba a una función que un commit del proyecto original había eliminado, lo que provocaba un error fatal en PHP 8. 24 aserciones. |
| `da332fed` `fix(superfecta)` | El SQL de `ajax.inc.php` y de los procesadores pasa a placeholders; `$_REQUEST['source']` se valida contra los módulos de fuentes instalados antes de incluirlo; todo argumento dinámico de `exec` o `proc_open` pasa por `escapeshellarg`; el CNAM de `Send_to_YAC`, que viene de un servicio remoto, se sanea; y el orden de los esquemas deshabilitados ahora ejecuta la consulta que construye. 44 aserciones. |
| `914d584a` `fix(backup)` | Los hooks leídos del tarball restaurado se ejecutaban tal cual (ejecución remota de código con un respaldo manipulado): ahora se rechazan salvo con `--allow-restore-hooks`. Los elementos de `--items` se validan (relativos, charset, sin `..`), los comandos `ps`, `tar`, `mysqldump`, `ssh` y `scp` escapan sus argumentos dinámicos, se evita la división por cero con un volcado vacío y se endurece `unserialize` con `allowed_classes`. 84 aserciones. |
| `96e5433e` `fix(modules)` | `tts`: al `switch` del motor le faltaba `break` y se ejecutaban hasta cinco motores por síntesis; ahora uno por llamada, con argumentos escapados; el texto del dialplan se sanea y `tts_getdestinfo` lee `tts_description`. `cidlookup`: CRUD parametrizado. `digium_phones`: las escrituras de configuración se sanean (CR/LF, `#`, `;` y `[` inicial) para que los nombres no puedan inyectar directivas. 72 aserciones. |
| `dc389a16` `docs(modernization)` | Cierra esta etapa: correcciones de los módulos de nivel 3 y de riesgo medio, arnés 30/30 con 8 suites nuevas y compuerta E_ALL con salida 0; siguiente paso, la validación en ejecución real. |

---

## 7. DAHDI en kernels modernos

| Commit | Cambio |
|---|---|
| `af0f845e` `build(dahdi)` | Serie de parches que lleva un `dahdi-linux-3.4.0` limpio a compilar completo en el kernel 7.3.4 con gcc 16 (salida 0, 33 `.ko`). El parche 7000 reemplaza `.o_shipped` por una materialización explícita del blob `vpmadt032`, lo excluye de objtool y vuelve opcional el cargador de código cerrado (`VPMADT032_LOADER=y`; sin `ENDBR` bajo IBT). El 7100 corrige `opvxa1200`, cuya definición de `DAHDI_SPAN_OPS` iba a `EXTRA_CFLAGS`, que el kbuild moderno ignora. |
| `d35bca4d` `docs(modernization)` | Registra la validación del paquete de parches. Quedan pendientes: revalidación en `kernel-devel` de EL10, `dahdi-tools`, ejecución con hardware real y la decisión de conservar o descartar el hardware. |
| `9e147371` `build(dahdi)` | Soporte para el kernel 6.12 de EL10: incorporó el cambio de nombre `from_timer` → `timer_container_of` por debajo del límite 6.16 que protege el parche 0006 de Buildroot, así que `wcte13xp`, `wcte12xp`, `wcte43x`, `wctc4xxp` y `xpp` fallaban. El parche 7200 incluye el fragmento de `kernel.h` del commit 276c914 del proyecto original (con `RHEL_VERSION_GE(9,8)`; EL10 = 2563) y se agrega la prueba reproducible de compilación en EL10. |
| `e09dd6ce` `docs(modernization)` | Registra la compilación verificada en EL10. |

---

## 8. Documentación y validación en ejecución real

Estos commits solo modifican documentación; registran resultados de pruebas, decisiones y el estado del programa. Los resultados se detallan en [TEST_RESULTS.md](TEST_RESULTS.md).

| Commit | Contenido |
|---|---|
| `12f9940f` `docs` | Documenta en el README los cambios del instalador, el motor y las pruebas: Asterisk 13 a 24 aceptados por `install_amp`, detención ordenada, carga de configuración con `eval` y `escapeshellarg`, limpieza del cron de EL8 con `%pretrans` y los nuevos scripts de `framework/tests`. |
| `028e05ba` `docs(modernization)` | Plan de pruebas real de 6 niveles con criterios de aceptación ([TEST_PLAN.md](TEST_PLAN.md)). |
| `fa21aafc` `docs(modernization)` | Evidencia de ejecución real: instalación limpia con smoke 27/27 en Asterisk 24, `retrieve_conf` sin APIs eliminadas, y recarga limpia del dialplan. |
| `961a56a8` `docs(modernization)` | Registra la entrega en 4 PR apilados por área (#1 a #4). |
| `cab09c76` `docs(modernization)` | Verifica la idempotencia de `retrieve_conf` y documenta los hallazgos de ejecución real E_ALL y la brecha de empaquetado de módulos. |
| `15b7432f` `docs(modernization)` | Escenarios A1 a A5 verificados en ejecución real; se descubre el fallo de `retrieve_conf` con el directorio de un módulo desinstalado. |
| `eaf0d687` `docs(modernization)` | Matriz de escenarios funcionales (8 verificados y 9 pendientes con su método). |
| `b1e629ab`, `c456df3e`, `f338ea9e`, `cd7cc707`, `569bbbb2`, `d2c9a292` `docs(modernization)` | Historial de depuración de los escenarios de registro PJSIP y de rechazo de autenticación (sipp con autenticación digest): los intentos, las hipótesis descartadas y el estado de cada diagnóstico. Quedó superado: el registro se verificó después en el proyecto dedicado (véase [TEST_RESULTS.md](TEST_RESULTS.md)). |
| `39f725e3` `docs(modernization)` | Registra la fusión de la entrega a `main` por fast-forward (`bca33d33..b1e629ab`), con el estado del programa en 0.6.0. |
| `c505b113` `docs(modernization)` | [MIGRATION_GUIDE.md](MIGRATION_GUIDE.md): procedimientos de instalación, actualización y migración con las protecciones validadas. |
| `584151d5` `docs(modernization)` | La validación en ejecución real queda bloqueada por el uso concurrente del laboratorio compartido; se diseña el proyecto compose dedicado. |
| `2a18a4c2` `docs(modernization)` | [ARCHITECTURE.md](ARCHITECTURE.md): capas, motor de dialplan, doble capa de base de datos, AMI y AGI, y topología del laboratorio. |
| `f5737786` `docs(modernization)` | Batería final en el stack dedicado: matriz funcional 10/17 verificada y persistencia del CDR por ODBC confirmada. |
