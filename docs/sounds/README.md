<!--
SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->
# Mensajes de voz propios de los módulos

Los módulos de tlaniaPBX traían 108 grabaciones de voz heredadas de FreePBX (`core`, `dictate`, `directory`,
`findmefollow`, `framework`, `ivr`, `paging`, `pbdirectory`, `speeddial`) sin licencia en ningún punto de la cadena
de origen (UL-058, riesgo R-014). Por la decisión D5 del titular («Reemplazarlas») se retiraron todas y se
reemplazaron por mensajes propios de Tlania, sintetizados.

## Procedencia

| Dato | Valor |
| --- | --- |
| Textos | Redactados por Tlania (`prompts.tsv`) a partir del uso de cada mensaje en el plan de marcado y en los AGI. No son transcripciones de las grabaciones retiradas. |
| Motor | [eSpeak NG](https://github.com/espeak-ng/espeak-ng) 1.51 (programa y datos de voz bajo GPL-3.0-or-later), sintetizador por formantes; no usa grabaciones de personas |
| Voces | `en-us`, `en-gb`, `es-419` (español de Latinoamérica), `fr-fr`, `it`, `ja` (texto en kana), velocidad 150 palabras por minuto |
| Conversión | FFmpeg 6.1.1 con libgsm 1.0.22, sin metadatos (`-map_metadata -1`, `+bitexact`) |
| Generador | `generate.sh`; reproduce los archivos byte a byte con las mismas versiones (lo verifica `tests/own_voice_prompts_test.sh` cuando espeak-ng y FFmpeg están instalados) |
| Fecha | 2026-12-04 |

La salida de eSpeak NG es una señal calculada por el programa a partir del texto; no incorpora código ni grabaciones
del programa, así que su licencia no se extiende a los archivos generados. La licencia de los archivos la decide el
titular de Tlania y se registra en `REUSE.toml` y `debian/copyright`.

## Formatos

Cada archivo conserva el nombre, el directorio de idioma y el formato del que reemplaza:

- `.wav`: PCM de 16 bits, mono, 8000 Hz;
- `.sln`: lineal con signo de 16 bits, 8000 Hz; `.sln16`: lo mismo a 16000 Hz;
- `.gsm`: GSM 6.10, 8000 Hz.

## Mensajes retirados sin reemplazo

Nadie los reproduce en el código de tlaniaPBX:

- `framework/amp_conf/sounds/dir-intro-fnln.gsm`, `dir-intro-fnln-oper.gsm`, `dir-intro-fn-oper.gsm`,
  `dir-intro-oper.gsm`;
- `speeddial/sounds/en_GB/speed-enterlocation-hash.{sln,sln16}` y `speed-enternumber-hash.{sln,sln16}`.

## Regenerar

```bash
docs/sounds/generate.sh            # reemplaza los archivos de los módulos
docs/sounds/generate.sh /tmp/salida # o los escribe en otro directorio
bash tests/own_voice_prompts_test.sh
```

Para cambiar un mensaje, edite su renglón de `prompts.tsv` (archivo, voz y texto separados por tabulador), vuelva
a generar y suba la versión del módulo para que `install_amp` lo reinstale al actualizar.
