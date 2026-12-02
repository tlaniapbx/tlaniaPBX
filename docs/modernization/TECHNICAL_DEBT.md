# TECHNICAL_DEBT — registro de deuda técnica

Este documento reúne los defectos, riesgos y deudas detectados durante la auditoría de tlaniaPBX y su estado actual. Cada entrada explica qué es el problema, por qué existe, qué impacto tiene y cómo está hoy.

**Severidad:** CRITICAL (seguridad, datos o llamadas en riesgo), HIGH (función rota o comportamiento incorrecto), MEDIUM (degradación, código de terceros o robustez) y LOW (estilo o mejoras menores).

**Estados:** pendiente, en corrección, corregido (con el commit que lo resuelve), verificado (comprobado en ejecución real), aceptado (se decidió no cambiarlo, con su justificación), resuelto sin deuda (era un falso positivo) y no aplica.

Las evidencias con ruta y línea están en [ASTERISK24_COMPATIBILITY.md](ASTERISK24_COMPATIBILITY.md) y [PHP85_COMPATIBILITY.md](PHP85_COMPATIBILITY.md). Los hallazgos de seguridad con su análisis (vector, CWE, corrección) están además en [SECURITY_AUDIT.md](SECURITY_AUDIT.md). Los resultados de las pruebas están en [TEST_RESULTS.md](TEST_RESULTS.md).

**Regla de trabajo:** no se borra nada sin verificar que no tiene llamadores y sin pruebas, y no se hacen refactorizaciones cosméticas sin un beneficio verificable.

## Contenido

