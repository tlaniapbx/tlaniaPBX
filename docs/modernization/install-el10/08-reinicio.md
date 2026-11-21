# Paso 8: reinicio y servicios

`dnf` habilita pero no inicia algunos servicios (prosody, fail2ban, cyrus-imapd,
postfix). El reinicio comprueba que todo arranca solo:

```sh
systemctl reboot
# después:
systemctl is-system-running          # running
systemctl --failed                    # (vacío)
systemctl is-active asterisk mariadb httpd php-fpm prosody fail2ban cyrus-imapd \
    postfix tlania-portknock tlania-firewall      # todos active
```

## `tlania-firstboot` fallaba con SIGHUP

Hasta tlania-firstboot 5.0.0-5 el servicio hacía `chvt 2` y mostraba los diálogos
en `tty2`. Al cambiar de terminal, logind arranca un getty en `tty2` cuyo
`vhangup` mataba el servicio al segundo:

```
tlania-firstboot.service: Main process exited, code=killed, status=1/HUP
tlania-firstboot.service: Failed with result 'signal'.
```

En una instalación con consola, los diálogos de contraseñas nunca aparecían.
Corregido en 5.0.0-6: los diálogos corren en `tty1` antes del login
(`Before=getty@tty1.service`, como `initial-setup`), sin `chvt`. Con las
contraseñas ya definidas (paso 6) termina enseguida:

```
systemd[1]: Starting tlania-firstboot.service...
systemd[1]: tlania-firstboot.service: Deactivated successfully.
systemd[1]: Finished tlania-firstboot.service.
```
