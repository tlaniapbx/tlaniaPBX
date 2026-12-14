# SECURITY_AUDIT — hallazgos OWASP/CWE y medidas correctivas

Método: auditoría de los 82 árboles del repositorio (primero una pasada de clasificación y después una auditoría profunda de los 61 árboles restantes; algunos árboles solo se revisaron por búsqueda de patrones, ver más abajo), seguida de una revisión de las propias correcciones. Estados: pendiente / en corrección / corregido, pendiente de validación / verificado / aceptado (justificado).

Cada hallazgo se identifica por su descripción; los commits que lo corrigen se indican entre paréntesis.

## Contexto de privilegios

Todo el código web corre como `asterisk` (PHP-FPM), no como root: estas inyecciones comprometen la cuenta `asterisk` y el flujo de llamadas, no root directamente. Los vectores con entrada del **llamante entrante** (sin autenticación) se clasifican CRITICAL.

## Principios de corrección

- Preservar la funcionalidad legítima (caller-ID visible, correo de fax, nombres de música en espera).
- Sanear mediante una lista blanca en el punto donde la entrada llega al contexto peligroso (shell, dialplan, SQL o HTML).
- No hacer refactorizaciones cosméticas.
- Ninguna corrección se da por buena sin una prueba de regresión en `framework/tests/` y sin que pasen `php -l`, PHPCompatibility y el arnés completo.

## Hallazgos de la auditoría profunda

| Hallazgo | Sev | CWE | Ubicación | Vector | Estado |
|---|---|---|---|---|---|
| Inyección de comandos con el caller-ID en el fax | **CRITICAL** | CWE-78 | `fax/functions.inc.php` | El caller-ID del llamante entrante (controlado por el atacante, sin autenticación) se inyecta en `System(fax2mail.php … --callerid '${STRREPLACE(CALLERID(all),…)}')`; solo se quita `'`, de modo que `$(…)`, las comillas invertidas y `$IFS` sobreviven en el contexto de shell con comillas dobles | corregido `69a7dd01` |
| Traversal de rutas y comandos de shell en la carga de música en espera | HIGH | CWE-78 + CWE-22 | `music/page.music.php:127,249-318` | El nombre del archivo subido determina la ruta de destino (traversal) y se usa dentro de cadenas de `exec(sox/mpg123/lame …)` y `exec("rm -rf \"…\"")` | corregido, pendiente de validación en tiempo de ejecución (`5d351d25`) |
| `motif` emite una tecnología eliminada y deserializa datos sin restricción | HIGH | funcional + CWE-502 | `motif/` | `chan_motif` se eliminó en Asterisk 21 y el módulo emite `Motif/…` sin compuerta (`page.motif.php:59`); hay `unserialize` de configuraciones en 7 sitios (9 corregidos en total) | corregido, pendiente de validación en tiempo de ejecución (`b812542a`) |
| SQL interpolado y secreto AMI reflejado en el módulo `manager` | HIGH | CWE-89 + CWE-359 | `manager/functions.inc.php` y `page.manager.php:95` | SQL interpolado (`WHERE name = '$p_name'`); el secreto AMI se refleja en `<option value="name/secret">` | corregido, pendiente de validación en tiempo de ejecución (`ab85dbe0`) |
| Encadenamiento de acciones AMI desde `asterisk-cli` | HIGH | CWE-78 (AMI) | `asterisk-cli/functions.inc.php` | `$_POST['txtCommand']` llega sin tratar a la acción AMI `Command`; los saltos de línea encadenan acciones AMI adicionales | corregido, pendiente de validación en tiempo de ejecución (`ab85dbe0`) |
| Inyección de comandos en `dictate` | HIGH | CWE-78 | `dictate/functions.inc.php` | `${DICTEMAIL}` (dato del usuario) y `${NAME}` dentro de `System(audio-email.pl …)` | corregido, pendiente de validación en tiempo de ejecución (`89b33670`) |
| Inyección de comandos en `callback` | HIGH | CWE-78 | `callback/functions.inc.php:134` | `${CALL}` y `${DESTINATION}` dentro de `System(callback … &)` | corregido, pendiente de validación en tiempo de ejecución (`89b33670`) |
| Inyección de comandos en `timeconditions` | HIGH | CWE-78 | `timeconditions/functions.inc.php` | `${CALLERID(number)}` dentro de `System(schedtc.php …)` | corregido, pendiente de validación en tiempo de ejecución (`89b33670`) |
| `MeetMe(` emitible sin la aplicación cargada | MEDIUM | funcional | `conferences/functions.inc.php:237` | `ext_meetme` emite `MeetMe(` si `ASTCONFAPP=app_meetme`; la conmutación automática de `retrieve_conf` (:646-663) depende de que AMI esté disponible | corregido, pendiente de validación en tiempo de ejecución (`b812542a`) |
| Inyección en el dialplan desde `writequeuelog` | MEDIUM | CWE-94 (dialplan) | `writequeuelog/functions.inc.php:15-17` | Valores de filas de la base de datos sin sanear en los argumentos de `QueueLog()` (inyección de comas y paréntesis en el dialplan) | corregido, pendiente de validación en tiempo de ejecución (`b812542a`) |

