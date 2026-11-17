# Batería de escenarios de misión (2 canales + DTMF)

`mission_scenarios.sh` ejecuta los escenarios de misión pendientes de la Fase 6
(medios de 2 canales y DTMF) contra el proyecto compose dedicado
`issabel-runtime` (`docker/tests/runtime-compose.yaml`), inmune al churn del lab
compartido (TD-57), más los escenarios G (auth rechazada, misión 16), H
(transferencia ciega, misión 9), I (saliente por troncal, misión 4), J
(entrante por DID, misión 3), K (cola con agente, misión 7), L (música en
espera, misión 10) y M (aparcamiento, misión 13).
Resultado de referencia: 22 PASS / 0 FAIL, idempotente (dos ejecuciones
seguidas dan el mismo resultado).

## Escenarios y evidencia

| # | Escenario | Método | Evidencia de PASS |
|---|-----------|--------|-------------------|
| A | REGISTRO | `sipp` REGISTER con auth digest (`reg_auth.xml`, usuario por `-inf` campo 0, password por `-au/-ap`) | contacto `600/sip:600@172.31.0.50:15060` en `pjsip show contacts` |
| B | LLAMADA RESPONDIDA | dos UAS (`uas_media.xml`) como 600 (15060) y 601 (15061) + `asterisk -rx "channel originate Local/600@from-internal extension 601@from-internal"` | filas CDR `dst IN (600,601)` ANSWERED + fila puenteadas con `billsec>0` en `asteriskcdrdb.cdr` y ambos canales `PJSIP/6xx` activos |
| C | GRABACIÓN | MixMonitor vía CLI (`mixmonitor start <canal> <fichero>`) sobre el originate activo | `.wav` con bytes reales (los UAS emiten `g711a.pcap` con `play_pcap_audio`) + línea `Begin MixMonitor` en `full` |
| D | DESVÍO (CF) | `database put CF 600 601` (astdb, igual que el módulo `callforward`) + originate a 600 | salto `cf,1()` de `macro-dial-one` en el log; canal `PJSIP/601` activo y ningún `PJSIP/600` |
| E | CONFERENCIA | sala en tabla `meetme` (ASTCONFAPP=app_confbridge → ConfBridge) + originate `Local/8999@from-internal` | participante en `confbridge list 8999` + línea `ConfBridge` en `full` |
| F | IVR-DTMF | INVITE con auth digest (el endpoint 600 identificado por usuario reta el INVITE) al miscapp 6777 → `ivr-1`; dígito 1 por INFO `application/dtmf-relay` (`ivr_dtmf.xml`) | línea `Executing [1@ivr-1` con el enrutado a `ext-local,601,1` en `full` + sipp exit 0 |
| G | AUTH RECHAZADA | `reg_auth.xml` como 600 desde el puerto 16062 con `-ap sippdev-wrong`: Asterisk vuelve a retar (401) en lugar de 200 | sipp exit ≠ 0 + `NOTICE … pjsip_distributor.c: Request 'REGISTER' … failed for '172.31.0.50:16062' … - Failed to authenticate` en `full` + ningún contacto `600/sip:600@172.31.0.50:16062` |
| H | TRANSFERENCIA CIEGA | SIP REFER (`refer_uac.xml`): UAC 600 (16064) llama a 601 (UAS 15061), 2 s puenteado, `REFER` con `Refer-To: <sip:602@…>`; 602 registrado y con UAS en 15062 | sipp exit 0 (202 + NOTIFY sipfrag + BYE del transferidor) + `PJSIP/601` y `PJSIP/602` con el mismo bridge id en `core show channels concise` + `Executing [602@from-internal-xfer:1] … "PJSIP/601-…"` + ningún `PJSIP/600` |
| I | SALIENTE POR TRONCAL | troncal PJSIP `batt-carrier` + ruta `BatteryOut` (patrón exacto `0055501990`) creadas con las funciones reales del módulo core; `uac_call.xml` como 600 marca `0055501990`; UAS "operador" (`uas_media.xml` con `-trace_msg`) en 172.31.0.50:15070 | `INVITE sip:0055501990@172.31.0.50:15070` en el log de mensajes del operador + `Dial("PJSIP/600-…", "PJSIP/0055501990@batt-carrier…")` en `full` + fila CDR `src 600, dst 0055501990, dstchannel PJSIP/batt-carrier-…, ANSWERED, billsec>0` |
| J | ENTRANTE POR DID | ruta entrante `Battery DID` (DID `0044401230`, sin CID → `from-did-direct,601,1`) creada con `core_did_add()`; `did_uac.xml` (16068) hace de operador: INVITE sin auth con `From: batt-carrier`, identificado por usuario como el endpoint de la troncal (`context=from-trunk`) | `Goto(from-did-direct,601,1)` en `dialplan show 0044401230@ext-did` + `Executing [0044401230@from-trunk:N] Set("PJSIP/batt-carrier-…", "__FROM_DID=0044401230")` y `Goto(… "from-did-direct,601,1")` + `Dial("PJSIP/batt-carrier-…", "PJSIP/601…")` + `PJSIP/batt-carrier` y `PJSIP/601` en el mismo bridge + fila CDR `did=0044401230, dst 601, dstchannel PJSIP/601-…, ANSWERED, billsec>0` |
| K | COLA CON AGENTE | miembro estático `Local/601@from-queue/n,0` en la cola 800 (fila `member` de `queues_details`, como `queues_add()`); `module reload app_queue.so`; `uac_call.xml` como 600 (16070) marca 800 | miembro en `queue show 800` + `ENTERQUEUE` y `800\|Sipp 601\|CONNECT` en `/var/log/asterisk/queue_log` + `Queue("PJSIP/600-…", "800,…")` y `Dial("Local/601@from-queue-…", "PJSIP/601…")` en `full` + fila CDR `src 600, dst 800, dstchannel Local/601@from-queue-…, ANSWERED` |
| L | MÚSICA EN ESPERA | `hold_uac.xml` (16072): 600 llama a 601, 2 s puenteado, re-INVITE con `a=sendonly` (hold), 8 s retenido, BYE | `res_musiconhold.c: Started music on hold, class 'default', on channel 'PJSIP/601-…'` en `full` + ≥100 paquetes RTP transmitidos a 601 en 3 s (`pjsip show channelstats`, columna TX) mientras el RX de 600 es 0 (el UAC no emite RTP: todo lo que recibe 601 es la MOH) |
| M | APARCAMIENTO | `refer_uac.xml` (16074) con `-key xfer 70`: 600 llama a 601 y lo transfiere ciegamente a la extensión del lot `default` (70, huecos 71-78); después `uac_call.xml` como 602 (16076) marca el hueco | `Parking 'PJSIP/601-…' in 'default' at space 71` en `full` + `Space : 71` / `Channel : PJSIP/601-…` en `parking show default` + ningún `PJSIP/600` + `ParkedCall("PJSIP/602-…", "default,71")` desde `macro-parked-call` + `PJSIP/601` y `PJSIP/602` en el mismo bridge |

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
- El puerto del operador va en su propio campo (`port=15070`, el "SIP Server
  Port" del formulario), con `server=172.31.0.50`. Esta batería encontró que
  el generador de `pjsip_additional.conf` ignoraba ese campo (todo troncal
  PJSIP salía al 5060); corregido en `core/functions.inc.php`
  (`$server_hostport`, prueba `framework/tests/pjsip_trunk_port_test.php`),
  así que el escenario I lo prueba de punta a punta.

Los IVR de IssabelPBX no ocupan extensión propia en `from-internal`; el fixture
miscapp 6777 (→ `ivr-1,s,1`) es la ruta de acceso SIP para el escenario F. El
miscapp exige además su fila en `featurecodes` (`miscapp_<id>`, habilitado) o
`miscapps_list(true)` no lo genera (7777 colisiona con el echo-test de
`ext-test`; por eso 6777).

### Entrante, cola, hold y parking (J-M)

- **J — identificación del operador**: `endpoint_identifier_order` es
  `ip,username,anonymous`. El identify de la troncal es `match=172.31.0.251`
  (ver I), así que el INVITE desde 172.31.0.50 se identifica por el usuario
  del From: `batt-carrier`, el nombre del endpoint de la troncal, que no lleva
  `auth=` (`authentication=none`) y por tanto no reta. Así entra en su
  `context=from-trunk` igual que un operador real identificado por IP.
  `ext-did` va incluido en `from-trunk` (vía `from-pstn`), por eso el log
  muestra `…@from-trunk:N` y la batería comprueba además la extensión en
  `ext-did`. `from-pstn` incluye también `from-did-direct` (→ `ext-local`), así
  que un DID igual a una extensión llegaría sin ruta: el DID de prueba no es
  una extensión, y sin la ruta la llamada cae en `ext-did-catchall`.
- **K — estado del miembro**: el miembro estático usa
  `state_interface hint:601@ext-local`. Ese hint lo genera `core_hint_get()`
  buscando en `devices` el id guardado en `AMPUSER/601/device`; si ese valor
  no es un id de device el hint sale vacío (`exten => 601,hint,,CustomPresence:601`),
  el miembro queda `Unavailable` y `app_queue` no lo llama. queue_log
  registra al agente por su membername (`Sipp 601`, el cidname).
- **L — hold**: Asterisk 22+ (`res_pjsip_session`) traduce el `a=sendonly`
  del re-INVITE a `AST_CONTROL_HOLD`; el bridge pone la MOH de la clase del
  canal retenido (`default`) al otro extremo. El re-INVITE, su ACK y el BYE
  usan el To con tag remoto capturado del 200 (`remote_to`).
- **M — parking**: Asterisk 22+ aparca directamente al transferir a la
  extensión del lot (no pasa por `Park()` del dialplan: la evidencia es la
  línea de `parking/parking_bridge.c`). El comando CLI es `parking show
  <lot>` (`parkedcalls show` ya no existe en `res_parking`). La recuperación
  pasa por `park-hints` → `macro-parked-call` (AGI `parkfetch.agi`) →
  `ParkedCall(default,71)`.
- K, L y M arrancan sipp en segundo plano (`sipp_bg`/`sipp_rc`) para
  comprobar el estado de Asterisk (queue_log, channelstats, parking, bridge)
  mientras la llamada sigue viva.

## Canales adicionales

Los canales más allá de los dos UAS sipp se crean con `asterisk -rx "channel
originate ..."` (equivalente CLI de la acción AMI `Originate`); no se requiere
ninguna otra API externa. Nota: el comando es `channel originate` — `core
originate` no existe y falla en silencio si se redirige la salida.

## Fixtures

Idempotentes por SQL (`REPLACE`/`ON DUPLICATE`) + astdb. Además de los rows en
`sip` equivalentes a `core_devices_addsip(...,'pjsip')` (secret `sippdev`,
`max_contacts 2`, `direct_media=no`, `transport-udp-alt`), son necesarios los
rows AstDB con la forma que deja `core_devices_add()`:
**`AMPUSER/<ext>/device` = id del device (`600`, no `PJSIP/600`)**,
`AMPUSER/<ext>/cidname|ringtimer` y **`DEVICE/<id>/dial|type|user|default_user`**.
`macro-dial-one` resuelve `THISDIAL` desde `DB(DEVICE/<id>/dial)` (sin él la
llamada cae a `macro-vm exit-FAILED`) y `core_hint_get()` construye el hint de
`ext-local` con ese id (K depende del hint). Hasta J-M la batería guardaba
`AMPUSER/<ext>/device=PJSIP/<ext>` + `DEVICE/PJSIP/<ext>/dial`, que marca pero
deja los hints vacíos; el fixture borra esas claves antiguas. Con hints reales
600 está en uso durante su propia llamada, así que la entrada del IVR (F)
apunta a 601: `600 → ext-local,600` daría BUSY. El resto:
ringgroup 800 (`grplist 600`), queue 800 con `cron_random=true`/
`cron_schedule=annually` (valida TD-32 en runtime) y miembro estático 601,
IVR 1 con entrada `1 → ext-local,601,1`, paging 8001, sala meetme 8999 y
miscapp 6777+featurecode; para G-M, device/user/sip 602 (mismas opciones que
600/601), troncal `Battery carrier`, ruta `BatteryOut` (ver arriba) y ruta
entrante `Battery DID` (`core_did_add()`/`core_did_del()`).

La limpieza final revierte todo lo anterior **excepto** el contacto registrado
de 600 y los devices/users/sip 600+601 (estado de laboratorio preexistente), que
se dejan para la sesión padre (sin claves AstDB). 602, la troncal, la ruta de
prueba y la ruta entrante sí se borran (con sus marcas); el miembro de la cola
sale con la cola 800. El nivel de verbose del núcleo vuelve a 0 y el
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
  `pjsip_custom.conf` y se retira en la limpieza) y puertos sipp
  15060-15062/15070 (UAS) y 16060-16076 (UAC; J-M: 16068, 16070, 16072,
  16074, 16076).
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
troncal `batt-carrier` sin nombre `Battery carrier`, un patrón `0055501990`
de otra ruta y una ruta entrante `0044401230` sin descripción `Battery DID`). La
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

## Identificación de troncales sin autenticación (J0)

Una troncal PJSIP que no autentica la entrada (`authentication` none u
outbound) se genera con `identify_by=ip`: solo su `match` la identifica. Antes
también se identificaba por usuario (`endpoint_identifier_order`
ip,username,anonymous) y un INVITE desde cualquier IP con `From: <troncal>`
entraba por `from-trunk`. J0 envía ese INVITE suplantado desde sipptest
(172.31.0.50) y exige el rechazo; J llama como el operador real desde un sipp
efímero en la red del lab con IP fija `172.31.0.60`, que es el `match` de la
troncal `batt-carrier`. Sin el fix, J0 falla (el INVITE llegaba a
`0044401230@from-trunk`).

