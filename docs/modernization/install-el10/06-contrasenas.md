# Paso 6: contraseñas iniciales

`issabel-admin-passwords` define la contraseña de `root` de MariaDB y la del
usuario web `admin` (también la del admin de issabelPBX y la de la AMI).

Hay dos formas:

- **En la consola del servidor:** al reiniciar, el servicio `issabel-firstboot`
  muestra los diálogos en la terminal 2 (`issabel-admin-passwords --init`).
- **Sin consola (SSH, automatizado):** `--cli init`. Las contraseñas se pasan por el
  entorno (`ISSABEL_MARIADB_PASSWORD`, `ISSABEL_ADMIN_PASSWORD`, desde
  issabel-firstboot 5.0.0-5) para que no aparezcan en `ps`. Solo se aceptan
  letras, números, espacios y `.@=_!-`.

```sh
cd /root/issabel-install
umask 077
gen() { tr -dc 'A-Za-z0-9' < /dev/urandom | head -c 20; }
printf 'ISSABEL_MARIADB_PASSWORD=%s\nISSABEL_ADMIN_PASSWORD=%s\n' "$(gen)" "$(gen)" > credentials.txt
set -a; . ./credentials.txt; set +a
/usr/bin/issabel-admin-passwords --cli init
```

`credentials.txt` (0600, solo root) guarda las contraseñas generadas. Salida:

```
Updating IssabelPBX admin password
Updating Asterisk Manager Interface password
Updating Issabel admin password
Restarting amportal...
Restarted
```

## Verificación del login web

La contraseña se lee de un archivo (`input_pass@archivo`), no de la línea de
comandos:

```sh
W=$(mktemp -d); J=$W/jar
sed -n 's/^ISSABEL_ADMIN_PASSWORD=//p' credentials.txt | tr -d '\n' > $W/pw
curl -sk -c $J -b $J -o /dev/null https://localhost/
curl -sk -c $J -b $J -o /dev/null --data-urlencode input_user=admin \
     --data-urlencode input_pass@$W/pw --data-urlencode submit_login= https://localhost/index.php
curl -sk -b $J -o $W/p.html https://localhost/index.php; grep -q Logout $W/p.html && echo LOGIN_OK
rm -rf $W
sqlite3 /var/www/db/acl.db "select name, substr(password_hash,1,21), length(md5_password) from acl_user"
# admin|pbkdf2_sha256$600000$|0   (hash con sal; sin MD5)
grep -c '^mysqlrootpwd=' /etc/issabel.conf    # 1
```
