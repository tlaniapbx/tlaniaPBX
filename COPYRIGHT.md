# Copyright and holders

Este documento no constituye asesoría legal ni una certificación de cumplimiento legal. Los datos
provienen de las cabeceras de los archivos, de `NOTICE`, de `THIRD_PARTY.md` y del historial de git;
la licencia de cada archivo es la que figura en él; los valores desconocidos se escriben
`NOASSERTION`.

Tlania PBX es un proyecto independiente de código abierto basado en Issabel 5. Los avisos de
copyright originales se conservan sin cambios en cada archivo (el origen de este repositorio está
descrito en `docs/legal/PROVENANCE.md`). El titular del crédito de Tlania es Evert Daniel Romero
Garrido <tlaniapbx@gmail.com>; se registra solo para modificaciones propias verificadas o para
archivos originales, nunca para código de origen externo (*upstream*).

## Titulares por componente

| Componente | Titulares (según los archivos) | Original o de Tlania |
|---|---|---|
| Módulos y framework del linaje de FreePBX 2.x | Autores de FreePBX 2.x; Coalescent Systems Inc.; PostMet Corporation; Sangoma, Inc.; Bandwidth.com / Philippe Lindheimer; Mikael Carlsson; John Fawcett; y otros nombrados en cada cabecera | Original (heredado) |
| Archivos del linaje de Issabel | Issabel Foundation and contributors; PaloSanto Solutions S.A. (Elastix) | Original (heredado) |
| `digium_phones` | Digium, Inc. | Original (heredado) |
| `callforward`, `sipsettings`, `userman`, `iaxsettings`, `managersettings` (AGPL) | Autores de FreePBX 2.x; Issabel Foundation and contributors | Original (heredado) |
| Bibliotecas y recursos incluidos | Los autores indicados en `THIRD_PARTY.md` y en `REUSE.toml` | De terceros |
| Música en espera `tgzassets/moh/` | Paul Shuler (Macroform), Manolo Camp, Reno Project (CC-BY-SA-3.0) | De terceros |
| Modificaciones desde la importación (migración a PHP 8, migración del plan de marcado, empaquetado para Debian 13, marca de Tlania, pruebas) | Evert Daniel Romero Garrido | Modificación de Tlania |
| Archivos escritos por primera vez por Tlania (pruebas nuevas, archivos de empaquetado, documentos) | Evert Daniel Romero Garrido | Original de Tlania |

## Original y trabajo de Tlania

- La licencia de cada archivo es la que se indica en ese archivo (etiqueta SPDX o aviso), o en `REUSE.toml` para los archivos que no la tienen. No se relicenció ningún archivo.
- Los archivos modificados conservan el aviso original completo y añaden un bloque «Modifications Copyright» y líneas SPDX (`SPDX-FileCopyrightText`, `SPDX-License-Identifier`); véase `docs/legal/PROVENANCE.md`.
- Las modificaciones de Tlania se acreditan a Evert Daniel Romero Garrido <tlaniapbx@gmail.com> solo para cambios propios verificados; el código de terceros y el heredado nunca se le atribuye a él.
- Los avisos de copyright, los autores, los titulares y los avisos de licencia originales se conservan sin cambios; no se quitó ni se reemplazó ninguno.
- El crédito de Tlania se añade solo para modificaciones verificadas o archivos originales, nunca para código heredado.
- El texto de la cabecera de cada archivo determina su licencia; las etiquetas de `LICENSE`, `NOTICE`, `README.md` y `debian/copyright` no la sustituyen.
- Los componentes de terceros conservan sus propios titulares y licencias (ver `THIRD_PARTY.md`).

## Componentes de terceros incluidos

Los componentes incluidos aparecen en la tabla anterior (bibliotecas y recursos de terceros, y música en espera) y en `THIRD_PARTY.md`; cada uno conserva su propio copyright y licencia.

## Archivos sin licencia determinada

