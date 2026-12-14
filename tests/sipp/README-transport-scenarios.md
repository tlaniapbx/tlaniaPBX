# Batería de transporte, seguridad PJSIP y AMI

`transport_scenarios.sh` cubre el transporte y la seguridad de PJSIP
(TLS, SRTP, WebRTC) y la seguridad de AMI con tráfico real contra el proyecto compose
dedicado `tlania-runtime` (`docker/tests/runtime-compose.yaml`): Asterisk 24,
solo PJSIP, PHP 8.4, Debian 13.

Resultado de referencia (última medición registrada; repítala en su entorno): **27 PASS / 3 FAIL / 2 INFO**, idempotente (dos
ejecuciones seguidas dan el mismo resultado). Los 3 FAIL son defectos del
producto (ver abajo); los INFO son funciones que el producto no soporta o que
sipp no puede comprobar.

## Escenarios y evidencia

| # | Escenario | Método | Evidencia de PASS |
|---|-----------|--------|-------------------|
| T0a | HTTPS por defecto | PEM combinado (cert+clave, CN `tlania-transport-lab`) en `/etc/asterisk/keys/asterisk.pem`, la ruta por defecto de `HTTPSCERTFILE`; `retrieve_conf` | `tlsenable=yes` en `http_additional.conf` |
| T0b | TLS PJSIP por defecto | el mismo PEM, sin tocar PJSIP Settings | `[transport-tls]` en `pjsip_transport_additional.conf` (**FAIL: defecto 1**) |
| T0c | método TLS por defecto | fila `certfile` de PJSIP Settings, sin fila `method` (lo que siembra la instalación); `openssl s_client` a :5067 con la CA de prueba | el servidor presenta el certificado y la cadena verifica (**FAIL: defecto 2**) |
| T0d-f | TLS tras guardar PJSIP Settings | filas `certfile=/etc/asterisk/keys/asterisk.pem` y `method=tlsv1_2` (los valores por defecto de la página) | `transport-tls` con `method=tlsv1_2`, `cert_file`/`priv_key_file` = el PEM, escuchando en :5067; HTTPS en :8089; endpoints 650-652 cargados |
| T1 | REGISTER por TLS | `tls_register.xml` con `sipp -t l1 -tls_ca <CA>` (sipp verifica el certificado del servidor) como 650 (`transport=transport-tls`) | contacto `650/sip:650@172.31.0.50:17060;transport=TLS` mientras el flujo está abierto |
| T2 | llamada por TLS | `tls_call.xml` (RTP/AVP) 650 → `*43` (eco) | sipp exit 0 (401 → INVITE con auth → 200 → BYE) + `Answer()` en `full` + ≥100 paquetes RTP TX en 3 s (`pjsip show channelstats`) + `CHANNEL(pjsip,secure)=1` y `CHANNEL(rtp,secure,audio)=0` por AMI GetVar |
| T3 | UDP contra el endpoint TLS | `tls_register.xml` con `-t u1` a :5060 | INFO: **no soportado** (ver abajo) |
| S1 | SDES-SRTP | 651 con `media_encryption=sdes`; `srtp_call.xml` ofrece `RTP/SAVP` + `a=crypto:1 AES_CM_128_HMAC_SHA1_80` por TLS a `*43` | el 200 responde `RTP/SAVP` con su propia `a=crypto` (los `ereg check_it` del escenario lo exigen) + `CHANNEL(rtp,secure,audio)=1` + ≥100 paquetes RTP TX en 3 s |
| S2 | SRTP obligatorio | `tls_call.xml` (RTP/AVP sin `a=crypto`) como 651 | `488 Not Acceptable Here` + `651: Couldn't negotiate stream` en `full` |
| W1 | config WebRTC | device 652 con los valores por defecto del tipo "PJSIP WebRTC Device" | `pjsip show endpoint 652`: `transport-wss`, `media_encryption=dtls`, `ice_support`, `use_avpf`, `rtcp_mux`, `dtls_cert_file` = el PEM; `http show status`: HTTPS en 0.0.0.0:8089 y `/ws` |
| W2 | REGISTER por WS y WSS | `tls_register.xml` con `-t w1 -ws_path /ws` a :8088 y `-t x1` a :8089 | sipp exit 0, 200 con `Via: SIP/2.0/WS` / `WSS` y contacto de 652 en el puerto local de cada uno |
| W3 | INVITE WebRTC | `ws_call.xml` por WSS: `UDP/TLS/RTP/SAVPF`, `a=fingerprint`, `a=setup:actpass`, ICE, `a=rtcp-mux` | 200 con `UDP/TLS/RTP/SAVPF`, `a=ice-ufrag`, `a=rtcp-mux` y una `a=fingerprint:SHA-256` igual a la huella del certificado instalado (`openssl x509 -fingerprint -sha256`) |
| W4 | medio WebRTC | — | INFO: **no comprobable** (sipp no tiene pila DTLS/ICE) |
| A0 | usuario AMI de solo lectura | `manager_add()` del módulo manager con todas las casillas de lectura y ninguna de escritura, `permit 127.0.0.1/32` | `[batt_ami_ro]` en `manager_additional.conf` y `write perm: <none>` en `manager show user` |
| A1 | autenticación | `ami_client.php raw` (socket propio) con el secret bueno y uno erróneo | `Authentication accepted` + `Ping: Success`; `Authentication failed` + `127.0.0.1 failed to authenticate as 'batt_ami_ro'` en `full` |
| A2 | permisos | el mismo usuario ejecuta `Command`, `Originate`, `CoreStatus` | `Permission denied` en las tres y ningún canal `Local/*43` originado |
| A3 | filtrado de eventos | Login con `Events: on`, `system` y `off` mientras un `channel originate` | `on`: eventos de clase call (`Newchannel`…); `system`: ninguno de llamada; `off`: 0 |
| A3b | claves de cola retiradas | cola 851 con `eventwhencalled=yes` y `eventmemberstatus=yes` en `queues_details` | `queues_additional.conf` sin esas claves (eliminadas en Asterisk 12) y `queue show 851` cargada sin avisos |
| A4a-b | reinicio de Asterisk | `ami_client.php restart`: `$astman` del bootstrap del framework conectado, `systemctl restart asterisk` | el siguiente `Command` reconecta y responde; `retrieve_conf` sale 0 |
| A4c | Asterisk parado | `ami_client.php down`: `systemctl stop asterisk` con `$astman` conectado | `Command` devuelve `false` sin error fatal y reconecta al volver (**FAIL: defecto 3**) |
| A4d | tras parar/arrancar | `retrieve_conf` | exit 0 |

