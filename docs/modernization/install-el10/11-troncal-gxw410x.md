# Paso 11: troncal PJSIP con un gateway FXO Grandstream GXW410x

Prueba con un gateway real: Grandstream **GXW410x** (4 líneas FXO, firmware
1.4.1.5) en `172.16.20.160`. Su cuenta 1 (`trunk1`) da servicio a otra central
(`172.16.20.1`) y **no se toca**; la cuenta 2 (`trunk2`, canal/línea 2) se registra
en el Issabel nuevo (`172.16.20.122`, interfaz `ens19`).

## Configuración de partida (chan_sip, en la otra central)

```
type=friend          username=trunk1   host=172.16.20.160
fromuser=trunk1      fromdomain=172.16.20.160   context=from-pstn
dtmfmode=rfc2833     canreinvite=no    transport=udp   qualify=yes
insecure=port,invite disallow=all      allow=ulaw&alaw&gsm
nat=yes              directmedia=no
```

## Equivalencia en PJSIP (Conectividad → Troncales → Add PJSIP Trunk)

| chan_sip | Campo de la troncal PJSIP | Valor |
|---|---|---|
| nombre | Trunk Name / Channel ID | `trunk2` |
| `type=friend` + el gateway se registra | Authentication / Registration | `Inbound` / `Receive` |
| `username`, `secret` | Username / Secret | `trunk2` / contraseña propia |
| `context=from-pstn` | Context | `from-pstn` |
| `dtmfmode=rfc2833` | DTMF Mode | `rfc4733` (mismo método, nombre actual) |
| `nat=yes` | RTP Symmetric / Rewrite Contact | `yes` / `yes` |
| `directmedia=no` / `canreinvite=no` | Direct Media | `no` |
| `allow=ulaw&alaw&gsm` | Codecs | ulaw, alaw, gsm |
| `qualify=yes` | Qualify Frequency | `60` |
| `fromuser` / `fromdomain` | From User / From Domain | `trunk2` / `172.16.20.160` |
| `host=` | SIP Server | (vacío: el gateway se registra) |

Luego **Apply Config**. Verificación:

```sh
asterisk -rx "pjsip show endpoint trunk2" | grep -E "context|allow|direct_media"
asterisk -rx "pjsip show aor trunk2" | grep max_contacts      # 1
```

Automatizar la GUI de issabelPBX con `curl` requiere la cabecera `Referer` del
mismo sitio (`-e https://<servidor>/admin/config.php`): la GUI se protege de CSRF
con `CHECKREFERER` y descarta en silencio un POST sin ella.

### Corregido en issabelPBX 2.12.0-9

Una troncal `Receive` sin servidor ni `match` generaba una sección `identify` vacía
y Asterisk registraba en cada recarga:

```
ERROR res_pjsip_endpoint_identifier_ip.c: Identify 'trunk2' is not configured to match anything.
```

Ahora esa sección no se genera (con `match` se mantiene).

## Gateway: cuenta 2

Respaldo previo de las páginas de configuración (`config_a2*.htm`,
`config_ch_uid.htm`). Valores originales de la cuenta 2: activa, `SIP Server` y
`Outbound Proxy` = `172.16.20.1`, usuario y autenticación `trunk2`.

Cambios (solo estos campos; en el formulario de usuarios están las contraseñas de
las 4 cuentas, que la página muestra vacías, y enviarlo completo borraría la de la
cuenta 1):

| Página | Campo | Valor |
|---|---|---|
| Accounts → Account 2 | `P402` SIP Server | `172.16.20.122` |
| Accounts → Account 2 | `P403` Outbound Proxy | `172.16.20.122` |
| Accounts → SIP User ID | `P3121` Authenticate Password (cuenta 2) | contraseña de `trunk2` |

```sh
curl -c j -b j --data-urlencode P2@archivo_clave_admin --data Login=Login --data gnkey=0b82 http://172.16.20.160/dologin.htm
curl -b j -e http://172.16.20.160/config_a2.htm --data P402=172.16.20.122 --data P403=172.16.20.122 \
     --data gnkey=0b82 http://172.16.20.160/update.htm
curl -b j -e http://172.16.20.160/config_ch_uid.htm --data-urlencode P3121@archivo_clave_trunk2 \
     --data gnkey=0b82 http://172.16.20.160/update.htm
```

