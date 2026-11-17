# Batería de escenarios de misión (2 canales + DTMF)

`mission_scenarios.sh` ejecuta los escenarios de misión pendientes de la Fase 6
(medios de 2 canales y DTMF) contra el proyecto compose dedicado
`issabel-runtime` (`docker/tests/runtime-compose.yaml`), inmune al churn del lab
compartido (TD-57), más los escenarios G (auth rechazada, misión 16), H
(transferencia ciega, misión 9) e I (saliente por troncal, misión 4).
Resultado de referencia: 18 PASS / 0 FAIL, idempotente (dos ejecuciones
seguidas dan el mismo resultado).

## Escenarios y evidencia

| # | Escenario | Método | Evidencia de PASS |
|---|-----------|--------|-------------------|
| A | REGISTRO | `sipp` REGISTER con auth digest (`reg_auth.xml`, usuario por `-inf` campo 0, password por `-au/-ap`) | contacto `600/sip:600@172.31.0.50:15060` en `pjsip show contacts` |
| B | LLAMADA RESPONDIDA | dos UAS (`uas_media.xml`) como 600 (15060) y 601 (15061) + `asterisk -rx "channel originate Local/600@from-internal extension 601@from-internal"` | filas CDR `dst IN (600,601)` ANSWERED + fila puenteadas con `billsec>0` en `asteriskcdrdb.cdr` y ambos canales `PJSIP/6xx` activos |
| C | GRABACIÓN | MixMonitor vía CLI (`mixmonitor start <canal> <fichero>`) sobre el originate activo | `.wav` con bytes reales (los UAS emiten `g711a.pcap` con `play_pcap_audio`) + línea `Begin MixMonitor` en `full` |
| D | DESVÍO (CF) | `database put CF 600 601` (astdb, igual que el módulo `callforward`) + originate a 600 | salto `cf,1()` de `macro-dial-one` en el log; canal `PJSIP/601` activo y ningún `PJSIP/600` |
| E | CONFERENCIA | sala en tabla `meetme` (ASTCONFAPP=app_confbridge → ConfBridge) + originate `Local/8999@from-internal` | participante en `confbridge list 8999` + línea `ConfBridge` en `full` |
| F | IVR-DTMF | INVITE con auth digest (el endpoint 600 identificado por usuario reta el INVITE) al miscapp 6777 → `ivr-1`; dígito 1 por INFO `application/dtmf-relay` (`ivr_dtmf.xml`) | línea `Executing [1@ivr-1` con el enrutado a `ext-local,600,1` en `full` + sipp exit 0 |
| G | AUTH RECHAZADA | `reg_auth.xml` como 600 desde el puerto 16062 con `-ap sippdev-wrong`: Asterisk vuelve a retar (401) en lugar de 200 | sipp exit ≠ 0 + `NOTICE … pjsip_distributor.c: Request 'REGISTER' … failed for '172.31.0.50:16062' … - Failed to authenticate` en `full` + ningún contacto `600/sip:600@172.31.0.50:16062` |
| H | TRANSFERENCIA CIEGA | SIP REFER (`refer_uac.xml`): UAC 600 (16064) llama a 601 (UAS 15061), 2 s puenteado, `REFER` con `Refer-To: <sip:602@…>`; 602 registrado y con UAS en 15062 | sipp exit 0 (202 + NOTIFY sipfrag + BYE del transferidor) + `PJSIP/601` y `PJSIP/602` con el mismo bridge id en `core show channels concise` + `Executing [602@from-internal-xfer:1] … "PJSIP/601-…"` + ningún `PJSIP/600` |
| I | SALIENTE POR TRONCAL | troncal PJSIP `batt-carrier` + ruta `BatteryOut` (patrón exacto `0055501990`) creadas con las funciones reales del módulo core; `uac_call.xml` como 600 marca `0055501990`; UAS "operador" (`uas_media.xml` con `-trace_msg`) en 172.31.0.50:15070 | `INVITE sip:0055501990@172.31.0.50:15070` en el log de mensajes del operador + `Dial("PJSIP/600-…", "PJSIP/0055501990@batt-carrier…")` en `full` + fila CDR `src 600, dst 0055501990, dstchannel PJSIP/batt-carrier-…, ANSWERED, billsec>0` |

### Por qué REFER (H) y no la transferencia DTMF

