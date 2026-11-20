# Modernización integral de issabelPBX — Tlania

Programa de auditoría y modernización integral de issabelPBX: AlmaLinux 10 x86_64, Asterisk 24, PHP 8.5 (piso de compatibilidad 8.3), MariaDB 11.8, PJSIP, CDR/CEL por ODBC, systemd, RPM/DNF.

Autor de la modernización: **Evert Daniel Romero Garrido** ([taniapbx@gmail.com](mailto:taniapbx@gmail.com)). Tlania está basada en [Issabel](https://www.issabel.org/) y es software de código abierto: se conservan las licencias y los avisos de copyright del software original.

Rama de trabajo: `modernization`. `master` = snapshot upstream intocado. Feature doc ODD: `../../odd` no está versionado en el repo — el tracking vive en `/home/desarrollo/github/PBX/odd/tasks/issabelpbx-modernization.md`; este directorio contiene los entregables obligatorios de la misión (§13).

## Documentos

| Documento | Contenido | Estado |
|---|---|---|
| [MODERNIZATION_STATUS.md](MODERNIZATION_STATUS.md) | Continuidad entre sesiones: fase, avance, bloqueadores, próxima tarea | **actualizar en cada cambio de fase** |
| [INVENTORY.md](INVENTORY.md) | Inventario agregado y método de clasificación | completo (agregado) |
| [INVENTORY_FILES.md](INVENTORY_FILES.md) | Listado generado: los 1921 archivos versionados clasificados | generado |
| [ARCHITECTURE.md](ARCHITECTURE.md) | Arquitectura actual y dependencias entre componentes | pendiente (Fase 2) |
| [TECHNICAL_DEBT.md](TECHNICAL_DEBT.md) | Deuda técnica con severidad, impacto, ubicación, estado | borrador con evidencia (Fase 2) |
| [PHP85_COMPATIBILITY.md](PHP85_COMPATIBILITY.md) | Compatibilidad PHP 8.5 y 8.3 con evidencia | pendiente de línea base |
| [ASTERISK24_COMPATIBILITY.md](ASTERISK24_COMPATIBILITY.md) | Gosub, PJSIP, AMI, AGI, CDR/CEL con evidencia | pendiente |
| [MODULE_AUDIT.md](MODULE_AUDIT.md) | Matriz de auditoría de los 82 árboles descubiertos | esqueleto generado |
| [SECURITY_AUDIT.md](SECURITY_AUDIT.md) | Vulnerabilidades y medidas correctivas | pendiente |
| [TEST_PLAN.md](TEST_PLAN.md) | Plan de pruebas y criterios de aceptación | pendiente (Fase 6) |
| [TEST_RESULTS.md](TEST_RESULTS.md) | Resultados reales, comandos y evidencia | se actualiza con cada corrida |
| [INSTALL_EL10.md](INSTALL_EL10.md) | Instalación paso a paso en AlmaLinux 10 | vigente |
| [MIGRATION_GUIDE.md](MIGRATION_GUIDE.md) | Instalación, actualización y migración | pendiente (Fase 6) |
| [CHANGELOG.md](CHANGELOG.md) | Resumen de cambios del programa | activo |

## Política de evidencia

- Toda afirmación de compatibilidad cita comando ejecutado + resultado (TEST_RESULTS.md).
- Estados válidos por ítem: **Verificado** / **Corregido, pendiente de validación** / **No probado** / **Bloqueado** / **No compatible**. Nunca declarar una prueba exitosa si no fue ejecutada.
- La evidencia cruda de corridas largas vive en `/tmp/issabelpbx-baseline/` (efímero); los resúmenes destilados se copian aquí con comando y fecha.
- Referencias de trabajo previo (fuera de este programa): waves T0–T23v en `odd/tasks/issabelpbx-el10.md` (port EL10, hardening de install_amp y privilegios).
