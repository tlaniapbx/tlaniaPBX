# Prueba de ciclo de vida y actualización del paquete Debian (`deb_upgrade_test.sh`)

Comprueba, en un contenedor systemd desechable de `tlania/base:deb13`, que el paquete
`tlaniapbx` se instala, se actualiza con datos, se quita, se purga y se reinstala sin perder
datos ni configuración del administrador. No corre en la CI (`.github/ci/skip`): necesita
Docker y los `.deb` de `tlania-asterisk`, cuyo repositorio el flujo no clona.

```bash
DEP_DEBS=/ruta/debs tests/upgrade/deb_upgrade_test.sh          # DOCKER="sudo docker" por defecto
DEP_DEBS=/ruta/debs WORK=/ruta/logs KEEP=1 tests/upgrade/deb_upgrade_test.sh
OLD_DEB=… NEW_DEB=… DEP_DEBS=… tests/upgrade/deb_upgrade_test.sh # paquetes ya construidos
```

`DEP_DEBS` contiene `tlania-config-helpers`, `tlania-framework`, `tlania-asterisk`,
`tlania-asterisk-odbc`, `tlania-asterisk-sounds-core-en` y `tlania-asterisk-moh`. Sin
`OLD_DEB`/`NEW_DEB` la prueba construye los dos desde el árbol de trabajo en
`tlania/deb-build:13`; NUEVO lleva la versión siguiente solo en el `debian/changelog` de la
copia temporal.

## Fases

1. **A. Instalación con los servicios detenidos** (como una imagen): una sola ejecución de
   `apt-get install` con todas las dependencias y `tlaniapbx` VIEJO, con `policy-rc.d` en 101 y
   MariaDB detenido. El activador propio corre una vez, después del último `Setting up`, y deja
   `/installamp`.
2. **B. Primer arranque:** arrancan MariaDB y Asterisk y corre el `install_amp` diferido (los
   mismos pasos que `tlania-firstboot`); `/admin/config.php` responde 200;
   `root_layout_test.sh`, `install_root_reads_test.sh` e `install_privilege_test.sh` pasan contra
   `/usr/src/tlaniaPBX`. Se guarda la lista de rutas que generó `install_amp` y que no son de
   ningún paquete (`generated.txt`). Ni `nobody` ni `www-data` leen los archivos con secretos
   (`manager.conf`, `res_odbc_additional.conf`, `res_mysql.conf`, `cbmysql.conf`,
   `pjsip_additional.conf`, `/etc/amportal.conf`, `/etc/tlaniapbx.conf`) ni listan
   `/etc/asterisk`; nada ahí tiene permisos para otros (se repite tras C).
3. **Datos sembrados** (`seed.php`, con las funciones de las páginas): extensión PJSIP 7001 con
   buzón, troncal PJSIP `upgtrunk`, cola 7100 y tres registros CDR; líneas propias en
   `extensions_custom.conf` y `pjsip_custom.conf`, ediciones del administrador en
   `musiconhold.conf` y en `/etc/logrotate.d/tlaniapbx`.
4. **C. Actualización VIEJO → NUEVO con los servicios en marcha,** en la misma ejecución que un
   paquete sonda con un hook en `post-install-amp.d`: `install_amp` corre una vez y el hook
   corre después de que la sonda está configurada. Filas sembradas, secretos (como sha256
   truncado), archivos del administrador y endpoints cargados iguales; ninguna tabla de
   `asterisk` ni `asteriskcdrdb` pierde filas; diferencias del plan de marcación generado
   informadas. Después, `--reinstall` sin cambios, con `install_amp` corriendo como root
   mientras `asterisk` plantó enlaces simbólicos en `/var/log/asterisk/tlaniapbx.log` y
   `tlaniapbx_dbug` hacia archivos de root: sus destinos quedan idénticos byte a byte.
5. **D. Remove:** bases, `/etc/asterisk` y archivos generados intactos; los conffiles quedan y
   el cron horario no hace nada.
6. **E. Purge:** se van la marca, los conffiles y el código desplegado (`/var/www/html/admin`,
   `/var/lib/asterisk/bin`, `/usr/sbin/amportal`); los enlaces plantados por `asterisk` en esos
   árboles no se siguen; quedan las bases, sus credenciales y `/etc/asterisk`.
7. **F. Reinstalación tras el purge:** `install_amp` corre sobre las bases conservadas, los datos
   siguen ahí y `/admin/config.php` responde 200.

`state.sh` corre dentro del contenedor y escribe el estado como `clave=valor`. Resultado:
`RESULT: PASS` o `RESULT: FAIL` (código 0/1); registros en `WORK`. El contenedor se borra al
salir salvo con `KEEP=1`.
