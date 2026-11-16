# Batería de escenarios de misión (2 canales + DTMF)

`mission_scenarios.sh` ejecuta los escenarios de misión pendientes de la Fase 6
(medios de 2 canales y DTMF) contra el proyecto compose dedicado
`issabel-runtime` (`docker/tests/runtime-compose.yaml`), inmune al churn del lab
compartido (TD-57). Resultado de referencia: 14 PASS / 1 FAIL (0d, defecto
upstream fuera de superficie — ver abajo).

## Escenarios y evidencia

| # | Escenario | Método | Evidencia de PASS |
|---|-----------|--------|-------------------|
| A | REGISTRO | `sipp` REGISTER con auth digest (`reg_auth.xml`, usuario por `-inf` campo 0, password por `-au/-ap`) | contacto `600/sip:600@172.31.0.50:15060` en `pjsip show contacts` |
| B | LLAMADA RESPONDIDA | dos UAS (`uas_media.xml`) como 600 (15060) y 601 (15061) + `asterisk -rx "channel originate Local/600@from-internal extension 601@from-internal"` | filas CDR `dst IN (600,601)` ANSWERED + fila puenteadas con `billsec>0` en `asteriskcdrdb.cdr` y ambos canales `PJSIP/6xx` activos |
| C | GRABACIÓN | MixMonitor vía CLI (`mixmonitor start <canal> <fichero>`) sobre el originate activo | `.wav` con bytes reales (los UAS emiten `g711a.pcap` con `play_pcap_audio`) + línea `Begin MixMonitor` en `full` |
| D | DESVÍO (CF) | `database put CF 600 601` (astdb, igual que el módulo `callforward`) + originate a 600 | salto `cf,1()` de `macro-dial-one` en el log; canal `PJSIP/601` activo y ningún `PJSIP/600` |
| E | CONFERENCIA | sala en tabla `meetme` (ASTCONFAPP=app_confbridge → ConfBridge) + originate `Local/8999@from-internal` | participante en `confbridge list 8999` + línea `ConfBridge` en `full` |
| F | IVR-DTMF | INVITE con auth digest (el endpoint 600 identificado por usuario reta el INVITE) al miscapp 6777 → `ivr-1`; dígito 1 por INFO `application/dtmf-relay` (`ivr_dtmf.xml`) | línea `Executing [1@ivr-1` con el enrutado a `ext-local,600,1` en `full` + sipp exit 0 |

Los IVR de IssabelPBX no ocupan extensión propia en `from-internal`; el fixture
miscapp 6777 (→ `ivr-1,s,1`) es la ruta de acceso SIP para el escenario F. El
miscapp exige además su fila en `featurecodes` (`miscapp_<id>`, habilitado) o
`miscapps_list(true)` no lo genera (7777 colisiona con el echo-test de
`ext-test`; por eso 6777).

## Canales adicionales

Los canales más allá de los dos UAS sipp se crean con `asterisk -rx "channel
originate ..."` (equivalente CLI de la acción AMI `Originate`); no se requiere
ninguna otra API externa. Nota: el comando es `channel originate` — `core
originate` no existe y falla en silencio si se redirige la salida.

## Fixtures

Idempotentes por SQL (`REPLACE`/`ON DUPLICATE`) + astdb. Además de los rows en
`sip` equivalentes a `core_devices_addsip(...,'pjsip')` (secret `sippdev`,
`max_contacts 2`, `direct_media=no`, `transport-udp-alt`), son necesarios los
rows AstDB **`AMPUSER/<ext>/device|cidname|ringtimer`** y
**`DEVICE/PJSIP/<ext>/dial`**: `macro-dial-one` resuelve `THISDIAL` desde
`DB(DEVICE/…/dial)` y sin él la llamada cae a `macro-vm exit-FAILED`. El resto:
ringgroup 800 (`grplist 600`), queue 800 con `cron_random=true`/
`cron_schedule=annually` (valida TD-32 en runtime), IVR 1 con entrada
`1 → ext-local,600,1`, paging 8001, sala meetme 8999 y miscapp 6777+featurecode.

La limpieza final revierte todo lo anterior **excepto** el contacto registrado
de 600 y los devices/users/sip 600+601 (estado de laboratorio preexistente), que
se dejan para la sesión padre. El nivel de verbose del núcleo vuelve a 0 y el
logger PJSIP se apaga. El contacto de 601 expira solo (Expires 900).

