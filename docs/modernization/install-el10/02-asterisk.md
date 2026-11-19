# Paso 2: Asterisk 24 desde las fuentes

Asterisk no está empaquetado para EL10; se compila (unos 20 minutos con 2 vCPU).

## Compilación

```sh
cd /root/issabel-install
dnf -y install gcc gcc-c++ make patch bzip2 diffutils file pkgconf-pkg-config python3 \
    libedit-devel jansson-devel libuuid-devel sqlite-devel libxml2-devel openssl-devel \
    ncurses-devel libsrtp-devel speexdsp-devel spandsp-devel libcurl-devel unixODBC-devel \
    uriparser-devel libxslt-devel
V=24.0.0
curl -fsSLO https://downloads.asterisk.org/pub/telephony/asterisk/releases/asterisk-$V.tar.gz
curl -fsSLO https://downloads.asterisk.org/pub/telephony/asterisk/releases/asterisk-$V.sha256
sha256sum -c asterisk-$V.sha256 && tar xzf asterisk-$V.tar.gz && cd asterisk-$V

# pjproject (incluido) se descarga en el configure; el Makefile da a wget solo 5 s
# para conectar, así que se descarga antes con reintentos (ver paso 1):
PJ=$(sed -n 's/^PJPROJECT_VERSION *= *//p' third-party/versions.mak)
curl -fsSL --retry 5 --retry-delay 5 -o /tmp/pjproject-$PJ.tar.bz2 \
  https://raw.githubusercontent.com/asterisk/third-party/master/pjproject/$PJ/pjproject-$PJ.tar.bz2

./configure --libdir=/usr/lib64 --with-pjproject-bundled --with-jansson-bundled=no
make menuselect.makeopts
menuselect/menuselect --disable BUILD_NATIVE --enable app_confbridge --enable app_mixmonitor \
    --enable res_fax --enable res_fax_spandsp --enable cdr_adaptive_odbc --enable res_odbc \
    --enable func_odbc menuselect.makeopts
make -j"$(nproc)" && make install
```

## Configuración base, usuario y servicio

`make install` no instala configuración ni servicio de systemd. Asterisk necesita
una configuración para arrancar; `install_amp` (paso de issabelPBX) la reemplaza
después.

```sh
make samples              # configuración de ejemplo en /etc/asterisk
make install-logrotate

# El RPM issabel-framework crea este usuario si no existe; se crea aquí porque
# Asterisk tiene que correr antes de instalar issabelPBX.
getent group asterisk >/dev/null || groupadd -r asterisk
getent passwd asterisk >/dev/null || \
    useradd -r -g asterisk -c "Asterisk PBX" -s /bin/bash -d /var/lib/asterisk asterisk
chown -R asterisk:asterisk /etc/asterisk /var/lib/asterisk /var/spool/asterisk \
    /var/log/asterisk /usr/lib64/asterisk

cat > /etc/systemd/system/asterisk.service <<'EOF'
[Unit]
Description=Asterisk PBX
After=network-online.target mariadb.service
Wants=network-online.target

[Service]
Type=simple
User=asterisk
Group=asterisk
RuntimeDirectory=asterisk
ExecStart=/usr/sbin/asterisk -f -C /etc/asterisk/asterisk.conf
ExecReload=/usr/sbin/asterisk -rx 'core reload'
Restart=on-failure
RestartSec=2
LimitNOFILE=65536

[Install]
WantedBy=multi-user.target
EOF
```

## SELinux: restaurar las etiquetas (obligatorio en modo enforcing)

AlmaLinux 10 trae una política para Asterisk: `/usr/sbin/asterisk` recibe la
etiqueta `asterisk_exec_t` y el proceso corre confinado en el dominio `asterisk_t`.
Los directorios que crea `make install` quedan con etiquetas genéricas
(`var_lib_t`...), que ese dominio no puede escribir. Síntoma:

```
asterisk[78977]: Unable to open Asterisk database '/var/lib/asterisk/astdb.sqlite3': unable to open database file
asterisk[78977]: ASTdb initialization failed.  ASTERISK EXITING!
```

`ausearch -m avc` no muestra nada: ese acceso cae en una regla `dontaudit`. Para
ver todos los rechazos al depurar: `semodule -DB` (y `semodule -B` para volver).

Solución:

```sh
restorecon -R /etc/asterisk /var/lib/asterisk /var/spool/asterisk /var/log/asterisk \
    /usr/lib64/asterisk /usr/sbin/asterisk
ls -ldZ /var/lib/asterisk      # ...asterisk_var_lib_t...
```

## Arranque y verificación

```sh
systemctl daemon-reload
systemctl enable --now asterisk
asterisk -rx 'core show version'        # Asterisk 24.0.0 ...
asterisk -rx 'module show' | tail -1    # 331 modules loaded
for m in res_pjsip chan_pjsip chan_iax2 res_odbc cdr_adaptive_odbc app_confbridge \
         res_fax_spandsp app_mixmonitor; do
    asterisk -rx "module show like $m.so" | grep -q Running && echo "$m ok"
done
ps -o user,label,cmd -C asterisk        # asterisk system_u:system_r:asterisk_t:s0 ...
```

Resultado: Asterisk 24.0.0 activo como usuario `asterisk`, confinado en
`asterisk_t`, con PJSIP, IAX2, ODBC, ConfBridge, fax y MixMonitor cargados.
