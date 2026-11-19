# Paso 0: servidor de partida

Estado del servidor antes de instalar nada (verificado el 2026-11-18).

| Elemento | Valor |
|---|---|
| Sistema | AlmaLinux 10.3 (Mauve Lion), instalación mínima |
| Kernel | 6.12.0-264.16.1.el10_3.x86_64 |
| CPU / RAM / disco | 2 vCPU, 7,5 GB, 70 GB (`/` en LVM, 67 GB libres) |
| SELinux | `Enforcing` (se mantiene así) |
| firewalld | activo |
| Repositorios | `baseos`, `appstream`, `crb`, `extras` (CRB ya habilitado) |
| Zona horaria | America/Mexico_City |
| Usuario de trabajo | usuario del grupo `wheel` con `sudo` (pide contraseña) |

Comprobaciones:

```sh
cat /etc/os-release; uname -r
getenforce                       # Enforcing
systemctl is-active firewalld    # active
dnf repolist
curl -sI https://rpms.remirepo.net/ | head -1          # HTTP/2 200
curl -sI https://downloads.asterisk.org/ | head -1     # HTTP/1.1 200 OK
```

No hay Asterisk, MariaDB, Apache ni PHP instalados.

Directorio de trabajo:

```sh
mkdir -p /root/issabel-install
```
