# SELinux en modo enforcing (en curso)

Estado: el sistema corre en `enforcing`, con **solo** los dominios `httpd_t`
(Apache/PHP-FPM) y `asterisk_t` en modo permisivo mientras se construye la política
de Issabel (paso 4). Todos los rechazos de esos dominios se registran en
`/var/log/audit/audit.log`.

## Hallazgos

| Dominio | Qué necesita Issabel | Ejemplo de rechazo |
|---|---|---|
| `asterisk_t` | Escribir en sus directorios: solo con las etiquetas correctas (`restorecon`, paso 2) | `astdb.sqlite3: unable to open database file` |
| `httpd_t` | Escribir en `/var/www/html/var` (Smarty), `/var/www/db` (SQLite) | `denied { write } ... name="var" tcontext=httpd_sys_content_t` |
| `httpd_t` | Leer/escribir la configuración de Asterisk (`asterisk_etc_t`) | `scontext=httpd_t tcontext=asterisk_etc_t tclass=file` |
| `asterisk_t` | Leer archivos web (AGI y scripts en `httpd_sys_content_t`) | `scontext=asterisk_t tcontext=httpd_sys_content_t` |

## Comandos útiles

```sh
semanage permissive -l                      # dominios permisivos
semodule -DB                                # registrar también los dontaudit (volver: semodule -B)
grep denied /var/log/audit/audit.log | grep -o 'scontext=[^ ]* tcontext=[^ ]* tclass=[a-z_]*' \
    | sort | uniq -c | sort -rn | head
```