### Hallazgos detectados durante la corrección

| Hallazgo | Sev | CWE | Ubicación | Vector | Estado |
|---|---|---|---|---|---|
| Campos `deny`/`permit` sin escapar en `manager` | LOW (solo administrador) | CWE-79 | `manager/page.manager.php` | Los campos `deny` y `permit` se reflejan sin escapar en `value=""` (la primera corrección se limitó al secreto y al nombre) | corregido, pendiente de validación en tiempo de ejecución; una prueba renderiza la página real con una fila hostil |
| Candidatos adicionales a inyección de shell en `dictate` y `recordings` | MEDIUM | CWE-78 | `dictate/` y `recordings/` | `${DICTFILE}` (DTMF del llamante), `${DICTFMT}` (ASTDB mediante POST) y `${RECFILE}` (base de datos, con una protección inefectiva) | corregido, pendiente de validación en tiempo de ejecución: funciones de lista blanca, `FILTER()` y almacenamiento saneado; la protección inefectiva `str_replace('..')` se reemplazó |
| Acentos eliminados en el correo de fax | documentación | — | `fax/` | La lista blanca de `FILTER()` es ASCII, por lo que los acentos desaparecen del nombre en el correo de fax (`Mara Prez`); el uso es válido y la limitación está documentada | aceptado y documentado |
| SQL interpolado en `ivr_get_details()` y funciones relacionadas | MEDIUM (alcanzable por administrador) | CWE-89 | `ivr/functions.inc.php:346` y las funciones de uso y de verificación de destinos | `ivr_get_details()` interpolaba `$id` sin escapar desde `$_REQUEST['extdisplay']`; lo mismo ocurría en `ivr_recordings_usage` e `ivr_check_destinations` | corregido con placeholders `?` mediante `$db->getAll`, igual que `ivr_save_details` |
| Otros sitios con SQL interpolado en `ivr`, `findmefollow` y `paging` | LOW/MEDIUM (alcanzable por administrador) | CWE-89 | `ivr/functions.inc.php`, la familia `findmefollow_change_destination` y `paging/functions.inc.php` | Sitios de interpolación SQL vecinos a los anteriores | corregido con placeholders `?` y validación de errores en todos los sitios; prueba con 78 aserciones. Quedaban `paging_get_devs()` y `findmefollow_get()` con `escapeSimple` (válido), que después también se migraron a placeholders |
| Cabeceras SIP con la API de `chan_sip` en el AGI de enrutamiento | MEDIUM (funcional en Asterisk 24) | — | `framework/amp_conf/agi-bin/phpagi.php`, `dialparties.agi:118,111` y `directory/agi-bin/directory.agi:135` | `exec_sipaddheader()` (API de `chan_sip`) tenía llamadores vivos mediante `set_alertinfo()`; en Asterisk 24 sin `chan_sip` no hace nada o falla | corregido con `set_sipheader()` sobre `HASH(__SIPHEADERS)` y `func-apply-sipheaders` |

## Auditoría de los 82 árboles

Los 82 árboles quedaron auditados. Los árboles restantes de la auditoría salieron sin vectores nuevos: `accountcodepreserve`, `announcement`, `asteriskinfo`, `asternicivr`\*, `blacklist`, `bosssecretary`, `bulkdids`, `bulkextensions`, `callforward`, `callrecording`, `callwaiting`, `customappsreg`, `customcontexts`, `customerdb`\*, `daynight`, `dialplaninjection`, `disa`, `donotdisturb`, `dundicheck`, `dynroute`, `extensionsettings`\*, `featurecodeadmin`\*, `findmefollow`, `fw_langpacks`\*, `hotelwakeup`, `iaxsettings`, `infoservices`, `inventorydb`\*, `languages`, `managersettings`, `miscapps`, `miscdests`, `phonebook`, `phpagiconf`\*, `phpinfo`, `pinsets`, `printextensions`\*, `queuemetrics`, `restart`, `ringgroups`, `setcid`, `trunkbalance`, `vmblast`, `weakpasswords`, `build/` y `tgzassets/`. Los árboles marcados con \* salieron limpios en la búsqueda de patrones; su lectura profunda sigue pendiente.

