# SECURITY_AUDIT — hallazgos OWASP/CWE y medidas correctivas

Método: auditoría profunda del explorador (segunda pasada, 2026-11-15) sobre los 61 árboles restantes + triage de la primera pasada. Los límites root/asterisk/apache y el hardening de `install_amp`/`amportal` ya están cubiertos por las olas T0–T23v (`odd/tasks/issabelpbx-el10.md`) — no se re-reportan. Estados: pendiente / en corrección / corregido, pendiente de validación / verificado / aceptado (justificado).

## Contexto de privilegios

Todo el código web corre como `asterisk` (PHP-FPM), no como root: estas inyecciones comprometen la cuenta `asterisk` y el flujo de llamadas, no root directamente. Los vectores con entrada del **llamante entrante** (sin autenticación) se clasifican CRITICAL.

## Hallazgos

| ID | Sev | CWE | Ubicación | Vector | Estado |
|---|---|---|---|---|---|
| SEC-1 | **CRITICAL** | CWE-78 | `fax/functions.inc.php:397,399` | Caller-ID del llamante entrante (controlado por el atacante, sin auth) inyectado en `System(fax2mail.php … --callerid '${STRREPLACE(CALLERID(all),…)}')` — solo se quita `'`; `$(…)`, backticks y `$IFS` sobreviven en contexto de shell con comillas dobles | corregido `69a7dd01` — pendiente validación runtime |
| SEC-2 | HIGH | CWE-78 + CWE-22 | `music/page.music.php:127,249-318` | Nombre de archivo subido → ruta de destino (traversal) y dentro de strings de `exec(sox/mpg123/lame …)` y `exec("rm -rf \"…\"")` | corregido `5d351d25` — pendiente validación runtime |
| SEC-3 | HIGH | funcional + CWE-502 | `motif/` | chan_motif eliminado en Asterisk 21+: emite `Motif/…` sin gate (page.motif.php:59); `unserialize` de settings en 7 sitios (9 corregidos en total) | corregido `b812542a` — pendiente validación runtime |
| SEC-4 | HIGH | CWE-89 + CWE-359 | `manager/functions.inc.php:80,235` + `page.manager.php:95` | SQL interpolado (`WHERE name = '$p_name'`); secreto AMI reflejado en `<option value="name/secret">` | corregido `ab85dbe0` — pendiente validación runtime |
| SEC-5 | HIGH | CWE-78 (AMI) | `asterisk-cli/functions.inc.php:10` | `$_POST['txtCommand']` crudo → acción AMI `Command`: newlines encadenan acciones AMI adicionales | corregido `ab85dbe0` — pendiente validación runtime |
| SEC-6 | HIGH | CWE-78 | `dictate/functions.inc.php:70` | `${DICTEMAIL}` (usuario) y `${NAME}` en `System(audio-email.pl …)` | corregido `89b33670` — pendiente validación runtime |
| SEC-7 | HIGH | CWE-78 | `callback/functions.inc.php:134` | `${CALL}` / `${DESTINATION}` en `System(callback … &)` | corregido `89b33670` — pendiente validación runtime |
| SEC-8 | HIGH | CWE-78 | `timeconditions/functions.inc.php:200` | `${CALLERID(number)}` en `System(schedtc.php …)` | corregido `89b33670` — pendiente validación runtime |
| SEC-9 | MEDIUM | funcional | `conferences/functions.inc.php:237` | `ext_meetme` emite `MeetMe(` si `ASTCONFAPP=app_meetme`; el auto-flip de retrieve_conf (:646-663) depende de AMI arriba | corregido `b812542a` — pendiente validación runtime |
| SEC-10 | MEDIUM | CWE-94 (dialplan) | `writequeuelog/functions.inc.php:15-17` | Valores de fila de BD sin sanitizar en argumentos de `QueueLog()` (inyección de comas/paréntesis en dialplan) | corregido `b812542a` — pendiente validación runtime |

## Plan de corrección — Wave SEC (Fase 3, seguridad primero)

5 writers en paralelo, superficies de edición disjuntas, cada uno con test de regresión enfocado en `framework/tests/` y verificación `php -l` + PHPCompatibility scoped + arnés completo en verde:

| Writer | Árboles (surface) | Ítems |
|---|---|---|
| W1 | `fax/` | SEC-1 |
| W2 | `music/` | SEC-2 |
| W3 | `manager/`, `asterisk-cli/` | SEC-4, SEC-5 |
| W4 | `callback/`, `dictate/`, `timeconditions/` | SEC-6, SEC-7, SEC-8 |
| W5 | `writequeuelog/`, `conferences/`, `motif/` | SEC-10, SEC-9, SEC-3 |

Principios (misión §4.2/§9): preservar la funcionalidad legítima (caller-id visible, email de fax, nombres de MoH), sanitizar por whitelist en el punto de entrada al contexto peligroso (shell/dialplan/SQL/HTML), sin refactorizaciones cosméticas. Nada se declara corregido sin su test.

## Hallazgos nuevos detectados durante la corrección (pendientes — siguiente wave)

| ID | Sev | CWE | Ubicación | Vector | Estado |
|---|---|---|---|---|---|
| SEC-11 | LOW (admin-only) | CWE-79 | `manager/page.manager.php` | campos `deny`/`permit` aún se reflejan sin escapar en `value=""` (los writers mantuvieron el diff quirúrgico al alcance nombrado: secret/name) | **corregido** (Wave SEC-2) — pendiente validación runtime |
| SEC-12 | MEDIUM | CWE-78 | `dictate/` + `recordings/` | `${DICTFILE}` (caller DTMF), `${DICTFMT}` (ASTDB vía POST) y `${RECFILE}` (DB con guard muerto) → helpers whitelist + `FILTER()` + almacenamiento sanitizado; guard `str_replace('..')` muerto reemplazado | **corregido** (Wave SEC-2) — pendiente validación runtime |
| SEC-13 | doc (no seguridad) | — | `fax/` | la whitelist FILTER es ASCII: los acentos caen del nombre en el email de fax (`Mara Prez`); funcionalidad usable, limitación documentada | aceptado/documentado |
| SEC-15 | MEDIUM (admin-reachable) | CWE-89 | `ivr/functions.inc.php:346` (+ usage/check_destinations) | `ivr_get_details()` interpolaba `$id` sin escapar desde `$_REQUEST['extdisplay']`; lo mismo en `ivr_recordings_usage`/`ivr_check_destinations` | **corregido** (Wave F4-A) — placeholders `?` vía `$db->getAll` estilo `ivr_save_details` |
| SEC-16 | LOW/MEDIUM (admin-reachable) | CWE-89 | `ivr/functions.inc.php` + familia `findmefollow_change_destination` + `paging/functions.inc.php` | sitios de interpolación SQL adyacentes detectados por el writer de F4-A | **corregido** (Wave F4-B) — placeholders `?` + IsError en todos los sitios nombrados; test 78 asserts. Leftover menor: `paging_get_devs():735` y `findmefollow_get()` mantienen escapeSimple (válido) → TD-42 |
| SEC-14 | MEDIUM (funcional Ast-24) | — | `framework/amp_conf/agi-bin/phpagi.php` + `dialparties.agi:118,111` + `directory/agi-bin/directory.agi:135` | `exec_sipaddheader()` (API chan_sip) tiene **llamadores vivos** vía `set_alertinfo()`: en Asterisk 24 sin chan_sip el exec es no-op/fail — migrar a `HASH(__SIPHEADERS)` + `func-apply-sipheaders` | **corregido** (Wave SEC-2/TD-30) — `set_sipheader()` + hook b() en dialopts; pendiente validación runtime (INVITE real, herencia ringallv2) |

Validación runtime de todos los fixes (semántica de FILTER(), flip de ASTCONFAPP con paging, llamada de fax real) → Fase 6 (lab docker + SIPp).

Los árboles restantes de la auditoría profunda (48) salieron sin vectores nuevos: `accountcodepreserve`, `announcement`, `asteriskinfo`, `asternicivr*`, `blacklist`, `bosssecretary`, `bulkdids`, `bulkextensions`, `callforward`, `callrecording`, `callwaiting`, `customappsreg`, `customcontexts`, `customerdb*`, `daynight`, `dialplaninjection`, `disa`, `donotdisturb`, `dundicheck`, `dynroute`, `extensionsettings*`, `featurecodeadmin*`, `findmefollow`, `fw_langpacks*`, `hotelwakeup`, `iaxsettings`, `infoservices`, `inventorydb*`, `languages`, `managersettings`, `miscapps`, `miscdests`, `phonebook`, `phpagiconf*`, `phpinfo`, `pinsets`, `printextensions*`, `queuemetrics`, `restart`, `ringgroups`, `setcid`, `trunkbalance`, `vmblast`, `weakpasswords`, `build/`, `tgzassets/` (* = grep-clean, lectura profunda aún pendiente).