Comprobado después: cuenta 1 sigue en `172.16.20.1`; cuenta 2 en `172.16.20.122`.

El GXW410x (firmware 1.4.1.5) **no aplica los cambios de una cuenta SIP hasta
reiniciarse**: sin reinicio no envía ningún REGISTER al servidor nuevo
(`tcpdump -n -i ens19 udp port 5060 and host 172.16.20.160` → 0 paquetes).

## Prueba de marcado sin reiniciar el gateway (2026-11-18)

El GXW4104 escucha cada cuenta en su propio puerto (SIP OPTIONS desde el servidor):
5060 = cuenta 1, **5062 = cuenta 2**, 5064, 5066, 5068 (`User-Agent: Grandstream
GXW4104 (HW 2.3) 1.4.1.5`). Mientras la cuenta 2 no se registra, Asterisk puede
llamar a esa cuenta con la URI explícita, usando la configuración de la troncal:

```sh
asterisk -rx "pjsip set logger host 172.16.20.160"
asterisk -rx "channel originate PJSIP/trunk2/sip:5550100@172.16.20.160:5062 application Playback hello-world"
```

Resultado:

```
INVITE sip:5550100@172.16.20.160:5062 SIP/2.0
SIP/2.0 100 Trying
SIP/2.0 180 Ringing
SIP/2.0 200 OK
PJSIP/trunk2-00000000 answered
Playing 'hello-world.gsm'
BYE sip:trunk2@172.16.20.160:5062 SIP/2.0
SIP/2.0 200 OK
```

CDR en `asteriskcdrdb.cdr`: `ANSWERED`, duración 10 s. La salida por la línea 2
del gateway funciona desde el Issabel nuevo sin tocar la cuenta 1.

## Reinicio del gateway y registro

Con autorización (corta la cuenta 1 durante el reinicio): Maintenance → Reboot, o
`curl -b j http://172.16.20.160/rs.htm`. A los ~28 s:

```
asterisk -rx "pjsip show contacts"
  Contact:  trunk2/sip:trunk2@172.16.20.160:5062   Avail   2.189
asterisk -rx "pjsip show endpoint trunk2"
 Endpoint:  trunk2   Not in use   0 of inf
```

El estado del gateway muestra `Account 2 "trunk2" Registered: Yes`; la cuenta 1
sigue como estaba (apunta a `172.16.20.1`, que la usa sin registro).

## Prueba de audio en ambos sentidos (eco, 60 s, grabada)

`Playback hello-world` cuelga apenas termina el mensaje (en el teléfono se oye que
"se corta"). Para probar la troncal de verdad se usa un contexto de prueba en
`/etc/asterisk/extensions_custom.conf` (archivo propio del administrador, no lo
reemplaza `install_amp`):

```
; Issabel install test: two-way audio check through a trunk (echo test, 60 s max, recorded)
[issabel-test-echo]
exten => s,1,Answer()
 same => n,Set(TIMEOUT(absolute)=60)
 same => n,MixMonitor(/var/spool/asterisk/monitor/test-echo-${UNIQUEID}.wav)
 same => n,Playback(demo-echotest)
 same => n,Echo()
 same => n,Hangup()
```

```sh
asterisk -rx "dialplan reload"
asterisk -rx "channel originate PJSIP/trunk2/sip:5550100@172.16.20.160:5062 extension s@issabel-test-echo"
asterisk -rx "pjsip show channelstats"      # durante la llamada
```

Resultado (2026-11-18 21:58):

```
trunk2-00000001  00:00:21  ulaw  Receive 659 / 0 lost / jitter 0   Transmit 627 / 0 lost
CDR: ANSWERED, duration 68, billsec 59
test-echo-<uniqueid>.wav: 59.96 s, RMS amplitude 0.0949, maximum 0.9186 (audio real, no silencio)
```

El teléfono llamado escucha las instrucciones del eco y su propia voz: audio en los
dos sentidos por la línea 2 del gateway, códec ulaw, sin pérdida de paquetes.