| Hallazgo | Sev | CWE | Ubicación | Vector | Estado |
|---|---|---|---|---|---|
| SQL interpolado y `extract($_REQUEST)` en `customerdb` e `inventorydb` | MEDIUM (administrador) | CWE-89 + CWE-627 | `customerdb/` e `inventorydb/` | CRUD completo que interpola `$_REQUEST`; uso de `extract($_REQUEST)` | corregido `c0443a2b` |
| `phpagiconf` borraba las credenciales AMI | HIGH funcional | — | `phpagiconf/` | Al guardar sin el campo `asmanager` se borraban las credenciales AMI de `phagi.conf`; además había SQL interpolado | corregido `be45a416` (campos restaurados, se conserva el valor guardado y se usan placeholders) |
| SQL crudo e inclusión dinámica en `superfecta` | MEDIUM (administrador) | CWE-89 + inclusión dinámica | `superfecta/includes/ajax.inc.php`, `getConfig` y procesadores | SQL crudo y `require`/`new $_REQUEST['source']` | corregido `da332fed` |
| Ejecución remota de código al restaurar un respaldo | **HIGH (RCE)** | CWE-78 + CWE-502 | `backup/bin/restore.php:47,340,71-74` | Hooks ejecutables dentro del tarball restaurado y `--items` inyectables | corregido `914d584a` (los hooks requieren `--allow-restore-hooks`; hay validación y `escapeshellarg`) |
| Ejecución sin escapar y texto que corrompía la configuración en `tts` | MEDIUM | CWE-78 + dialplan | `tts/agi-bin/tlania-tts.agi` y `functions.inc.php` | `exec` sin escapar; el texto corrompía `extensions_additional.conf` | corregido `96e5433e` |
| SQL crudo e inyección de directivas en `cidlookup` y `digium_phones` | MEDIUM | CWE-89 + inyección de configuración | `cidlookup/` y `digium_phones/conf/` | SQL crudo; los nombres inyectan directivas de `res_digium_phone` | corregido `96e5433e` |
| Defectos menores adyacentes reportados durante las correcciones | LOW | varios | `backup` (`tar zxOf`, borrado del directorio temporal y `scp` sin comillas), clave de `tts_check_destinations`, `cidlookup_did_list`, bloques muertos de `superfecta`, expresión regular de `printextensions`, `echo` de `featurecodeadmin`, `isset` de `extensionsettings` y detalles de `fw_langpacks` | Sitios vecinos a los hallazgos principales, que se habían aplazado para mantener acotados los cambios | corregido `9bd1a107` (11 defectos reales; prueba `backlog_sec23_td54_test.php`) |
| Directorio `/etc` con el propietario del archivo | HIGH | CWE-732 (permisos incorrectos sobre un recurso crítico) | `paloSantoConfig.class.php` del framework | `paloConfig::escribir_configuracion()` restauraba el DIRECTORIO con el dueño del ARCHIVO. El `%post` del framework (`search_ami_admin_pwd`, que reescribe `/etc/amportal.conf`, propiedad de `asterisk`) dejaba `/etc` como `asterisk:asterisk`, de modo que ese usuario podía reemplazar `passwd` o `sudoers` y escalar a root | corregido en `framework 2da1e27` (release 26): la clase guarda y restaura el dueño y el grupo propios del directorio; prueba `framework/tests/paloconfig_dir_owner_test.php` (fallaba 3 veces antes). Es un defecto heredado de Tlania |

## Defectos introducidos por las correcciones

La revisión del diff de las correcciones (`bca33d33..HEAD`, 54 archivos) contra el código encontró defectos **introducidos por las propias correcciones**. Cada uno se verificó en el código, la mayoría en ejecución real sobre Asterisk 24.0.0, y se corrigió con una prueba de regresión.

