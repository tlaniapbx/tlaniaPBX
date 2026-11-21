# Batería de pruebas en un servidor real

Pruebas de punta a punta de un Tlania modernizado **instalado en un servidor**
(AlmaLinux 10, SELinux enforcing), no en Docker. Se ejecutan desde otra máquina por
SSH; todo corre en el servidor bajo `$TLANIA_INSTALL_DIR/t45` (por defecto
`/root/tlania-install/t45`; en un servidor instalado antes del cambio de nombre y aún no
migrado, exporte `TLANIA_INSTALL_DIR` con el directorio de trabajo anterior).

Requisitos: el servidor instalado según `docs/modernization/install-el10/` (deja
`$TLANIA_INSTALL_DIR/{credentials.txt,web.sh}`), `sshpass` en la máquina local y,
para la prueba de portknock, `go` (opcional).

```sh
export SSHPASS='<contraseña ssh/sudo>'   # nunca en la línea de comandos
VM=<ip-del-servidor> VMUSER=<usuario-con-sudo> ./vm.sh            # etapas por defecto
VM=... ./vm.sh setup 00 01 11 09 10                               # servicios (etapa 11)
VM=... PSTN=1 PSTN_NUMBER=<número> TRUNK=<troncal> T05=outbound ./vm.sh setup 00 01 02 04 05 09
# la troncal debe poder marcar: con servidor (el contacto del AOR). Una troncal solo de entrada, como trunk2 (la pasarela se
# registra con nosotros), no marca ("Could not create dialog to invalid URI"). gw160: autenticación none, registro none,
# servidor = IP de la pasarela, identificada por IP
```

| Etapa | Contenido |
|---|---|
| setup | Compila SIPp 3.7.3 en el servidor (EPEL 10 no trae `sipp`) |
| 00 | Línea base, marca del log de auditoría |
| 01 | Extensiones GUITEST 7901-7903 y 7905-7907 creadas por la GUI de tlaniaPBX (7904 queda libre para un teléfono físico: `PHONE_EXT`, que ninguna etapa crea, cambia ni borra) |
| 02 | Registro con autenticación y rechazo de clave errónea |
| 03 | Llamada interna, CDR/CEL y grabación |
| 04 | Objetos por la GUI: grupo, cola, conferencia, IVR, anuncio, horarios, día/noche, DISA, callback, sígueme, paginación, ruta saliente GUITEST-OUT... |
| 05 | Escenarios de telefonía (`T05="ivr paging ..."` limita); `outbound` hace UNA llamada real solo con `PSTN=1` y `PSTN_NUMBER` |
| 06 | TLS, SRTP, WebRTC (WSS), AMI, IAX2 |
|  — | `webrtc/run.sh` (en tu máquina, no en la VM): WebRTC con un navegador real, registra la 7906 por WSS y llama al `*43` comprobando ICE y DTLS-SRTP; necesita chromium y node, y las etapas `00 01` hechas |
| 09 | Limpieza: borra todo lo GUITEST por la GUI y verifica que no quede nada |
| 10 | SELinux: rechazos AVC nuevos desde la etapa 00 (deben ser 0) |
| 11 | Servicios (`T11="xmpp_pk mail fw f2b backup reports agenda endpoint panel rec"`) |

**Fax (TD-17), aparte:** el módulo `fax` no se empaqueta todavía (TD-55). `fax_td17.sh <árbol tlaniaPBX>`
(como root en el servidor, con las extensiones GUITEST de la etapa 01) lo instala temporalmente,
manda un fax real (SendFAX → ReceiveFAX por canales Local) con un identificador de llamada que
contiene `$(...)` y comillas invertidas, y comprueba que `fax2mail.php` corre sin ejecutar nada;
al salir deja todo como estaba.


No toca la troncal indicada en `TRUNK`, la ruta entrante DID 400 ni
`[tlania-test-echo]`, no reinicia nada, no desactiva SELinux ni el firewall y no
cambia reglas de SSH/HTTP(S)/SIP. Las contraseñas se pasan por archivos 0600 o por la
entrada estándar, nunca como argumentos.

Resultado de referencia (2026-11-19): registro 5/5, llamada 3/3, telefonía 26/26,
transporte 13/13, servicios 171/171, 0 rechazos SELinux
(`docs/modernization/install-el10/12-pruebas-modulos.md`).