1. [Compatibilidad con PHP 8 y código de terceros](#1-compatibilidad-con-php-8-y-código-de-terceros)
2. [Compatibilidad con Asterisk 24 y plataforma](#2-compatibilidad-con-asterisk-24-y-plataforma)
3. [Seguridad](#3-seguridad)
4. [Defectos funcionales del tránsito de llamadas](#4-defectos-funcionales-del-tránsito-de-llamadas)
5. [Módulos de nivel 3 y de riesgo medio](#5-módulos-de-nivel-3-y-de-riesgo-medio)
6. [Hallazgos de ejecución real y de empaquetado](#6-hallazgos-de-ejecución-real-y-de-empaquetado)
7. [Correcciones del instalador y del motor](#7-correcciones-del-instalador-y-del-motor)
8. [Deuda estructural pendiente](#8-deuda-estructural-pendiente)

---

## 1. Compatibilidad con PHP 8 y código de terceros

### Cadena hexadecimal `'0x68'` en `core/functions.inc.php`
- **Qué es:** `core/functions.inc.php:2086` comparaba con la cadena `'0x68'`, que PHP 7 y posteriores ya no interpretan como número hexadecimal (aviso de PHPCompatibility). Estaba en una rama muerta que solo aplicaba a Asterisk anterior a 1.4.
- **Por qué existe:** código heredado del proyecto original.
- **Impacto:** HIGH por ser un hallazgo de nivel ERROR en el código vivo del núcleo; en la práctica la rama no se ejecuta.
- **Estado:** verificado. Se reemplazó por `'104'` (el mismo valor); phpcs acotado terminó con salida 0 y `dialplan_engine_test` pasó completo.

### Archivo vacío `userman/functions.inc/auth/tlaniapbx.php`
- **Qué es:** el archivo tiene 0 bytes. Ya estaba vacío en el proyecto original (es un marcador de origen, no una regresión).
- **Impacto:** LOW. Podría indicar un controlador de autenticación sin implementar.
- **Estado:** resuelto como hallazgo. La verificación funcional del inicio de sesión de `userman` se hace con las pruebas de extremo a extremo.

### Código de terceros de PEAR (`PEAR.php` y `DB.php`)
- **Qué es:** el framework incluye PEAR DB 1.12.3 y PEAR.php 1.10.18 en `framework/amp_conf/htdocs/admin/libraries/pear/`. PHPCompatibility reporta cuatro cosas: el uso de `track_errors` (eliminado en PHP 8.0), la modificación de `debug_backtrace` (en `PEAR.php:908`), `trigger_error(E_USER_ERROR)` (obsoleto en PHP 8.4) y `dl()` (obsoleto desde PHP 5.3).
- **Por qué existe:** PEAR se incluye tal cual porque el código de los módulos depende de su API. Reestructurar su manejo de errores exige una decisión sobre el reemplazo de la biblioteca.
- **Impacto:** MEDIUM. El uso de `track_errors` es un no-op comprobado desde PHP 8.0; el resto son avisos sobre ramas que no se toman en las versiones actuales. El de `debug_backtrace` es el único ERROR que queda en el repositorio, y se deja visible a propósito.
- **Estado:** el uso de `track_errors` está resuelto (la línea se deja intacta, se documenta como no-op con `phpcs:ignore` y un comentario, y `db_connect_test.php` pasa). Los otros tres hallazgos están aceptados como deuda de código de terceros hasta que se decida reemplazar PEAR.

### `debug_backtrace` con parámetro por referencia
- **Qué es:** PHPCompatibility advierte (`NeedsInspection`) de un uso de `debug_backtrace` con parámetro por referencia en `superfecta_base.php:1250`, `superfecta/agi/phpagi.php:1779` y `framework/amp_conf/agi-bin/phpagi.php:1782`.
- **Impacto:** MEDIUM por el aviso, pero sin riesgo real.
- **Estado:** verificado como falso positivo heurístico. La lectura de los tres sitios (2026-11-15) confirmó que ningún parámetro se modifica (`$levelname` y `$level_name` son variables distintas y no hay `&`); la copia de phpagi del framework ya documenta el patrón. Se acepta sin cambios.

### Nombres reservados `__*`
- **Qué es:** ocho funciones con nombres que empiezan por `__` (reservados por PHP): `directory.lib.php` (4), `page.agi` (2) y `core/install.php` (2).
- **Impacto:** LOW. Es un asunto de estilo; funcionan.
- **Estado:** pendiente. Se renombrarán al tocar cada archivo por otro motivo.

### `curl_close()` obsoleto en el árbol `build/5.0`
- **Qué es:** `build/5.0/files/rqlite.php` usa `curl_close()`, obsoleto en PHP 8.5.
- **Impacto:** LOW. El árbol es heredado y está fuera del proceso de compilación activo.
- **Estado:** no aplica. No se corrige salvo que se reactive ese árbol.

### Falsos positivos descartados
Tres búsquedas por patrón sugerían problemas que no existen. Se documentan para no repetir el análisis:
- **29 usos de `each(`:** todos son `.each(` de jQuery en JavaScript embebido en PHP.
- **27 usos de `mysql_*`:** son nombres de columnas y comentarios; no hay llamadas a la extensión `mysql` eliminada.
- **`strftime`:** no tiene uso vivo; `cdr/page.cdr.php:1143` define un shim propio.

Estado de los tres: resuelto sin deuda.

---

## 2. Compatibilidad con Asterisk 24 y plataforma

### Clasificación de `Macro()` y `chan_sip`
- **Qué es:** las búsquedas de `ext_macro` (318 usos), `chan_sip` (98) y `Macro(` (50) se clasificaron una por una.
- **Resultado:** la emisión de dialplan es solo Gosub (verificado) y todo el camino de `chan_sip` está detrás de la compuerta `core_chan_sip_available()`.
- **Estado:** resuelto. El detalle está en [ASTERISK24_COMPATIBILITY.md](ASTERISK24_COMPATIBILITY.md).

### Código muerto del generador de dialplan
- **Qué es:** clases sin llamadores confirmados: `ext_deadagi` (`extensions.class.php:1402-1404`), `ext_mysql_*` (:1614-1696), el emisor `MeetMeAdmin` (:1273), `ext_sipremoveheader` (:877-879) y los ayudantes `SIPAddHeader` de phpagi (:810-818).
- **Impacto:** LOW. Es código que no se ejecuta, pero genera confusión y superficie de mantenimiento.
- **Estado:** corregido en parte. Se eliminaron 8 clases muertas (111 líneas; cero llamadores comprobados por búsqueda y emisión del motor idéntica byte por byte, `ba9b830f`). Se conservó `exec_sipaddheader` de phpagi porque tenía llamadores vivos; ese uso se migró después (véase «Cabeceras SIP con la API de `chan_sip`» en la sección de seguridad).

### `ConfApp=MeetMe` en `cbmysql.conf`
- **Qué es:** `framework/amp_conf/astetc/cbmysql.conf:11-12` fija `ConfApp=MeetMe`. Si ese archivo se cargara en Asterisk 24, ConfBridge pediría MeetMe, que ya no existe.
- **Impacto:** MEDIUM por el riesgo teórico.
- **Estado:** cerrado (2026-11-19, VM con Asterisk 24.0.0). El archivo es inerte: ningún módulo de Asterisk lo lee (`app_meetme` no existe) y el módulo de conferencias de Tlania reserva sobre ConfBridge; «cbmysql» ahí es solo un nombre de columna.

### DAHDI en AlmaLinux 10
- **Qué es:** `dahdiconfig` (y los sondeos `exec()` de `sangoma.module:134-136`) dependían de DAHDI, cuyo código del kernel y de espacio de usuario no estaba probado en AlmaLinux 10. EPEL 10 no empaqueta `dahdi` ni `libpri`, y la última versión oficial del proyecto original (3.4.0, junio de 2024) no compila contra kernels modernos.
- **Impacto:** HIGH para quien use tarjetas de telefonía DAHDI; irrelevante sin ese hardware.
- **Estado:** mitigado, con una parte pendiente.
  - Se incluyó el paquete de parches `patches/dahdi-3.4.0-modern-kernels/`: una serie de 7 u 8 parches que compila `dahdi-linux` 3.4.0 contra el kernel 7.3.4 con gcc 16 (salida 0, 33 módulos `.ko`). El blob `vpmadt032` queda como opción manual (por IBT) y `opvxa1200` usa `ccflags-y`.
  - La compilación contra EL10 está verificada: `kernel-devel 6.12.0-264.16.1`, serie de 8 parches, salida 0, 33 `.ko`, con la prueba reproducible `dahdi_el10_build_test.sh` (ALL PASS). El parche 7200 (envoltura de `from_timer` para EL10) está incluido.
  - Ejecución sin tarjeta verificada (2026-11-19) en la VM AlmaLinux 10.3 (kernel 6.12.0-264.16.1): los 33 `.ko` compilan contra ese kernel, `dahdi.ko` 3.4.0 carga (major 196, `/dev/dahdi`), `dahdi_dynamic` y `dahdi_dynamic_loc` crean dos spans de 24 canales, `dahdi_cfg` configura 48 canales, `dahdi_scan` los lista (`active=yes`, `alarms=OK`), la página `dahdi` de la GUI los muestra y la descarga de los módulos es limpia: 0 oops, 0 avisos del kernel y 0 AVC de SELinux. La prueba encontró un defecto de la GUI con spans nuevos, corregido en `2.12.0-17`.
  - **Pendiente:** decidir si el hardware se conserva o se descarta, empaquetar `dahdi-tools` en RPM y probar los drivers de tarjetas con hardware real.

### Lectura de `/proc` de phpsysinfo en kernels EL10
- **Qué es:** `dashboard/phpsysinfo/class.Linux.inc.php` interpreta `/proc`, y los formatos de los kernels EL10 podrían no coincidir con lo esperado.
- **Impacto:** MEDIUM. El panel podría mostrar datos erróneos.
- **Estado:** cerrado (2026-11-19, AlmaLinux 10 con kernel EL10). La carga, la CPU (0 % en reposo y 100 % con 2 núcleos ocupados), la memoria, el swap, los discos y la red coinciden con `/proc`, `free` y `df`. Se corrigió que las tasas de red quedaban en 0 con refrescos de 10 s o más (tlaniaPBX 2.12.0-14, `framework/tests/dashboard_netrate_test.php`).

### `res_digium_phone` para Asterisk 24
- **Qué es:** el módulo `digium_phones` depende de `res_digium_phone`; no estaba claro que existiera para Asterisk 24.
- **Impacto:** MEDIUM. Sin ese módulo de Asterisk, `digium_phones` no sirve.
- **Estado:** cerrado (2026-11-19). Sangoma publica `res_digium_phone` (DPMA 3.6.13) para Asterisk 24 x86_64 en downloads.digium.com. El módulo `digium_phones` viene en el RPM pero se instala a mano (véase «`install_amp` no instalaba 18 de los 78 módulos») y el laboratorio no tiene teléfonos Digium de la serie D, por lo que no hay prueba funcional.

---

## 3. Seguridad

Los detalles de vector, CWE y corrección de cada hallazgo están en [SECURITY_AUDIT.md](SECURITY_AUDIT.md). Aquí se resume el estado de la deuda. Las líneas de código citadas corresponden al momento de la auditoría.

### Inyección de comandos con el caller-ID en `fax`
- **Qué es:** `fax/functions.inc.php:397,399` pasaba el caller-ID del llamante entrante a `System(fax2mail…)` quitando solo la comilla simple; `$()` y las comillas invertidas sobrevivían.
- **Impacto:** CRITICAL. Cualquier llamante podía ejecutar comandos como `asterisk` sin autenticarse.
- **Estado:** corregido en `69a7dd01` y validado en vivo (2026-11-19): con un fax real (SendFAX → ReceiveFAX) y caller-ID `x$(touch …)y` y `` `touch …` `` se ejecutó `fax2mail.php`, se envió el correo y no se ejecutó nada (`tests/real-server/fax_td17.sh`, 8/8). `install_amp` ya instala el módulo `fax`.

### Traversal de rutas y comandos de shell en `music`
- **Qué es:** `music/page.music.php:127,249-318` usaba el nombre del archivo subido como ruta de destino y dentro de comandos de `sox`, `lame` y `rm`.
- **Impacto:** HIGH.
- **Estado:** corregido en `5d351d25` con una lista blanca, `escapeshellarg` en seis sitios y `@unlink`; la prueba pasa con 30 aserciones.

### `motif` emitía una tecnología eliminada
- **Qué es:** `chan_motif` se eliminó en Asterisk 21 y el módulo seguía emitiendo `Motif/` sin comprobarlo; además deserializaba datos con `unserialize` en 7 sitios.
- **Impacto:** HIGH.
- **Estado:** corregido en `b812542a`: compuerta con `mod_loaded` y aviso al administrador; 9 `unserialize` con `allowed_classes=false`; la prueba pasa con 27 aserciones.

### SQL interpolado y secreto AMI reflejado en `manager`
- **Qué es:** `manager/functions.inc.php:80,235` y `page.manager.php:95` interpolaban valores en SQL y reflejaban el secreto AMI en el HTML.
- **Impacto:** HIGH.
- **Estado:** corregido en `ab85dbe0` con placeholders `?` en obtener y borrar, y `manager_html_escape()`; la prueba pasa con 23 aserciones.

### Escape de `deny` y `permit` en `manager`
- **Qué es:** los campos `deny` y `permit` de `manager/page.manager.php` se reflejaban sin escapar (solo alcanzable por un administrador).
- **Impacto:** LOW.
- **Estado:** corregido en `e4e4af34`; la prueba renderiza la página real con una fila hostil. Pendiente de validación en ejecución real.

### Encadenamiento de acciones AMI en `asterisk-cli`
- **Qué es:** `asterisk-cli/functions.inc.php:10` enviaba un POST sin tratar a la acción AMI `Command`, y los saltos de línea permitían encadenar acciones adicionales.
- **Impacto:** HIGH.
- **Estado:** corregido en `ab85dbe0` con `cli_sanitize_command()`, que quita CR y LF, y se eliminó código muerto.

### Inyección de comandos en `dictate`, `callback` y `timeconditions`
- **Qué es:** `${DICTEMAIL}` y `${NAME}` (`dictate/functions.inc.php:70`), `${CALL}` y `${DESTINATION}` (`callback/functions.inc.php:134`) y `${CALLERID(number)}` (`timeconditions/functions.inc.php:200`) se usaban dentro de `System()`.
- **Impacto:** HIGH.
- **Estado:** corregido en `89b33670` con ayudantes de lista blanca y `FILTER()` en el dialplan, almacenamiento saneado y el tiempo de espera de `callback` convertido a entero.

### Más candidatos de shell en `dictate` y `recordings`
- **Qué es:** `${DICTFILE}` y `${DICTFMT}` (`dictate`) y `${RECFILE}` (`recordings`) también llegaban a comandos de shell, y una protección contra `..` estaba inactiva.
- **Impacto:** MEDIUM.
- **Estado:** corregido en `4bce9bbb` con ayudantes, `FILTER()` y lista blanca de almacenamiento; la protección inactiva se reemplazó; la prueba pasa con 32 aserciones. Pendiente de validación en ejecución real.

### Acentos eliminados en el correo de fax
- **Qué es:** la lista blanca de `FILTER()` es ASCII, por lo que los acentos desaparecen del nombre que se muestra en el correo de fax (`Mara Prez`).
- **Impacto:** LOW (documentación).
- **Estado:** aceptado y documentado.

### `MeetMe(` emitible sin la aplicación cargada
- **Qué es:** `conferences/functions.inc.php:237` podía emitir `MeetMe(` si `ASTCONFAPP=app_meetme` sin que la aplicación estuviera cargada.
- **Impacto:** MEDIUM.
- **Estado:** corregido en `b812542a`: `conferences_effective_confapp()` cambia a ConfBridge con un aviso único. Falta confirmar la convergencia con `paging` en el laboratorio.

### Inyección en el dialplan desde `writequeuelog`
- **Qué es:** `writequeuelog/functions.inc.php:15-17` usaba filas de la base de datos sin sanear en los argumentos de `QueueLog()`.
- **Impacto:** MEDIUM.
- **Estado:** corregido en `b812542a` con `writequeuelog_sanitize_dialplan_arg()`. La corrección inicial borraba también `${UNIQUEID}` y `${QUEUENUM}`; se ajustó en `4ca00aac` para conservar las referencias simples.

### Cabeceras SIP con la API de `chan_sip`
- **Qué es:** `exec_sipaddheader` y `set_alertinfo` (API de `chan_sip`) tenían llamadores vivos en `dialparties.agi:118,111`, `directory.agi:135` y las dos copias de phpagi. En Asterisk 24 sin `chan_sip` no hacen nada.
- **Impacto:** MEDIUM. El `Alert-Info` de los grupos de timbrado no se enviaba.
- **Estado:** corregido en `dbb995ab` (migración a `HASH(__SIPHEADERS)` y `func-apply-sipheaders`) y validado en vivo (2026-11-19): el `Alert-Info` del grupo de timbrado aparece en el INVITE real a cada miembro y se hereda por los canales Local FMPR/FMGL (grupo 7911, sígueme 7905, 7903).

### Contextos `-custom` no definidos
- **Qué es:** `extensions.class.php` agrega `include => <contexto>-custom` a todos los contextos generados (un gancho heredado de FreePBX para `extensions_custom.conf`), y Asterisk avisa en cada recarga por cada `-custom` que no esté definido; así ocurre, por ejemplo, con `func-apply-sipheaders-custom`.
- **Impacto:** LOW/MEDIUM por el ruido en el registro.
- **Estado:** aceptado en su momento (definirlos vacíos en `extensions_additional.conf` chocaría con los que defina el administrador). Después se resolvió en la versión `2.12.0-20`: el generador crea un encabezado vacío para todo contexto incluido que nadie define y las recargas dejaron de avisar.

---

## 4. Defectos funcionales del tránsito de llamadas

Todos los defectos de esta sección se corrigieron con pruebas de regresión que fallaban antes y pasan después.

### `ivr`: los cambios de destino nunca se aplicaban
- **Qué es:** `ivr/functions.inc.php:812` ejecutaba `UPDATE ivr_entires` (errata en el nombre de la tabla).
- **Impacto:** HIGH.
- **Estado:** corregido en `4ae26a43`.

### `queues`: error fatal con PHP 8 en el cron aleatorio
- **Qué es:** `queues/functions.inc/cron.php:67` llamaba a `in_array` con los argumentos invertidos, lo que producía un `TypeError` fatal en `retrieve_conf` con `cron_random`. La primera corrección (`8687b080`) dejó roto el horario `custom` y el caso `hourly` reiniciaba la variable `$cron`.
- **Impacto:** HIGH.
- **Estado:** corregido en `4e593052`, `32d5a185` y `17c76b99`; cubierto por `framework/tests/queues_cron_test.php` y verificado en ejecución real (crontab `38 21 25 3 * ... --id=800`).

### `findmefollow`: `GotoIf` mal formado
- **Qué es:** `findmefollow/functions.inc.php:170` tenía una etiqueta de `GotoIf` mal formada que pisaba `__ALERT_INFO` en las llamadas con alerta.
- **Impacto:** HIGH.
- **Estado:** corregido en `ba6a712c`.

### `paging`: `SPAGE` omitía los dispositivos PJSIP
- **Qué es:** `paging/agi-bin/page.agi:152` saltaba todos los dispositivos PJSIP, de modo que el paging con escucha o susurro no funcionaba en Asterisk 24. La primera corrección usaba `PJSIP_ENDPOINT(name)` sin campo, que devuelve vacío.
- **Impacto:** MEDIUM.
- **Estado:** corregido en `0e578271` y `9fd31238` (`PJSIP_ENDPOINT(name,aors)`); la validación en el laboratorio sigue pendiente.

### `findmefollow`: hints de activación sin tecnología PJSIP
- **Qué es:** `findmefollow/functions.inc.php:69` no generaba el hint de activación para PJSIP, por lo que no había BLF en instalaciones solo PJSIP.
- **Impacto:** MEDIUM.
- **Estado:** corregido en `ba6a712c`.

### `queues`: escapes de coma descartados
- **Qué es:** `queues/queue_conf.php:173,191` descartaba el escape de coma, lo que corría los argumentos posicionales.
- **Impacto:** MEDIUM.
- **Estado:** corregido en `4e593052`.

### `voicemail`: condición duplicada y `switch` muerto
- **Qué es:** `voicemail/functions.inc.php:859,990-1027` tenía una condición duplicada de IMAP y un `switch` muerto de 35 líneas.
- **Impacto:** LOW.
- **Estado:** corregido en `d644c3a7`.

### `ringgroups` y `findmefollow`: claves de configuración sin `isset`
- **Qué es:** `ringgroups/functions.inc.php:437` y `findmefollow:568` leían claves sin comprobarlas, lo que generaba ruido E_ALL.
- **Impacto:** LOW.
- **Estado:** corregido en `47dd2a86`; la compuerta E_ALL termina con salida 0.

### `queues`: escape de `;` descartado en `QREGEX`
- **Qué es:** `queues/dialplan.php:101` descartaba el escape de punto y coma.
- **Impacto:** LOW.
- **Estado:** corregido en `4e593052`.

### Errata en `ext_meetme`
- **Qué es:** `extensions.class.php:1296` usaba `$stra[$i]` por error al podar opciones de ConfBridge.
- **Impacto:** LOW.
- **Estado:** corregido en `f39fb88b`; el defecto se reprodujo y quedó fijado por una prueba.

### SQL interpolado en `ivr`, `findmefollow`, `paging` y `queues`
- **Qué es:** `ivr_get_details()` y otros sitios de `ivr`, `findmefollow` y `paging` interpolaban valores en SQL; además, `queue_conf` usaba una interfaz que se documentó como segura por construcción.
- **Impacto:** MEDIUM (alcanzable por administradores).
- **Estado:** corregido en `4ae26a43`, `4edb2c0c`, `4f80a680` y `90042856` (placeholders `?` y validación de errores). La prueba `callpath_fixes_test` creció hasta 78 aserciones.

### `escapeSimple` pendiente en `paging` y `findmefollow`
- **Qué es:** `paging_get_devs()` (:735) y `findmefollow_get()` usaban `escapeSimple` (válido) en lugar de placeholders. Además, el UPDATE de `findmefollow_get` interpolaba `grptime`, `pre_ring` y `needsconf` sin escapar, valores derivados de ASTDB.
- **Impacto:** LOW, con un caso de riesgo real en el UPDATE.
- **Estado:** corregido en `13fd79b3`: los 5 campos usan parámetros; la suite pasa con 82 aserciones.

---

## 5. Módulos de nivel 3 y de riesgo medio

### `asternicivr`: pantalla en blanco en PHP 8
- **Qué es:** `asternicivr/page.asternic.php:4` llamaba a una función inexistente (heredado del proyecto original, commit `b97c524a`).
- **Impacto:** HIGH.
- **Estado:** corregido en `be45a416` (aviso al administrador y retorno).

### `customerdb` e `inventorydb`: firma obsoleta de `drawListMenu`
- **Qué es:** `customerdb:117` e `inventorydb:128` usaban la firma antigua de `drawListMenu`, por lo que la navegación y el alta no funcionaban. Además interpolaban `$_REQUEST` en SQL y usaban `extract($_REQUEST)`.
- **Impacto:** HIGH.
- **Estado:** corregido en `c0443a2b`; el escape de salida se completó en `ab17916b`.

### `phpagiconf`: borraba las credenciales AMI
- **Qué es:** al guardar sin el campo `asmanager`, el módulo borraba las credenciales AMI de `phpagi.conf`.
- **Impacto:** HIGH.
- **Estado:** corregido en `be45a416` y `b9bf2577`.

### `tts`: `switch` sin `break`
- **Qué es:** `tts/agi-bin/tlania-tts.agi:166` ejecutaba hasta 5 comandos por síntesis por un `switch` sin `break` (el caso de `piper` resultó ser un falso positivo). El motor `custom` pasaba `{TEXT}` sin tratar al shell.
- **Impacto:** HIGH.
- **Estado:** corregido en `96e5433e` y `955327f8`.

### `superfecta`: `shell_exec` con un CNAM remoto
- **Qué es:** `superfecta/sources/source-Send_to_YAC.module:35` pasaba un CNAM remoto a `shell_exec`.
- **Impacto:** HIGH.
- **Estado:** corregido en `da332fed`.

### `backup`: ejecución remota de código al restaurar
- **Qué es:** `backup/bin/restore.php` ejecutaba hooks incluidos en el tarball restaurado y aceptaba elementos inyectables. Una corrección intermedia dejó un citado doble incorrecto en los comandos remotos.
- **Impacto:** HIGH.
- **Estado:** corregido en `914d584a` (los hooks requieren `--allow-restore-hooks`) y `0160ff19` (citado de los comandos remotos).

### `superfecta`: orden, citado y SQL
- **Qué es:** el orden de las fuentes deshabilitadas no se respetaba, había sitios de comandos sin citado correcto y SQL sin parametrizar.
- **Impacto:** MEDIUM.
- **Estado:** corregido en `da332fed`.

### `backup`: divisiones, familia de sitios de comandos y `unserialize`
- **Qué es:** `DivisionByZero` en PHP 8, comandos sin citado correcto y `unserialize` sin restricción de clases.
- **Impacto:** MEDIUM.
- **Estado:** corregido en `914d584a` (el objeto de `--opts` se conserva intacto porque es necesario).

### `tts`: texto que corrompía la configuración
- **Qué es:** el texto del TTS corrompía los archivos de configuración generados y la clave `description` chocaba con `tts_description`.
- **Impacto:** MEDIUM.
- **Estado:** corregido en `96e5433e`.

### `cidlookup` y `digium_phones`: SQL e inyección de directivas
- **Qué es:** `cidlookup` tenía SQL sin parametrizar y `digium_phones` permitía inyectar directivas en la configuración de `res_digium_phone`.
- **Impacto:** MEDIUM.
- **Estado:** corregido en `96e5433e`; los caracteres `#` y `;` válidos de las contraseñas se restablecieron en `1e637e6c`.

### Defectos menores adyacentes
- **Qué es:** defectos reportados por quienes hicieron las correcciones anteriores y diferidos para mantener los cambios acotados: citado en `backup` (`tar zxOf`, borrado del directorio temporal y `scp`), clave de `tts_check_destinations`, `cidlookup_did_list`, bloques muertos de `superfecta`, expresión regular de `printextensions`, `echo` de `featurecodeadmin`, `isset` de `extensionsettings` y detalles menores de `fw_langpacks`.
- **Impacto:** LOW.
- **Estado:** corregido en `9bd1a107` (11 defectos reales; prueba `backlog_sec23_td54_test.php`).

---

## 6. Hallazgos de ejecución real y de empaquetado

### Hallazgos E_ALL en ejecución real
- **Qué es:** `customerdb:155`, `inventorydb:165`, `manager/functions.inc.php:233` y `superfecta/page.superfecta.php:222` producían avisos E_ALL solo visibles al navegar la interfaz: variable `$tabindex` sin definir (2), acceso a un índice nulo y `explode(null)` (7).
- **Por qué existe:** el barrido de inclusión no los detectaba porque dependen de la ejecución.
- **Impacto:** LOW/MEDIUM.
- **Estado:** corregido en `9bd1a107`.

### `install_amp` no instalaba 18 de los 78 módulos
- **Qué es:** `framework/install_amp` y `libtlaniapbx.install.php` instalaban 60 de los 78 módulos del RPM; los otros 18 no aparecían en ninguna parte.
- **Impacto:** MEDIUM (empaquetado).
- **Estado:** corregido (2026-11-19) en `d508a161`: se instalan 16 más (en instalaciones nuevas y, una sola vez, en actualizaciones, mediante `admin.pkg_modules_batch`); 12 `module.xml` declaran `<embedcategory>` (sin ella el inicio de sesión de Tlania respondía «no encontrado»). `motif` y `digium_phones` quedan como instalación manual (Asterisk 24 no trae `chan_motif` ni `res_xmpp`, y DPMA es un binario aparte). Se verificó en la VM: 76 módulos, 12 páginas dentro de Tlania y un módulo borrado no vuelve. `backup` en la primera instalación se corrigió en `fd40c239`. Al probarlo apareció `ea12e217`: con `umask 077`, `installed-config.md5` quedaba con modo 0600 y cada `install_amp` posterior fallaba.

### `retrieve_conf` fallaba tras desinstalar un módulo
- **Qué es:** `module_uninstall()` borraba la fila del módulo sin invalidar la lista cacheada (`module_xml` `mod_serialized`), a diferencia de `module_install()` y `_module_setenabled()`. Por eso `module_getinfo(false, MODULE_STATUS_ENABLED)` seguía devolviendo el módulo y `retrieve_conf` ejecutaba sus `*_check_extensions()` contra tablas ya borradas. Además, `die_tlaniapbx()` aplicaba `trim()` y `htmlspecialchars()` a los argumentos del backtrace, y un arreglo lanzaba `TypeError` en PHP 8, lo que ocultaba el error real.
- **Impacto:** MEDIUM.
- **Estado:** corregido; verificado en el laboratorio (desinstalar `queues` y ejecutar `retrieve_conf` termina con salida 0). Prueba: `framework/tests/module_uninstall_cache_test.php`.

---

## 7. Correcciones del instalador y del motor

Una revisión de pendientes del instalador y del motor (2026-11-18) comprobó contra el código que **107 elementos estaban corregidos**. Los commits que los resuelven son: `ca912bae`, `8ab9a01d`, `7e6a14ce`, `3d49eb66`, `4aa2c33f`, `4c94f5d5`, `8309fc83`, `5743699b`, `56189d78`, `1fd87225`, `0248e093`, `c6bf157c`, `cba30504`, `c357b110`, `561c1165`, `db2f66b8`, `2f920b0d`, `34ce0bac`, `32c27695`, `aa3a6e97`, `46a50b10`, `f01ba62f`, `908da47d`, `d124c07f`, `bc030a9b`, `cfc5df23` y `908e236d`. Los 43 restantes tienen evidencia de ruta y línea en el propio análisis. Además se corrigieron estos hallazgos adicionales:

### Hook de `dahdiconfig` no se ejecutaba como root
- **Qué es:** el hook `dahdiconfig/bin/tlaniapbx_engine_hook_dahdiconfig` solo se instalaba en `AMPBIN`, y el motor (que corre como root) solo carga hooks de `/usr/libexec/tlaniapbx`. El arranque y la parada de DAHDI se omitían sin aviso.
- **Impacto:** LOW.
- **Estado:** corregido. El RPM instala el hook con dueño root y modo 0755 en `%{_libexecdir}/tlaniapbx` (hoy lo hace `debian/tlaniapbx.install`). Como root, solo ejecuta `DAHDIEXEC` si el archivo y sus directorios pertenecen a root y nadie más puede escribirlos; solo entrega `/etc/dahdi/system.conf` (con `chown -h`) y no hace nada sin el módulo instalado. Prueba: `framework/tests/dahdiconfig_hook_test.sh`.

### `ConfbridgeUnmute()` no enviaba `Channel`
- **Qué es:** `framework/amp_conf/agi-bin/phpagi-asmanager.php` no enviaba el campo `Channel`, obligatorio en AMI.
- **Impacto:** LOW.
- **Estado:** corregido. La firma es `($conference, $channel)`, igual que `ConfbridgeMute()`. Prueba: `framework/tests/asmanager_confbridge_test.php`. Pendiente: la copia `superfecta/agi/phpagi-asmanager.php`, que no se tocó.

### Bucle infinito de preguntas en `install_amp`
- **Qué es:** con la entrada estándar agotada (`%post` del RPM o `--scripted`), un archivo con md5 distinto provocaba un bucle infinito de preguntas en `ask_overwrite`.
- **Impacto:** MEDIUM.
- **Estado:** corregido. Sin respuesta se conserva el archivo instalado con un WARNING (`--force-overwrite` lo reemplaza). Prueba: `framework/tests/install_root_reads_test.sh`.

### Fax sin rastro cuando AMI está caído
- **Qué es:** con AMI caído, `fax/functions.inc.php` suponía que `res_fax` y `ReceiveFAX` existían (`'assumed'`) sin dejar rastro.
- **Impacto:** LOW.
- **Estado:** corregido con un aviso NOTICE, una vez por ejecución, en el registro de TlaniaPBX. Prueba: `framework/tests/t16d_fixes_test.php`.

### Aspectos menores abiertos por decisión
No tienen defecto en ejecución real y se dejaron abiertos a propósito:
- Entradas obsoletas en `upgrades/2.11.0.md5`, que solo se consulta.
- `core/etc/sip.conf`, inerte sin `chan_sip`.
- No existe un generador de `pjsip_notify`; el archivo estático cubre `check-cfg` y `reboot`.
- La heurística de desenredado de `h` es teórica.
- `cdr/module.xml` no declara dependencia del framework, aunque viaja en el mismo RPM.
- `chmod u+x` no sigue los AGI enlazados, solo afecta las instalaciones con `--make-links`.

Otros dos pendientes del mismo análisis pertenecen a `docker/` y a `firstboot`, y se atienden allí.

---

## 8. Deuda estructural pendiente

### `core/functions.inc.php` es demasiado grande
- **Qué es:** el archivo tiene unas 9.4k líneas y concentra la lógica del núcleo y las compuertas de `chan_sip`.
- **Por qué existe:** es la estructura heredada del proyecto original.
- **Impacto:** MEDIUM. Es la mayor superficie de regresión del producto, aunque las compuertas están verificadas.
- **Estado:** pendiente, diferido por decisión (2026-11-17). No hay un defecto funcional asociado; se partirá solo con pruebas previas por área.

### Duplicación de phpagi y copias heredadas
- **Qué es:** phpagi existe en `framework/amp_conf/agi-bin` y en `superfecta/agi`, y hay copias heredadas (XML_Parser, XML_Unserializer, `rain.tpl` y `Net_Growl` en `superfecta`).
- **Impacto:** MEDIUM. Cada corrección debe aplicarse dos veces.
- **Estado:** pendiente de clasificar.

### Superficie de terceros de `superfecta`
- **Qué es:** `superfecta` incluye más de 300 fuentes de terceros.
- **Impacto:** MEDIUM. Es frágil aunque su código PHP está limpio.
- **Estado:** pendiente de clasificar.

### Extensiones heredadas de PEAR al estilo PHP 4
- **Qué es:** el framework conserva extensiones de PEAR al estilo PHP 4 que ya tienen shims delegantes.
- **Impacto:** LOW. Se verificó que no hay riesgo vivo.
- **Estado:** aceptado.
