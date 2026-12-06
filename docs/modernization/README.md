# Modernización integral de tlaniaPBX — Tlania

> **Documentación histórica.** Este directorio describe la primera modernización de tlaniaPBX sobre
> AlmaLinux 10 con paquetes RPM/DNF. El 2026-11-21 el producto pasó a Debian 13 con Asterisk 24 LTS y
> paquetes `.deb`; esa línea de AlmaLinux quedó archivada (vea `tlania-distro/docs/el10-archive.md`).
> Se conserva porque las auditorías, la deuda técnica y la guía de migración siguen explicando por qué
> el código cambió como cambió, y algunas pruebas la leen. Para instalar y operar Tlania hoy, use el
> manual de [tlania-docs](https://github.com/tlaniapbx/tlania-docs).

Programa de auditoría y modernización integral de tlaniaPBX: AlmaLinux 10 x86_64, Asterisk 24, PHP 8.5 (piso de compatibilidad 8.3), MariaDB 11.8, PJSIP, CDR/CEL por ODBC, systemd, RPM/DNF.

Autor de la modernización: **Evert Daniel Romero Garrido** ([tlaniapbx@gmail.com](mailto:tlaniapbx@gmail.com)). Tlania está basada en [Issabel](https://www.issabel.org/) y es software de código abierto: se conservan las licencias y los avisos de copyright del software original.

Rama de trabajo: `modernization` (equivale a `main` en el fork). `master` conserva sin cambios la copia del proyecto original. Este directorio contiene la documentación técnica del programa de modernización: inventario, auditorías, deuda técnica, plan y resultados de pruebas, guía de migración y registro de cambios.

## Documentos

| Documento | Contenido | Estado |
|---|---|---|
| [MODERNIZATION_STATUS.md](MODERNIZATION_STATUS.md) | Estado del programa: avance, criterios de aceptación, pendientes y siguiente paso | actualizar en cada cambio relevante |
| [INVENTORY.md](INVENTORY.md) | Inventario agregado y método de clasificación | completo (agregado) |
| [INVENTORY_FILES.md](INVENTORY_FILES.md) | Listado generado: los 1921 archivos versionados clasificados | generado |
| [ARCHITECTURE.md](ARCHITECTURE.md) | Arquitectura actual y dependencias entre componentes | vigente |
| [TECHNICAL_DEBT.md](TECHNICAL_DEBT.md) | Deuda técnica con severidad, impacto, ubicación, estado | vigente |
| [PHP85_COMPATIBILITY.md](PHP85_COMPATIBILITY.md) | Compatibilidad PHP 8.5 y 8.3 con evidencia | vigente |
| [ASTERISK24_COMPATIBILITY.md](ASTERISK24_COMPATIBILITY.md) | Gosub, PJSIP, AMI, AGI, CDR/CEL con evidencia | vigente |
| [MODULE_AUDIT.md](MODULE_AUDIT.md) | Matriz de auditoría de los 82 árboles descubiertos | vigente |
| [SECURITY_AUDIT.md](SECURITY_AUDIT.md) | Vulnerabilidades y medidas correctivas | vigente |
| [TEST_PLAN.md](TEST_PLAN.md) | Plan de pruebas y criterios de aceptación | vigente |
| [TEST_RESULTS.md](TEST_RESULTS.md) | Resultados reales, comandos y evidencia | se actualiza con cada corrida |
| [INSTALL_EL10.md](INSTALL_EL10.md) | Instalación paso a paso en AlmaLinux 10 | vigente |
| [MIGRATION_GUIDE.md](MIGRATION_GUIDE.md) | Instalación, actualización y migración | vigente |
| [CHANGELOG.md](CHANGELOG.md) | Historial de cambios por versión | activo |
| [COMMITS.md](COMMITS.md) | Historial de commits de la rama de modernización, agrupado por tema | vigente |

## Política de evidencia

- Toda afirmación de compatibilidad cita comando ejecutado + resultado ([TEST_RESULTS.md](TEST_RESULTS.md)).
- Estados válidos por ítem: **Verificado** / **Corregido, pendiente de validación** / **No probado** / **Bloqueado** / **No compatible**. Nunca declarar una prueba exitosa si no fue ejecutada.
- La evidencia cruda de corridas largas vive en `/tmp/tlaniapbx-baseline/` (efímero); los resúmenes destilados se copian aquí con comando y fecha.
- El trabajo previo de portado a EL10 (endurecimiento de `install_amp` y de la separación de privilegios) está descrito en [CHANGELOG.md](CHANGELOG.md) y [COMMITS.md](COMMITS.md).
