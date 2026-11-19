# Paso 9: SELinux en modo enforcing

Issabel funciona con SELinux en `enforcing` desde issabel-framework 5.0.0-17, sin
dominios permisivos. Verificado en AlmaLinux 10.3 después de reiniciar: las 83
páginas del menú cargan sin errores y una llamada de prueba (`*43`, eco) genera su
CDR en MariaDB por ODBC.

## Diseño

| Proceso | Dominio | Por qué |
|---|---|---|
| Apache (`httpd`) | `httpd_t` (confinado) | Es la cara pública; solo sirve archivos y pasa PHP a PHP-FPM |
| PHP-FPM | `unconfined_service_t` | El código de Issabel ejecuta ayudantes como root con `sudo` (red, firewall, servicios, respaldos), escribe bases SQLite y la configuración de Asterisk |
| Asterisk | `unconfined_service_t` | Ejecuta AGI en PHP, sox, sendmail, ODBC y escribe en directorios de la web |
| MariaDB, sshd, postfix, prosody, cyrus... | sus dominios de la distribución | sin cambios |

Confinar PHP-FPM (`httpd_t`) o Asterisk (`asterisk_t`) exigiría permitirles casi
todo (ejecución de `sudo`, escritura en `/var/www`, `/etc/asterisk`...): un
confinamiento sin valor real y difícil de mantener.

| fail2ban | `fail2ban_t` (confinado) | Su ayudante de Issabel `/usr/libexec/issabel-f2b-nft` (`issabel_f2b_exec_t`) corre como servicio no confinado: guarda su estado en `/run` y registra los ataques como `asterisk` |
| prosody (XMPP) | `prosody_t` (confinado) | Solo puede leer `/var/www/db/acl.db` para autenticar con las contraseñas web |

## Qué hace el RPM `issabel-framework` (`%post`)

Si SELinux está habilitado:

```sh
semodule -i /usr/share/issabel/selinux/issabel.cil
semanage fcontext -a -t bin_t /usr/bin/php-fpm
semanage fcontext -a -t bin_t /usr/bin/asterisk
restorecon -F /usr/sbin/php-fpm /usr/sbin/asterisk
```

- En EL10 `/usr/sbin` y `/usr/bin` son rutas equivalentes para SELinux: las reglas
  se escriben con `/usr/bin` (con `/usr/sbin`, `semanage` responde
  `ValueError: ... está en conflicto con la regla de equivalencia '/usr/sbin /usr/bin'`).
- Un binario `bin_t` iniciado por systemd corre en `unconfined_service_t`.
- El módulo CIL `issabel` tiene una sola regla: Apache puede conectarse al socket
  de PHP-FPM. Sin ella la web responde 503:

  ```
  AH02454: FCGI: attempt to connect to Unix domain socket /run/php-fpm/www.sock (localhost:8000) failed
  avc: denied { connectto } ... scontext=httpd_t tcontext=unconfined_service_t tclass=unix_stream_socket
  ```

Desde issabel-framework 5.0.0-20 el módulo también:

- deja que `prosody_t` lea la base de usuarios web (sin esto todo login XMPP con
  credenciales de Issabel falla: `Cannot open /var/www/db/acl.db: unable to open
  database file`, `avc: denied { getattr } comm="prosody" path="/var/www/db/acl.db"`);
- define `issabel_f2b_exec_t` con una transición `fail2ban_t → unconfined_service_t`
  para el ayudante de baneo, y el `%post` etiqueta `/usr/libexec/issabel-f2b-nft`.
  Confinado, el ayudante no podía crear `/run/issabel-f2b-nft` ni ejecutar `runuser`.

Además (issabel-security 5.0.0-9) el ayudante corre PHP con `-dopcache.enable_cli=0`:
el opcache de CLI de Remi pedía memoria compartida que SELinux negaba (`Cannot create
lock - Permission denied`), PHP terminaba con error y **ningún baneo llegaba a
nftables**.

Verificación (fail2ban): `fail2ban-client set sshd banip 192.0.2.66` →
`nft list set inet issabel f2b_v4` contiene la IP; `unbanip` la quita.

Al desinstalar el paquete se quitan el módulo y las reglas de etiquetas.

Asterisk se instala antes que el framework (paso 2) y ya corre en `asterisk_t`: el
cambio de dominio aplica en su siguiente reinicio (`systemctl restart asterisk`, o
el reinicio del paso 8).

## Verificación

```sh
getenforce                                   # Enforcing
semanage permissive -l | grep -E 'httpd_t|asterisk_t' || echo "sin dominios permisivos de Issabel"
semodule -l | grep -x issabel                # issabel
ps -eo label,comm | grep -E 'php-fpm|asterisk$' | sort -u
# system_u:system_r:unconfined_service_t:s0 asterisk
# system_u:system_r:unconfined_service_t:s0 php-fpm
ps -eo label,comm | grep -w httpd | sort -u  # system_u:system_r:httpd_t:s0 httpd
```

Llamada de prueba y CDR:

```sh
asterisk -rx "channel originate Local/*43@from-internal application Wait 4"
P=$(sed -n 's/^mysqlrootpwd=//p' /etc/issabel.conf)
MYSQL_PWD="$P" mariadb -uroot -N -e \
  "select calldate,dst,disposition,billsec from asteriskcdrdb.cdr order by calldate desc limit 1"
# 2026-11-18 21:34:04  *43  ANSWERED  4
```

## Depuración

Durante la instalación se usaron dominios permisivos y el registro completo:

```sh
semanage permissive -a httpd_t       # quitar con: semanage permissive -d httpd_t
semodule -DB                         # registrar también los dontaudit; volver: semodule -B
grep denied /var/log/audit/audit.log | grep -o 'scontext=[^ ]* tcontext=[^ ]* tclass=[a-z_]*' \
    | sort | uniq -c | sort -rn | head
```

Ninguno de los dos queda activo en el sistema final.