| Defecto | Severidad | Ubicación | Descripción | Corrección |
|---|---|---|---|---|
| Comando remoto mal citado en la restauración de `backup` | HIGH (CWE-78) | `backup/functions.inc/restore.php` | La corrección cambió `escapeshellcmd()` por `escapeshellarg()` **dentro** de comillas dobles locales: `list_dir&path=x$(cmd)` ejecutaba `cmd` como asterisk | `0160ff19`: `backup_ssh_command()`, con el comando remoto citado dos veces |
| Citado insuficiente de comandos por ssh en `backup` | MEDIUM (CWE-78) | `backup/functions.inc/class.backup.php`, `bin/restore.php` y `page.backup_restore.php` | Los comandos mkdir, ls y rm por ssh se citaban solo para el shell local (ssh vuelve a interpretar el comando en el remoto); los nombres del archivo y del manifiesto no se citaban en tar | `0160ff19` |
| `writequeuelog` dejaba valores por defecto vacíos | HIGH funcional | `writequeuelog/functions.inc.php` | El saneamiento borraba todo `${...}`: los valores por defecto `${UNIQUEID}` y `${QUEUENUM}` quedaban vacíos y el módulo dejaba de funcionar | `4ca00aac`: se conservan las referencias simples; las funciones y expresiones se neutralizan |
| `FILTER()` de `recordings` quitaba caracteres válidos | HIGH funcional | `recordings/functions.inc.php` | `FILTER(A-Za-z0-9 ._-)` quitaba `/` y `-` (la regrabación no borraba el audio anterior) y los nombres con acentos no se podían guardar | `77887170` |
| El mismo defecto del `-` final en `dictate` y `fax` | MEDIUM funcional | `dictate`, `fax` | El dictado para `juan-perez@...` se enviaba a `juanperez@...` | `c116e136` y una verificación global de `FILTER()` |
| `digium_phones` borraba `#` y `;` de los valores | MEDIUM funcional | `digium_phones/conf/res_digium_phone_devices.php` | Las contraseñas con `#` dejaban de registrar | `1e637e6c`: `;` pasa a `\;` y solo se tratan `#` y `[` iniciales |
| `SPAGE` de `paging` nunca funcionaba con PJSIP | MEDIUM funcional | `paging/agi-bin/page.agi` | `PJSIP_ENDPOINT(name)` sin campo devuelve vacío en Asterisk 24, por lo que el soporte PJSIP de SPAGE nunca funcionó | `9fd31238`: `PJSIP_ENDPOINT(name,aors)` |
| XSS reflejado en `customerdb` e `inventorydb` | MEDIUM (CWE-79) | `customerdb`, `inventorydb` | La corrección anterior escapó solo el nombre del `<h2>`; `extdisplay`, los inputs, las opciones y la navegación seguían sin escapar | `ab17916b` y una prueba que renderiza las páginas |
| Comandos de shell con el texto en el motor `custom` de `tts` | HIGH (CWE-78) | `tts/agi-bin/tlania-tts.agi` | En el motor `custom`, `{TEXT}` llegaba sin tratar al shell (el texto puede contener `${CALLERID(name)}`); el supuesto `switch` de piper sin `break` era un falso positivo | `955327f8` |
| Entradas sin escapar y secreto AMI en claro | LOW | `phpagiconf`, `backup/bin/restore.php` | Entradas sin escapar y secreto AMI en texto claro; la lista blanca de restauración descartaba los nombres con acentos | `b9bf2577` |

Además, se corrigieron dos defectos heredados del proyecto original: el cron aleatorio de las colas seguía roto también en el horario `custom` (`17c76b99`) y, sin `ext-gettext`, todo tlaniaPBX terminaba con `Cannot redeclare __()` (`7acb4565`).

## Lecturas de archivos como root en el instalador

| Hallazgo | Sev | CWE | Ubicación | Vector | Estado |
|---|---|---|---|---|---|
| `install_amp` leía como root archivos controlados por `asterisk` | LOW | CWE-59 + CWE-400 | `framework/libtlaniapbx.install.php` (`recursive_copy`, `checkDiff`) y `framework/install_amp` (`ask_overwrite`, verificación de `vm_email`) | `install_amp` (root) leía como root archivos de directorios del usuario asterisk: `md5_file()`, `diff` y `grep` a través de un enlace o una FIFO plantados (el instalador quedaba colgado y el diff interactivo podía mostrar un archivo legible solo por root) | corregido: el md5 se calcula con `install_file_md5_as_user()` (si no es un archivo regular se reemplaza) y `diff`/`grep` con `install_read_as_user()` (con el usuario de instalación cuando corre como root, acotado por `timeout` y con `grep -D skip`); prueba `framework/tests/install_root_reads_test.sh` |
| Hook de `dahdiconfig` ejecutado como root con una ruta editable por `asterisk` | LOW (root) | CWE-250 | `dahdiconfig/bin/tlaniapbx_engine_hook_dahdiconfig` | Al instalar el hook como root, `DAHDIEXEC` sale de `amportal.conf` (editable por asterisk) y el hook entregaba a asterisk `/etc/modprobe.d/dahdi.conf` (las líneas `install` son comandos que corren como root) y `/etc/dahdi/modules` | corregido: `DAHDIEXEC` solo se usa si pertenece a root y no es escribible por otros (tampoco sus directorios); el hook solo entrega `system.conf`, con `chown -h`; prueba `framework/tests/dahdiconfig_hook_test.sh` |
