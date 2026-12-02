# Procedencia - tlaniaPBX

Este documento no constituye asesoría legal. Registra de dónde proviene `tlaniaPBX` para poder
rastrear la cadena de licencias. Los valores desconocidos se escriben `NOASSERTION`; ninguno se
supone.

| Dato | Valor | Evidencia |
|---|---|---|
| Repositorio de Tlania | https://github.com/tlaniapbx/tlaniaPBX | `git remote -v`: `origin` = `https://github.com/evertdaniel/tlaniaPBX.git`; `official` = `https://github.com/tlaniapbx/tlaniaPBX.git` |
| Proyecto original (upstream) | IssabelFoundation/issabelPBX (https://github.com/IssabelFoundation/issabelPBX) | `git remote -v`: `upstream` = `https://github.com/IssabelFoundation/issabelPBX.git` (confirmado) |
| Rama del upstream | NOASSERTION | No se puede obtener sin conexión |
| Commit del punto de bifurcación | NOASSERTION | No se descarga ninguna referencia `upstream/*`; el historial se reescribió una vez (filter-repo), por lo que las fechas del primer commit local son orientativas |
| Primer commit local | 2017-10-20 (fecha de importación) | `git log --reverse` (solo orientativo) |
| Licencia original (por evidencia) | Por archivo, según el texto de la cabecera de cada uno: sobre todo GPL-2.0-or-later (linaje de FreePBX 2.x) y GPL-3.0-or-later (archivos de Issabel); los módulos `callforward`, `sipsettings`, `userman` (AGPL-3.0-or-later) e `iaxsettings`, `managersettings` (AGPL-3.0-only) según `NOTICE`; algunos archivos GPL-2.0-only; los componentes incluidos conservan sus propias licencias | `NOTICE`, `THIRD_PARTY.md`, `REUSE.toml`, cabeceras de los archivos |
| Linaje | issabelPBX (Issabel 5), derivado de FreePBX 2.x; Issabel deriva de Elastix (PaloSanto Solutions S.A.) | `NOTICE`, líneas 4-8 |

## Cambios de Tlania

Tlania PBX es un proyecto independiente de código abierto basado en Issabel 5. Los cambios de Evert Daniel Romero Garrido `<tlaniapbx@gmail.com>` desde la importación son la migración a PHP 8 y la migración del plan de marcado que acompañan a los objetivos Asterisk 22 y Debian 13, el empaquetado de Debian (`debian/`), la marca y la documentación de Tlania, el enlace de oferta del código fuente en el pie de la administración que exige la sección 13 de AGPL-3.0, algunas bibliotecas de interfaz incluidas o actualizadas (véase `THIRD_PARTY.md`) y pruebas. Los archivos que Tlania modificó llevan un bloque de modificación de Tlania en su cabecera; los avisos originales se conservaron.

## Notas

La cadena de origen es Elastix (PaloSanto Solutions S.A.), luego Issabel y luego Tlania PBX. Las
licencias sin determinar se registran en `reports/license-audit/unresolved-licenses.csv` del
repositorio [tlania-distro](https://github.com/tlaniapbx/tlania-distro); los archivos asignados a
`LicenseRef-Tlania-Unresolved` en `REUSE.toml` forman parte de ese registro. Evidencia y puntos
abiertos: `COPYRIGHT.md`, `REUSE.toml`, `NOTICE` y `THIRD_PARTY.md`.

Puntos abiertos: la licencia de los archivos que no llevan aviso propio no está determinada; están bajo el marcador `LicenseRef-Tlania-Unresolved` en `REUSE.toml` y en el registro de casos `reports/license-audit/unresolved-licenses.csv` del repositorio tlania-distro. Los casos contradictorios o sin verificar (digium_phones, trunkbalance, iaxsettings, managersettings, código PHP-3.0, ayudantes de CodeIgniter, mensajes de audio) están listados en `COPYRIGHT.md`.
