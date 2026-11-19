# Paso 1: repositorios

```sh
dnf -y install epel-release dnf-plugins-core
dnf config-manager --set-enabled crb
dnf -y install https://rpms.remirepo.net/enterprise/remi-release-10.rpm
dnf -y module enable php:remi-8.5
```

`dnf module enable` muestra `WARNING: modularity is deprecated` (DNF 4 en EL10); es
solo un aviso y el flujo `php:remi-8.5` funciona.

Verificación:

```sh
dnf repolist
# appstream, baseos, crb, epel, extras, remi-modular, remi-safe
dnf module list php | grep remi-8.5
# php  remi-8.5 [e] common [d], devel, minimal ...
```

## Problema de red: IPv6 sin salida a Internet

En el servidor de prueba la interfaz secundaria recibe una ruta IPv6 por RA, pero
esa ruta no llega a Internet. `curl -6` falla y `wget` (que prueba IPv6 primero)
corta las descargas. El primer síntoma fue el `configure` de Asterisk:

```
[pjproject]  Downloading https://raw.githubusercontent.com/.../pjproject-2.17.tar.bz2
make: *** [Makefile:103: /tmp/pjproject-2.17.tar.bz2] Error 4
configure: error: Re-run the ./configure command with 'NOISY_BUILD=yes' ...
```

Diagnóstico completo (2026-11-18): por IPv4 todos los servidores necesarios
responden rápido; por IPv6 ninguna conexión se establece, porque no hay ruta IPv6
por defecto (solo la `/48` anunciada por RA en `ens19`).

| Servidor | IPv4 (conexión / total) | IPv6 |
|---|---|---|
| repo.almalinux.org | 0,02 s / 0,09 s | falla |
| dl.fedoraproject.org (EPEL) | 0,09 s / 0,26 s | falla |
| rpms.remirepo.net | 0,16 s / 0,62 s | falla |
| downloads.asterisk.org | 0,08 s / 0,23 s | falla |
| raw.githubusercontent.com | 0,02 s / 0,05 s | falla |

```sh
ip -6 route | grep default || echo "no IPv6 default route"
for f in 4 6; do curl -$f -sS -o /dev/null --max-time 15 \
  -w "IPv$f %{http_code} con=%{time_connect} tot=%{time_total}\n" https://downloads.asterisk.org/; done
```

Conclusión: no es un problema de ancho de banda ni de DNS (resuelve en ~10 ms),
sino IPv6 sin salida. Comprobación rápida:

```sh
curl -sS -6 -o /dev/null -w '%{http_code}\n' https://raw.githubusercontent.com/   # 000
curl -sS -4 -o /dev/null -w '%{http_code}\n' https://raw.githubusercontent.com/   # 200/301
```

Solución (solo si la red tiene este problema): preferir IPv4 en la resolución de
nombres, sin desactivar IPv6:

```sh
cat >> /etc/gai.conf <<'EOF'
# Issabel install: this network has an IPv6 route without Internet access; prefer IPv4
precedence ::ffff:0:0/96  100
EOF
rm -f /tmp/pjproject-*.tar.bz2      # descarga vacía que dejó el intento fallido
```

Después de esto `wget` descarga por IPv4.

Aun así, el Makefile de pjproject le da a `wget` solo 5 segundos para conectar
(`DOWNLOAD_TIMEOUT 5,60`) y en esta red la descarga volvió a fallar de forma
intermitente. Por eso el paso 2 descarga pjproject antes del `configure`, con
reintentos; el Makefile encuentra el archivo, verifica su MD5 y no lo descarga.
