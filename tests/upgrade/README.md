# Prueba de actualización del RPM (`rpm_upgrade_test.sh`)

Comprueba que actualizar issabelPBX en el lugar (`dnf upgrade` de un RPM viejo
a uno nuevo) conserva los datos y la configuración del administrador.

```bash
tests/upgrade/rpm_upgrade_test.sh                       # DOCKER="sudo docker" por defecto
WORK=/ruta/logs KEEP=1 tests/upgrade/rpm_upgrade_test.sh # logs en WORK, contenedor sin borrar
OLD_REF=2ff60f56 tests/upgrade/rpm_upgrade_test.sh      # otra versión vieja
```

## Qué hace

1. **RPMs.** Exporta `OLD_REF` (por defecto `bca33d33`) y `NEW_REF` (por defecto
   `HEAD`) con `git archive` (no toca el árbol de trabajo) y los compila con
   `rpmbuild` en un contenedor descartable de `issabel/framework:alma10`. Si los
   dos spec tienen el mismo `Version-Release` (hoy ambos son `2.12.0-7`), sube el
   `Release` del NUEVO **solo en la copia del spec en `WORK`** (`7.1.upgradetest`);
   `issabelPBX.spec` no se modifica.
2. **Instalación vieja.** Contenedor nuevo `issabel-upgrade-test` (systemd, sin
   puertos publicados) desde `issabel/framework:alma10`, con
   `issabel-docker-init` retenido (un drop-in con `ConditionPathExists`; la
   imagen trae la unidad en `/etc/systemd/system`, así que no se puede
   enmascarar) hasta instalar el RPM: igual que la imagen
   `issabelpbx`, el RPM viejo se instala con `dnf` (sin `--nodeps`) con Asterisk
   detenido (el `%post` deja `/installamp`) y el primer arranque
   (`issabel-docker-init`) corre `install_amp` y fija las contraseñas.
3. **Datos de prueba** (`seed.php`, con las funciones reales que usan las
   páginas Extensions y Trunks): extensión PJSIP 7001 con buzón de voz
   (`core_users_add`, `core_devices_add`, `voicemail_mailbox_add`) y troncal
   PJSIP `upgtrunk` (`core_trunks_add`); líneas propias en
   `extensions_custom.conf` y `pjsip_custom.conf`; una edición del
   administrador en `musiconhold.conf` (archivo entregado, no `_custom`) y en
   `/etc/logrotate.d/issabelpbx.logrotate` (`%config(noreplace)` del RPM);
   `retrieve_conf` y recarga de Asterisk.
4. **Actualización.** `dnf upgrade` al RPM nuevo: el `%post` corre `install_amp`
   con la clave de root de `/etc/issabel.conf`; luego `retrieve_conf` y recarga.
5. **Idempotencia.** `dnf reinstall` del RPM nuevo y las mismas comprobaciones,
   comparando contra el estado tras la primera actualización.

`state.sh` corre dentro del contenedor y escribe el estado como `clave=valor`;
los secretos salen solo como sha256 truncado.

## Comprobaciones

- filas de `users`, `devices`, `sip` (extensión y troncal) y `trunks` iguales;
  la configuración generada (`[7001]`, `[upgtrunk]`) sigue en los mismos
  archivos y Asterisk carga los endpoints 7001 y `upgtrunk`;
- `*_custom.conf`, `musiconhold.conf`, el logrotate y el cron horario idénticos
  byte a byte;
- secretos sin cambios: `AMPDBUSER`/`AMPDBPASS` (`/etc/issabelpbx.conf`),
  `AMPMGRUSER`/`AMPMGRPASS` (base) y `secret` de `manager.conf`, `mysqlrootpwd`,
  usuario/clave de `res_odbc_additional.conf` y el hash de `admin` en `ampusers`;
- buzón 7001 en `voicemail.conf` y en `voicemail show users`;
- `install_amp` informa `musiconhold.conf` como conservado; lista de
  `.rpmnew`/`.rpmsave`/`.ipbxnew` (hoy ninguno: los archivos entregados no
  cambian entre `bca33d33` y `HEAD`, así que no hay versión nueva que dejar al
  lado);
- `retrieve_conf` sale con 0; ningún `Macro(` en el plan de marcación cargado ni
  en `extensions_additional.conf`; ningún `PHP Fatal` en `/var/log` ni en la
  salida de `dnf`;
- segunda pasada: sin líneas duplicadas (DSN ODBC, crontab de `asterisk`,
  `issabel.conf`, `amportal.conf`) y cada `/etc/asterisk/*.conf` igual al de la
  primera actualización.

El contenedor se borra al salir (`trap`), salvo con `KEEP=1`. Los logs (`dnf`,
`retrieve_conf`, journal, `issabelpbx.log`, estados y `result.txt`) quedan en
`WORK`. Resultado: `RESULT: PASS` o `RESULT: FAIL` (código de salida 0/1).