Los archivos sin cabecera de licencia se asignan en `REUSE.toml` a `LicenseRef-Tlania-Unresolved`:
la licencia no está determinada y ese marcador no concede ninguna licencia. El registro de casos
pendientes está en `reports/license-audit/unresolved-licenses.csv`, en el repositorio
[tlania-distro](https://github.com/tlaniapbx/tlania-distro).

El logotipo y el arte de `docs/images/` no tienen licencia ni autor documentados: el titular
declarado es Evert Daniel Romero Garrido y la licencia no está determinada.

Puntos pendientes (registrados, no decididos):

- Los archivos sin aviso propio (unos 1,450 de los 2,086 archivos rastreados, entre ellos la mayoría de los `module.xml`, las plantillas `.po` sin aviso, scripts, sonidos e imágenes) tienen el marcador `LicenseRef-Tlania-Unresolved` en `REUSE.toml`. El marcador no concede ninguna licencia.
- El código PHP-3.0 (PEAR DB, XML_Unserializer, XML_Parser) está enlazado en una obra GPL; la FSF lista PHP-3.0 como incompatible con la GPL. Hace falta una decisión documentada.
- `digium_phones` (10 archivos): el texto de cada archivo nombra tanto la GPL versión 2 como la GNU Affero GPL; `trunkbalance/agi-bin/sqltrunkbal.php` es AGPL-3.0-or-later; `NOTICE` lista cinco módulos AGPL. Evidencia, ruta:línea. `trunkbalance/agi-bin/sqltrunkbal.php:14` lleva la etiqueta AGPL-3.0-or-later y las líneas 25-34 el texto de la GNU Affero General Public License; figura en `NOTICE` como archivo AGPL. Los 10 archivos de `digium_phones` (`classes/digium_phones.php`, `classes/digium_phones_firmware.php`, `classes/digium_phones_firmware_conf.php`, `classes/digium_phones_firmware_manager.php`, `classes/digium_phones_firmware_package.php`, `conf/digium_phones_contacts.php`, `conf/res_digium_phone_applications.php`, `conf/res_digium_phone_devices.php`, `conf/res_digium_phone_firmware.php`, `conf/res_digium_phone_general.php`) dicen todos lo mismo: la línea 12 «distributed under the terms of the GNU General Public License Version 2», las líneas 17 y 19 «GNU Affero General Public License». Por lo tanto no son cabeceras AGPL-3.0-or-later y no se añaden a la lista AGPL.
- Contradicción SIN RESOLVER en `digium_phones`: `module.xml:9` dice `GPLv2`, `module.xml:10` enlaza el texto de la GPL-3.0, el archivo `LICENSE` del módulo es el texto de la GPLv3 y las cabeceras de los archivos mezclan la GPL versión 2 con la Affero GPL. No se editó nada para resolverla; véase `docs/legal/LEGAL-REVIEW-DOSSIER.md` en tlania-distro (revisión legal).
- `iaxsettings` y `managersettings` figuran como AGPL-3.0-only en `NOTICE`; el único texto del repositorio que nombra la versión (la cabecera de un `.po`) dice GPL versión 2 o posterior. Hace falta revisarlo.
- Unos 10 archivos propios son GPL-2.0-only dentro de módulos que incluyen un `LICENSE` GPLv3.
- Los ayudantes de CodeIgniter son los archivos de CodeIgniter 3.1.13 (MIT; EllisLab, BCIT, CodeIgniter Foundation); las copias 2.x y su acuerdo de licencia ya no existen.
- La cabecera de `phpagi-asmanager.php` remite al archivo de licencia del módulo y no indica ninguna licencia original.
- 108 mensajes de audio y 14 SVG de banderas no tienen crédito de grabación ni de origen; las coincidencias con los iconos Silk no están comprobadas.
- `debian/copyright`: el bloque `Files: *` sigue declarando GPL-2.0-or-later y GPL-3.0-or-later para archivos cuyas cabeceras se contradicen entre sí (por ejemplo `digium_phones`); se dejó sin cambios.

Fuentes: `NOTICE`, `THIRD_PARTY.md`, `REUSE.toml`, `docs/legal/PROVENANCE.md` y los informes de auditoría de tlania-distro (`reports/license-audit/`).

La distribución Tlania deriva de Issabel (Issabel Foundation and contributors), que a su vez deriva
de Elastix (PaloSanto Solutions S.A.); issabelPBX deriva de FreePBX 2.x. El linaje se conserva en
`NOTICE`. El nombre y el logotipo de Tlania, como marca, no están licenciados por la concesión de
derechos de autor.