## Defectos del producto encontrados

1. **`certtfile` (T0b)** — `sipsettings/install.php:100,120-123` siembra la
   clave `certtfile` en `pjsipsettings`, pero la página
   (`sipsettings/page.pjsipsettings.php:106`) y el generador
   (`core/functions.inc.php:493`) usan `certfile`. Sin esa fila el generador
   usa `asterisk.pem` + `asterisk.key` por separado
   (`core/functions.inc.php:525-536`) y, si la clave separada no existe, no
   emite `[transport-tls]` sin avisar, aunque la página muestre
   `certfile=/etc/asterisk/keys/asterisk.pem` y HTTPS ya funcione con ese mismo
   PEM. Arreglo: sembrar `certfile` y migrar (`UPDATE pjsipsettings SET
   keyword='certfile' WHERE keyword='certtfile'`).
2. **TLS sin `method` (T0c)** — la instalación no siembra `method`; la página
   asume `tlsv1_2` (`sipsettings/page.pjsipsettings.php:18,161`) pero hasta que
   alguien pulsa Submit el generador no emite `method=`
   (`core/functions.inc.php:490`) y pjproject usa su método por defecto, que
   OpenSSL 3 puede rechazar: `SSL routines::no protocols available` en `full`
   y ningún cliente completa el handshake.
   Arreglo: sembrar `method=tlsv1_2` en la instalación o emitir
   `method=tlsv1_2` en el generador cuando no hay fila.
3. **php-asmanager con Asterisk parado (A4c)** — en
   `framework/amp_conf/htdocs/admin/libraries/php-asmanager.php`, tras un
   `connect()` fallido `$this->socket` es `false`; el siguiente intento del bucle
   de reconexión (`:229`) llama a `disconnect()` (`:396-399`) → `Logoff()` →
   `send_request()` → `fwrite(false, …)` (`:222`), que en PHP 8 lanza
   `TypeError` y mata el proceso (`PHP Fatal error: Uncaught TypeError:
   fwrite(): Argument #1 ($stream) must be of type resource, false given`) en
   vez de devolver `false`. Afecta a cualquier uso de `$astman` (GUI, Apply
   Config, crons, AGI) mientras Asterisk está parado o reiniciándose despacio.
   Arreglo: en `send_request()` tratar `!is_resource($this->socket)` como
   respuesta `false` sin escribir, y en `disconnect()` hacer `logoff()`/`fclose()`
   solo si `is_resource($this->socket)`, dejando `$this->socket = false`.
   Si Asterisk ya ha vuelto cuando llega el comando (A4a), la reconexión
   funciona (con un `PHP-NOTICE fwrite(): … Broken pipe` en `tlaniapbx.log`).

## No soportado / no comprobable

