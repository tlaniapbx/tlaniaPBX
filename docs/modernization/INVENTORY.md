# INVENTORY — inventario versionado y clasificación

Generado 2026-11-15, HEAD `bca33d33`, rama `modernization`. Fuente: `git ls-files`. Listado completo por archivo: [INVENTORY_FILES.md](INVENTORY_FILES.md) (regenerable).

## Totales

- **Archivos versionados: 1921** — ninguno sin clasificar.
- PHP instalable/versionado: **571** (`.php`); el estándar phpcs cubre además `.inc/.agi/.module` (mismo lenguaje).
- Árboles en top-level: **82** (81 módulos de aplicación + `build/` legacy, incluyendo `framework/` — núcleo: generador de dialplan, install_amp, librerías, PEAR vendor) + `debian/` (empaquetado `.deb`; el `tlaniaPBX.spec` de la línea EL10 quedó en la etiqueta `el10-final`).

## Por extensión (top 25)

| Ext | Archivos | Clase |
|---|---|---|
| php | 571 | Código PHP |
| po | 538 | i18n gettext |
| xml | 80 | Config/datos |
| pot | 78 | i18n plantillas |
| js | 68 | Asset web JS |
| module | 66 | Código PHP (descriptor+xml de módulo) |
| png | 61 | Imagen (recurso binario) |
| sln | 47 | Audio (recurso binario) |
| css | 45 | Asset web CSS |
| conf | 39 | Config Asterisk/app |
| wav | 32 | Audio (recurso binario) |
| sln16 | 26 | Audio (recurso binario) |
| gif | 25 | Imagen |
| (sin ext) | 24 | Varios (gitattributes etc.) |
| sql | 23 | Esquema/migración DB |
| svg | 14 | Imagen vectorial |
| md | 13 | Documentación |
| agi | 12 | Código PHP (scripts AGI) |
| sh | 9 | Shell |
| gsm | 8 | Audio |
| html | 7 | Plantilla HTML |
| csv | 7 | Datos |
| template/sample/htaccess | 15 | Plantillas/config |

## Clasificación de recursos binarios

Los recursos no ejecutables (audio wav/sln/gsm, imágenes png/gif/svg, fuentes po/pot) se tratan como datos: se verifica tipo, integridad de referencias (quién los carga), y procedencia/licencia del proyecto upstream — no se auditan como código. Las referencias rotas de assets se detectan en la auditoría por módulo ([MODULE_AUDIT.md](MODULE_AUDIT.md)).

## Módulos descubiertos (82 árboles top-level, por archivos versionados)

framework 240, superfecta 119, backup 78, core 75, speeddial 54, pbdirectory 54, digium_phones 46, dahdiconfig 39, recordings 32, queues 32, directory 29, logfiles 27, cdr 27, voicemail 26, paging 26, tts 25, ivr 25, dashboard 25, userman 24, parking 24, cidlookup 24, timeconditions 23, callback 21, daynight 20, conferences 20, announcement 20, pinsets 19, miscdests 19, findmefollow 19, dictate 19, blacklist 19, vmblast 18, sipsettings 18, customappsreg 18, ringgroups 17, queueprio 17, printextensions 17, phpagiconf 17, music 17, miscapps 17, languages 17, dynroute 17, disa 17, bulkdids 17, manager 16, iaxsettings 16, customcontexts 16, bosssecretary 16, asteriskinfo 16, infoservices 15, featurecodeadmin 15, fax 15, callforward 15, phonebook 14, hotelwakeup 14, donotdisturb 14, callrecording 14, bulkextensions 14, asterisk-cli 13, motif 13, callwaiting 13, trunkbalance 12, outroutemsg 12, writequeuelog 11, weakpasswords 11, setcid 11, restart 11, inventorydb 11, fw_langpacks 11, dundicheck 11, dialplaninjection 11, customerdb 11, queuemetrics 10, managersettings 10, dynamicfeatures 10, asternicivr 10, extensionsettings 9, phpinfo 8, tgzassets 5, build 4, accountcodepreserve 3.

## Método

`git ls-files` + clasificación por extensión (tabla de arriba, determinística) y atribución al primer componente de la ruta (módulo). La clasificación por propósito, riesgo y deuda de cada archivo se materializa en [TECHNICAL_DEBT.md](TECHNICAL_DEBT.md) y [MODULE_AUDIT.md](MODULE_AUDIT.md); la cobertura por tipo ya es del 100 %.
