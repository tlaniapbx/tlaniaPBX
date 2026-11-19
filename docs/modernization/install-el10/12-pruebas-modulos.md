# Paso 12: pruebas funcionales de todos los módulos web

Las mismas baterías que valida el laboratorio Docker, ejecutadas en el servidor
real (`docker/tests/gui_functional_a.sh` y `gui_functional_b.sh`, la parte que corre
dentro del equipo), como `admin`:

- **A:** framework (usuarios, grupos, permisos, preferencias, sesión, utilidades),
  system (dashboard, red y DHCP solo validación, ping, apagado solo validación,
  hardware, canal beta, respaldo/restauración, fecha y hora, moneda), pbx (alta
  masiva, QR, voicemail, monitoreo, conferencias, CLI, editor de archivos,
  grabaciones) y my_extension.
- **B:** reports, security (+portknock, geoip), agenda, email_admin (+packetbl),
  endpointconfig2, storage, extras, prosody-auth y panel-issabel5.

Cada petición falla con un código HTTP inesperado, el formulario de login, texto de
error PHP/SQL o líneas nuevas de error en los logs de PHP-FPM, Apache o issabelPBX.
Los datos de prueba llevan la marca `GUITEST` y se borran al terminar.

## Adaptación al servidor real

- Contraseñas en un archivo `0600` (`test.env`, generado de `credentials.txt` y
  `/etc/issabel.conf`), no en la línea de comandos: el login usa
  `--data-urlencode input_pass@-` y MariaDB `MYSQL_PWD` (corregido también en las
  baterías del laboratorio).
- Partes que en un servidor real serían destructivas ya estaban hechas para no
  aplicarse: red, DHCP y apagado solo validan formularios; fecha y hora guarda la
  zona actual; el ciclo de activar/desactivar el firewall se salta si ya está
  activo; portknock protege solo `eth0` y, si la interfaz no existe (aquí: `ens18`,
  `ens19`), esa parte se omite.

```sh
cd /root/issabel-install && ./runfunc.sh
```

## Primera vuelta: 6 fallos (A 359/360, B 464/469)

| Fallo | Causa | Corrección |
|---|---|---|
| `wk_save` (Seguridad → Claves débiles) | `UPDATE sip ... WHERE id = ?` con el id enlazado como número (paloDB convierte las cadenas numéricas a entero); con una troncal PJSIP en la tabla `sip` (`pjsip-1`), MariaDB en modo estricto rechaza: `SQLSTATE[22007]: 1292 Truncated incorrect DECIMAL value: 'pjsip-1'` | security 5.0.0-8: `WHERE id = CAST(? AS CHAR)`. Lo mismo en la actualización `iax` de la carga masiva (pbx 5.0.0-11) |
| `betachannel: result true` | El repositorio beta `issabel-cinco-beta` estaba en `Issabel5.repo` (EL8), que el framework ya no instala; desactivarlo fallaba | system 5.0.0-17: desactivar un repositorio inexistente ya es el estado pedido; activarlo informa que no está configurado |
| `acc_export_has` | La exportación CSV de cuentas de correo ahora entrecomilla cada celda (RFC 4180) y la prueba esperaba el formato anterior | Prueba actualizada |
| `pkif_save_persist`, `pkif_list_has` | La prueba protege `eth0`, que no existe en este servidor | Prueba: se omite si no hay `eth0` (proteger una interfaz real cortaría su tráfico) |

Reproducción del error de MariaDB (en una transacción revertida):

```sql
UPDATE sip SET data=data WHERE id=7999 AND keyword='secret';
-- ERROR 1292 (22007): Truncated incorrect DECIMAL value: 'pjsip-1'
UPDATE sip SET data=data WHERE id=CAST(7999 AS CHAR) AND keyword='secret';
-- OK
```

## Segunda vuelta (con las correcciones desplegadas)

```
A: RESUMEN: PASS=360 FAIL=0 SKIP=1
B: RESUMEN: PASS=456 FAIL=0
```

Omitidos: conferencia con participante en vivo (falta el plan de marcado de prueba
`600@test` del laboratorio), ciclo activar/desactivar del firewall (ya estaba
activo), interfaz de portknock (no hay `eth0`) y "PDF exports need TCPDF" (la
condición de la prueba busca el paquete `php-tcpdf`; TCPDF va incluido en el
framework: revisar).