## Tier-3 + Wave F4-E — auditoría profunda completa de los 82 árboles (2026-11-16)

Con F4-D/F4-E, los 82 árboles quedan auditados en profundidad y corregidos.

| ID | Sev | CWE | Ubicación | Vector | Estado |
|---|---|---|---|---|---|
| SEC-17 | MEDIUM (admin) | CWE-89 + CWE-627 | `customerdb/` + `inventorydb/` | CRUD completo interpolando `$_REQUEST`; `extract($_REQUEST)` | corregido `c0443a2b` |
| SEC-18 | HIGH funcional | — | `phpagiconf/` | save sin campo asmanager borraba credenciales AMI de phagi.conf; SQL interpolado | corregido `be45a416` (campos restaurados + keep-stored + placeholders) |
| SEC-19 | MEDIUM (admin) | CWE-89 + include dinámico | `superfecta/includes/ajax.inc.php` + getConfig/processors | SQL crudo + `require`/`new $_REQUEST['source']` | corregido `da332fed` |
| SEC-20 | **HIGH (RCE)** | CWE-78 + CWE-502 | `backup/bin/restore.php:47,340,71-74` | hooks exec desde el tarball restaurado + `--items` inyectables | corregido `914d584a` (opt-in `--allow-restore-hooks`; validación + escapeshellarg) |
| SEC-21 | MEDIUM | CWE-78 + dialplan | `tts/agi-bin/issabel-tts.agi` + `functions.inc.php` | exec sin escapar; texto corrompía extensions_additional.conf | corregido `96e5433e` |
| SEC-22 | MEDIUM | CWE-89 + config injection | `cidlookup/` + `digium_phones/conf/` | SQL crudo; nombres inyectan directivas res_digium_phone | corregido `96e5433e` |
| SEC-23 | LOW backlog | varios | adjacentes reportados por writers (backup `tar zxOf`/rm tmpdir/scp sin quoting; `tts_check_destinations` key; `cidlookup_did_list`; bloques muertos superfecta; regex printextensions; echo featurecodeadmin; isset extensionsettings; nits fw_langpacks) | **corregido** `9bd1a107` (11 defectos reales, prueba `backlog_sec23_td54_test.php`) |
| SEC-24 | HIGH | CWE-732 (permisos incorrectos sobre un recurso crítico) | framework `paloSantoConfig.class.php` | `paloConfig::escribir_configuracion()` restauraba el DIRECTORIO con el dueño del ARCHIVO. El `%post` del framework (`search_ami_admin_pwd` reescribiendo `/etc/amportal.conf`, de `asterisk`) dejaba `/etc` como `asterisk:asterisk`, con lo que ese usuario podía reemplazar `passwd` o `sudoers` y escalar a root | **corregido** `framework 2da1e27` (release 26): la clase guarda y restaura el dueño y el grupo propios del directorio; prueba `framework/tests/paloconfig_dir_owner_test.php` (3 fallos antes); validado en la VM (reinstalación conjunta de los 19 paquetes: `/etc` queda `root:root`; etapa 10 de la batería en verde). Defecto heredado de Issabel |

Gating Fase 6 resuelto: los escenarios web de customerdb/inventorydb (drawListMenu) y el save de phpagiconf ya no distorsionan el runtime.


## Revisión independiente de las correcciones SEC/TD (2026-11-16, sesión de revisión)

Un revisor independiente leyó el diff de código del programa (`bca33d33..HEAD`, 54 archivos) contra el código, sin fiarse de los mensajes de commit. Encontró defectos **introducidos por las propias correcciones**. Cada uno se verificó en el código, la mayoría en runtime sobre Asterisk 24.0.0, y se corrigió con prueba de regresión:

| ID | Severidad | Ubicación | Defecto | Corrección |
|---|---|---|---|---|
| R1 | HIGH (CWE-78) | `backup/functions.inc/restore.php` | El fix cambió `escapeshellcmd()` por `escapeshellarg()` **dentro** de comillas dobles locales: `list_dir&path=x$(cmd)` ejecutaba `cmd` como asterisk | `0160ff19`: `backup_ssh_command()`, comando remoto citado dos veces |
| R8 | MEDIUM (CWE-78) | `backup/functions.inc/class.backup.php`, `bin/restore.php`, `page.backup_restore.php` | mkdir/ls/rm por ssh citados solo para el shell local (ssh re-parsea en el remoto); nombres del archivo y del manifest sin citar en tar | `0160ff19` |
| R2 | HIGH funcional | `writequeuelog/functions.inc.php` | SEC-10 borraba todo `${...}`: los valores por defecto `${UNIQUEID}`/`${QUEUENUM}` quedaban vacíos (módulo roto) | `4ca00aac`: se conservan referencias simples; funciones/expresiones neutralizadas |
| R3 | HIGH funcional | `recordings/functions.inc.php` | `FILTER(A-Za-z0-9 ._-)` quitaba `/` y `-` (la re-grabación no borraba el audio viejo); nombres con acentos no se podían guardar | `77887170` |
| — | MEDIUM funcional | `dictate`, `fax` | Mismo defecto del `-` final en `FILTER()`: el dictado para `juan-perez@...` se enviaba a `juanperez@...` | `c116e136` + chequeo global de `FILTER()` |
| R4 | MEDIUM funcional | `digium_phones/conf/res_digium_phone_devices.php` | Borraba `#` y `;` de los valores (secrets con `#` dejaban de registrar) | `1e637e6c`: `;`→`\;`, solo `#`/`[` iniciales |
| R5 | MEDIUM funcional | `paging/agi-bin/page.agi` | `PJSIP_ENDPOINT(name)` sin campo devuelve vacío en Asterisk 24: el soporte PJSIP de SPAGE nunca funcionó | `9fd31238`: `PJSIP_ENDPOINT(name,aors)` |
| R6 | MEDIUM (CWE-79) | `customerdb`, `inventorydb` | SEC-17 escapó solo el nombre del `<h2>`; `extdisplay`, inputs, options y nav seguían sin escapar (XSS reflejado) | `ab17916b` + prueba que renderiza las páginas |
| R7 | HIGH (CWE-78) | `tts/agi-bin/issabel-tts.agi` | Motor `custom`: `{TEXT}` crudo en el shell (el texto puede traer `${CALLERID(name)}`); "piper sin break" era falso positivo | `955327f8` |
| R9 | LOW | `phpagiconf`, `backup/bin/restore.php` | Inputs sin escapar y secret AMI en claro; whitelist de restore descartaba nombres con acentos | `b9bf2577` |

Además, preexistentes en upstream: TD-32 seguía roto también en el horario `custom` (`17c76b99`), y sin `ext-gettext` todo issabelPBX moría con `Cannot redeclare __()` (`7acb4565`).

## Backlog root/asterisk del instalador (triage 2026-11-18)

| ID | Sev | CWE | Ubicación | Vector | Estado |
|---|---|---|---|---|---|
| SEC-24 (I118) | LOW | CWE-59 + CWE-400 | `framework/libissabelpbx.install.php` (`recursive_copy`, `checkDiff`), `framework/install_amp` (`ask_overwrite`, chequeo `vm_email`) | `install_amp` (root) leía como root archivos de directorios del usuario asterisk: `md5_file()`, `diff` y `grep` a través de un enlace o FIFO plantado (instalador colgado; el diff interactivo podía mostrar un archivo legible solo por root) | **corregido** — md5 vía `install_file_md5_as_user()` (no regular → se reemplaza), `diff`/`grep` vía `install_read_as_user()` (usuario de instalación cuando corre como root, acotado por `timeout`; `grep -D skip`); prueba `framework/tests/install_root_reads_test.sh` |
| SEC-25 (I104) | LOW (root) | CWE-250 | `dahdiconfig/bin/issabelpbx_engine_hook_dahdiconfig` | Al instalar el hook como root (TD-57): `DAHDIEXEC` sale de `amportal.conf` (editable por asterisk) y el hook entregaba a asterisk `/etc/modprobe.d/dahdi.conf` (líneas `install` = comandos como root) y `/etc/dahdi/modules` | **corregido** — `DAHDIEXEC` solo si es de root y no escribible por otros (también sus directorios); solo `system.conf` con `chown -h`; prueba `framework/tests/dahdiconfig_hook_test.sh` |