- **Restricción de transporte de entrada (T3)**: en PJSIP la opción
  `transport` del endpoint solo elige el transporte de las peticiones
  salientes; Asterisk 24 no tiene una opción por endpoint que rechace
  REGISTER/INVITE llegados por otro transporte, e TlaniaPBX no ofrece otro
  control (el "TLS Only" de `core/functions.inc.php:9014` es del dispositivo
  chan_sip, que no existe en Asterisk 21+). Un endpoint TLS acepta el mismo
  usuario/secret por UDP en claro: la prueba lo registra como INFO con el
  contacto UDP obtenido.
- **Medio WebRTC (W4)**: sipp no implementa DTLS ni ICE, así que no se puede
  completar el handshake DTLS-SRTP ni enviar medio. Se prueba la señalización
  WS/WSS y que Asterisk contesta la oferta WebRTC con DTLS (huella del
  certificado del producto), ICE y rtcp-mux.
- **`eventfilter` por usuario AMI**: el módulo manager solo gestiona nombre,
  secret, deny/permit y clases read/write; el filtrado probado (A3) es el de
  clases y la cabecera `Events:` del Login.
- El certificado del transporte TLS se valida con `-tls_ca` en sipp; Asterisk
  no exige certificado de cliente (`verify_client` no lo genera el producto).

## Fixtures y limpieza

- **Certificado**: CA efímera y certificado de servidor (SAN `IP:172.31.0.10`)
  generados con `openssl` dentro del contenedor pbx (`/tmp/tlslab`, sin claves
  de la CA tras firmar); se instala el PEM combinado en
  `/etc/asterisk/keys/asterisk.pem` (si el directorio no existía se marca con
  `.transport-lab-dir` y se borra al final). La CA se copia a sipptest
  (`/tmp/tlslab-ca.pem`).
- **PJSIP Settings**: filas `certfile` y `method` de `pjsipsettings` con
  `seq=97` (la marca); la limpieza borra solo esas.
- **Dispositivos 650-652**: `core_devices_add()` con los campos `devinfo_*`
  que envía el formulario (descripción `transport-lab`), sin fila `mailbox`
  (evita NOTIFY MWI a los clientes); se borran con `core_devices_del()`.
- **AMI**: `manager_add()`/`manager_del()` (`batt_ami_ro`, permit
  `127.0.0.1/255.255.255.255`, write vacío) y cola 851 (`Transport Q`).
- **Preflight**: aborta (exit 2) sin tocar nada si los devices/users/sip
  650-652, filas `certfile`/`method` sin la marca, el manager `batt_ami_ro`, la
  cola 851, un `asterisk.pem` con otro CN o un `asterisk.key` ya existen
  (comparaciones NULL-safe `<=>`).
- El escenario A reinicia y para Asterisk: además de limpiar el listener TLS
  :5067 que `res_pjsip` mantiene hasta el reinicio aunque el transporte se
  quite de la configuración, la limpieza arranca Asterisk siempre (también
  desde el `trap` si la batería se interrumpe) y el chequeo final exige que no
  queden listeners en :5067 ni :8089.
- La clave root de MariaDB se lee y se usa dentro del contenedor.

## Convenciones aprendidas

- Asterisk guarda el contacto registrado por WSS como `transport=ws`
  (minúsculas): la prueba distingue WS y WSS por el puerto local y por el `Via`
  del 200.
- Asterisk retira el contacto de un flujo TLS/WS en cuanto se cierra la
  conexión: `tls_register.xml` mantiene la conexión 4 s tras el 200 y la
  batería comprueba el contacto durante esa pausa.
- `pjsip show channelstats` deja vacía la columna BridgeId si el canal no está
  en un bridge (llamada a `*43`): `pjsip_stat` cuenta las columnas desde la del
  canal.
- `openssl s_client` imprime `Verify return code: 0` también cuando el
  handshake falla: T0c exige además el `subject` del certificado presentado.
- Para comprobar el cifrado del medio en Asterisk 24 se usa
  `CHANNEL(rtp,secure,audio)` y `CHANNEL(pjsip,secure)` (AMI GetVar);
  `CHANNEL(secure_media)` no existe en chan_pjsip y devuelve vacío.
- Las acciones AMI se autorizan contra los permisos **write**: un usuario sin
  write solo puede `Ping`/`Login`/`Logoff` (`CoreStatus` también se deniega).
- El 5060 del PBX solo se usa en T3 (UDP desde el contenedor sipptest, que no
  pasa por el DNAT del host); TLS va al 5067 (`tlsbindport` por defecto) y
  WS/WSS al 8088/8089 del servidor HTTP de Asterisk. Puertos sipp: 17060-17076.

## Uso

```sh
cd tests/sipp
DOCKER="sudo docker" ./transport_scenarios.sh
```

Requiere `tlania-runtime-pbx-1` e `tlania-runtime-sipptest-1` en ejecución
(sipp `v3.8.0-TLS-PCAP`, con TLS y WebSocket). Código de salida = número de
comprobaciones fallidas.