Se prueba la transferencia ciega por **SIP REFER** porque es el mecanismo que
usan los teléfonos SIP reales (botón "Transfer") y ejercita la parte del
producto que depende del dialplan generado: Asterisk (`res_pjsip_refer`)
lleva al transferido al contexto de `TRANSFER_CONTEXT`, que IssabelPBX fija a
`from-internal-xfer`; el escenario verifica que ese contexto sigue resolviendo
extensiones tras el port `Macro`→`Gosub` (`602@from-internal-xfer` →
`macro-exten-vm` → `macro-dial-one` → `PJSIP/602`). La transferencia por código
DTMF (`##` de `features.conf`, opción `t/T` de Dial) depende de inband/RFC 4733
desde un UAS sipp y no aporta cobertura adicional del dialplan de IssabelPBX.

Asterisk 22+ **no envía BYE** al transferidor tras una transferencia ciega
correcta: manda los NOTIFY sipfrag (100 Trying, 180 Ringing, 200 OK +
`Subscription-State: terminated`) y espera a que el transferidor cuelgue
(RFC 5589 §6.1). Por eso `refer_uac.xml` envía él mismo el BYE cuando dejan de
llegar NOTIFY.

### Troncal y ruta de prueba (I)

`trunk_fixture apply|clean` arranca IssabelPBX con `/etc/issabelpbx.conf`
dentro del contenedor (`php` como usuario `asterisk`) y llama a
`core_trunks_backendAdd()`, `core_routing_addbyid()`, `core_trunks_del()` y
`core_routing_delbyid()` (`core/functions.inc.php`) con el mismo `userconfig`
que construye `page.trunks.php` (`authentication=none`, `registration=none`,
`server`, `port`, `match`, `context=from-trunk`, `transport`, `codecs`…). Detalles:

- El `trunkid` se elige libre también en `outbound_route_trunks`: el lab trae
  la ruta ajena `9_outside` apuntando a un trunk 1 inexistente, y
  `core_trunks_add()` (que reutiliza el primer hueco) le habría dado a esa ruta
  la troncal de prueba.
- `match=172.31.0.251`: sin él, el identify de la troncal (`match=server`)
  identificaría por IP todo el tráfico de 172.31.0.50 (REGISTER/INVITE de
  600-602) como la troncal.
- El número `0055501990` evita el patrón `_555.` de `app-chanspy` (ChanSpy
  dirigido), que se comía `5550199` antes de llegar a `outbound-allroutes`.
- **Defecto de producto**: el campo "SIP Server Port" del formulario PJSIP se
  guarda como `port` pero el generador de `pjsip_additional.conf` lo ignora
  (`core/functions.inc.php`, bucle de troncales PJSIP: no hay rama para
  `port`; el contacto del AOR y el `server_uri` del registro salen como
  `sip:<server>`, siempre al 5060). La batería pone el puerto en `server`
  (`172.31.0.50:15070`), que es el workaround disponible para el usuario.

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
`1 → ext-local,600,1`, paging 8001, sala meetme 8999 y miscapp 6777+featurecode;
para G-I, device/user/sip 602 (mismas opciones que 600/601), troncal
`Battery carrier` y ruta `BatteryOut` (ver arriba).

La limpieza final revierte todo lo anterior **excepto** el contacto registrado
de 600 y los devices/users/sip 600+601 (estado de laboratorio preexistente), que
se dejan para la sesión padre. 602, la troncal y la ruta de prueba sí se
borran (con sus marcas). El nivel de verbose del núcleo vuelve a 0 y el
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
- **Ráfagas de mensajes**: sipp aborta la llamada (`while sending (index N),
  received …`) si llega un mensaje mientras el paso actual es un `send` aún no
  ejecutado. Para los NOTIFY en ráfaga del REFER, el bucle es `recv → send
  next=` sin `<nop>` ni `test=` intermedios.
- **To con tag remoto tras recibir requests**: después de un NOTIFY,
  `[last_To:]` es el To del NOTIFY (nuestro propio tag). El BYE del escenario H
  usa el To capturado del 200 del INVITE (`<ereg … header="To:"
  assign_to="remote_to"/>` y `To:[$remote_to]`).
- `-key nombre valor` define `[nombre]` en el escenario (destino del REFER) y
  `-s` define `[service]` (número marcado).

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
nada) si los IDs de la batería tienen filas sin su marca de descripción
(incluidos users/devices 602, filas `sip` de 602 sin device marcado, una
troncal `batt-carrier` sin nombre `Battery carrier` y un patrón `0055501990`
de otra ruta). La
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
