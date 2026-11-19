# Paso 8: reinicio y servicios

`dnf` habilita pero no inicia algunos servicios (prosody, fail2ban, cyrus-imapd,
postfix). El reinicio comprueba que todo arranca solo:

```sh
systemctl reboot
# después:
systemctl is-system-running          # running
systemctl --failed                    # (vacío)
systemctl is-active asterisk mariadb httpd php-fpm prosody fail2ban cyrus-imapd \
    postfix issabel-portknock issabel-firewall      # todos active
```

## `issabel-firstboot` fallaba con SIGHUP

Hasta issabel-firstboot 5.0.0-5 el servicio hacía `chvt 2` y mostraba los diálogos
en `tty2`. Al cambiar de terminal, logind arranca un getty en `tty2` cuyo
`vhangup` mataba el servicio al segundo:

```
issabel-firstboot.service: Main process exited, code=killed, status=1/HUP
issabel-firstboot.service: Failed with result 'signal'.
```

En una instalación con consola, los diálogos de contraseñas nunca aparecían.
Corregido en 5.0.0-6: los diálogos corren en `tty1` antes del login
(`Before=getty@tty1.service`, como `initial-setup`), sin `chvt`. Con las
contraseñas ya definidas (paso 6) termina enseguida:

```
systemd[1]: Starting issabel-firstboot.service...
systemd[1]: issabel-firstboot.service: Deactivated successfully.
systemd[1]: Finished issabel-firstboot.service.
```
