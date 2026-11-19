# Instalación paso a paso en AlmaLinux 10 (servidor real)

Registro reproducible de una instalación completa de Issabel modernizado sobre un
AlmaLinux 10 instalado desde cero (no Docker). Cada archivo es un paso que se
completó con éxito, con los comandos exactos, lo que se verificó y los problemas
encontrados con su solución.

La guía resumida es `../INSTALL_EL10.md`; este directorio es la versión detallada,
probada en un servidor real con SELinux en modo `enforcing`.

| Paso | Archivo |
|---|---|
| 0 | [Servidor de partida](00-servidor.md) |
| 1 | [Repositorios](01-repositorios.md) |
| 2 | [Asterisk 24 desde las fuentes](02-asterisk.md) |
| 3 | [Construcción de los RPM de Issabel](03-rpms.md) |
| 4 | [MariaDB 11.8 y paquetes base](04-base.md) |
| 5 | [issabelPBX](05-issabelpbx.md) |
| 6 | [Contraseñas iniciales](06-contrasenas.md) |
| 7 | [Módulos de Issabel](07-modulos.md) |
| 8 | [Reinicio y servicios](08-reinicio.md) |
| 9 | [SELinux en modo enforcing](selinux.md) |
| 10 | [Firewall: firewalld → firewall de Issabel](10-firewall.md) |
| 11 | [Troncal PJSIP con gateway FXO Grandstream GXW410x](11-troncal-gxw410x.md) |

Convenciones:

- Los comandos se ejecutan como `root` (o con `sudo`).
- `/root/issabel-install` es el directorio de trabajo (fuentes, registros, RPM).
- Las contraseñas nunca se pasan en la línea de comandos (se verían en `ps`).