## Convenciones sipp/pjproject aprendidas (todas aplicadas en los XML)

- **Tags SIP sin `@`**: pjproject descarta el mensaje entero con `PJSIP syntax
  error` (p. ej. `;tag=[call_id]`, que contiene `@host`). Usar `tag=batt[pid][call_number]`.
- **Call-ID literal `[call_id]`**: sipp no mapea respuestas a llamadas cuando el
  Call-ID lleva prefijo propio (`Discarding message which can't be mapped to a
  known SIPp call`).
- **`[last_To:]` con los dos puntos**: inserta la cabecera completa; escribir
  `To: [last_To]` duplica el nombre de cabecera y pjproject descarta ACK/INFO/BYE.
- **`[authentication]` sin atributos + `-au/-ap`**: los `[fieldN]` anidados en la
  etiqueta `[authentication ...]` no se expanden en sipp 3.8.
- En la pantalla de estadísticas de sipp, las flechas son el GUION del escenario:
  el conteo de mensajes está en la primera columna (un `0` en la fila del
  `200 <---` significa que nunca llegó).
- `sipp -sn uas -rtp_echo` solo hace eco de RTP que nunca llega (ninguna parte
  inicia): para audio real hay que emitir (`play_pcap_audio` con
  `/usr/share/sipp/pcap/g711a.pcap`).
- El endpoint identificado por usuario (From=600) **reta el INVITE** porque tiene
  `auth=`: el UAC del escenario F hace el flujo 401→INVITE(auth)→200.

## Notas de laboratorio (docker host)

- El **5060/udp del host está publicado por otro stack** (`freepbx17`, DNAT
  `0.0.0.0/0→172.22.0.2:5060`, solo afecta tráfico dst-type LOCAL del host, pero
  confunde el diagnóstico). El lab usa el transporte extra `transport-udp-alt`
  en el **5061** del contenedor pbx (fixture reversible: se añade a
  `pjsip_custom.conf` y se retira en la limpieza) y puertos sipp 15060/15061/16060.
  Nunca se usa el 5060 en este lab.
- El identify anónimo `sipp-anon` (`172.31.0.0/24`) se estrecha a
  `172.31.0.250/32` para que los REGISTER/INVITE desde 172.31.0.50 se
  identifiquen por usuario (600/601) y acepten auth digest. Reversible.
- La fila `mailbox` en la tabla `sip` genera `mailboxes=` y Asterisk envía NOTIFY
  MWI no solicitado al contacto, que el UAS trata como mensaje inesperado: no se
  usa mailbox en estos endpoints de prueba.
- `retrieve_conf` no recarga el dialplan en Asterisk: tras cada retrieve hay que
  ejecutar `dialplan reload` (y recargar `res_pjsip*` para endpoints).
- La optimización de canales Local reparte el billsec del CDR entre las patas
  `Dial` (dst=600/601, billsec 0) y la pata puenteadas (dst vacío, billsec real):
  B verifica ambas.

## TD-32 en runtime: cron aleatorio de la cola 800

Con `cron_random=true` + `cron_schedule=annually`, `queues_set_backup_cron()`
(`queues/functions.inc/cron.php`) acumula mes, día del mes (1..28, válido en
todos los meses), hora y minuto por fallthrough del `switch` sobre la clave
`command`. El update upstream 2.12.0.0 (`42a01f96`) había metido un
`$cron=array()` en cada `case` —incluido `hourly`— que borraba `command` y
dejaba el crontab vacío; la corrección quita todos esos reinicios y la cubre
`framework/tests/queues_cron_test.php`. El chequeo 0d valida la línea
`minuto hora día mes *` en el crontab del usuario `asterisk`.

## Datos ajenos y limpieza

Antes de crear fixtures, `preflight_fixture_ids` aborta (exit 2, sin tocar
nada) si los IDs de la batería tienen filas sin su marca de descripción. La
limpieza solo borra filas con esa marca (comparación NULL-safe `<=>`: una fila
ajena sin descripción también bloquea). La clave root de MariaDB se lee y se usa
dentro del contenedor (`/etc/issabel.conf`, `mysqlrootpwd`); nunca aparece en el
argv del host.

## Uso

```sh
cd tests/sipp
DOCKER="sudo docker" ./mission_scenarios.sh
```

Requiere los contenedores `issabel-runtime-pbx-1` y `issabel-runtime-sipptest-1`
del proyecto `issabel-runtime` en ejecución. Código de salida = número de
comprobaciones fallidas.
