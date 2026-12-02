# Serie de parches de DAHDI Linux 3.4.0 para kernels modernos (EL10 / 6.x+)

Serie de parches funcional que permite compilar `dahdi-linux-3.4.0` sin
modificaciones adicionales contra kernels modernos. Validada de principio a fin
el 2026-11-16 (en dos equipos): tarball limpio → aplicar la serie →
`make modules` → código de salida 0, **33 módulos `.ko` generados**.

* Contenedor de compilación EL10: `kernel-devel` `6.12.0-264.16.1.el10_3.x86_64_v2`
  (AlmaLinux 10, gcc 14.4.1); consulte `framework/tests/dahdi_el10_build_test.sh`
  para la verificación reproducible desde una extracción limpia.
* `7.3.4-arch1-1` (más reciente que el 6.x de EL10, por lo que lo cubre con mayor razón)
  con gcc 16.2.1.
* Código fuente original: `dahdi-linux-3.4.0.tar.gz`
  (https://downloads.asterisk.org/pub/telephony/dahdi-linux/releases/),
  sha256 `fccd6f147b58cbc8f9afb2235bd2eb2140b99d06eec572cf9860ef8d4bf370d1`.
  Es la última versión oficial del proyecto original (2024-06-18); Asterisk 22/24
  requieren la serie 3.x para `chan_dahdi`.

## Por qué se necesitan los parches

1. El conjunto de Buildroot (0001–0006) corrige kernels desde aproximadamente 5.x hasta 6.9
   (envolturas de la API de temporizadores, `const struct device`, `ccflags-y`, compilación de 32 bits).
   **El 0002 se omite a propósito**: su único hunk ya está en la versión 3.4.0 del proyecto original.
2. `7000` (propio): kbuild ≥ 6.3 eliminó la compatibilidad con `.o_shipped → .o`, de modo que el
   blob precompilado y de código cerrado del cancelador de eco `vpmadt032` se queda sin regla y
   la compilación falla. El blob se materializa explícitamente con `cp`, se excluye de
   objtool y todo el cargador pasa a ser **opcional** (opt-in): en kernels con
   `CONFIG_X86_KERNEL_IBT` el blob no puede pasar objtool ni ejecutarse de forma
   segura (no tiene `ENDBR`). La compilación predeterminada lo excluye; para habilitarlo use
   `make modules VPMADT032_LOADER=y` bajo su propia responsabilidad (solo afecta la
   cancelación de eco por hardware de las tarjetas Digium de la serie TE).
3. `7100` (propio): `drivers/dahdi/opvxa1200/Kbuild` escribía el resultado de la detección de
   `-DDAHDI_SPAN_OPS` en `EXTRA_CFLAGS`, variable que el kbuild moderno (≥ 5.x) ya no lee: la
   estructura de operaciones se compilaba fuera mientras su uso sin protección en
   `base.c:2447` seguía presente, y la compilación fallaba. Se define
   `ccflags-y += -DDAHDI_SPAN_OPS` de forma incondicional (dahdi ≥ 3.x siempre
   provee `struct dahdi_span_ops`; `base.c` no tiene ningún uso de
   `DAHDI_SPAN_MODULE`).
4. `7200` (propio): los kernels de RHEL (`RHEL_RELEASE_CODE`) incluyen el cambio de nombre
   `from_timer` → `timer_container_of` como backport mucho antes del salto de versión
   6.16 del kernel principal (RHEL 8.9+, EL10 6.12), por lo que la protección puramente por versión
   del parche `0006` no los detecta y cinco callbacks de temporizador fallan con
   `implicit declaration of 'from_timer'`. Es un backport del commit original
   `276c914ea7d5` (solo el hunk de kernel.h): introduce `RHEL_VERSION_GE(maj,
   min)` y amplía la protección con `|| RHEL_VERSION_GE(9, 8)`.
5. `patches/reference/upstream-pr77-not-in-3.4.0.diff` se conserva únicamente como
   documentación: la corrección de MMIO de `wctdm` para hosts modernos (del proyecto original) entra en conflicto
   con la serie de Buildroot (la cobertura equivalente ya existe).

## Receta de reconstrucción

```sh
tar xzf dahdi-linux-3.4.0.tar.gz && cd dahdi-linux-3.4.0
while read -r p; do patch -p1 -N --batch < ../patches/"$p"; done < ../series
make modules          # agregue VPMADT032_LOADER=y solo si necesita el blob de cancelación de eco de la serie TE
```

Resultado en el equipo de validación: 33 módulos, entre ellos `dahdi.ko`,
`wctdm.ko`, `wcte13xp.ko`, `opvxa1200.ko`, los módulos de `xpp/`, etc.

## Notas de empaquetado para AlmaLinux 10

* EPEL 10 **no** empaqueta `dahdi` ni `libpri` (consulte
  `docs/modernization/TECHNICAL_DEBT.md`, entrada de `dahdiconfig` sobre DAHDI en AlmaLinux 10), por lo que debe construirse un RPM de la
  distribución a partir de esta serie contra `kernel-devel`/`kernel-headers` de EL10, junto con
  `dahdi-tools` (espacio de usuario) de la misma versión original.
* Vuelva a validar la compilación dentro del contenedor de compilación de EL10: el kernel del
  equipo de validación es más reciente que el de EL10; en cuanto a la API es un ejercicio
  más exigente, pero fije la versión exacta de `kernel-devel` en CI.
* La ejecución real (detección de tarjetas, `dahdi_cfg`) requiere el hardware correspondiente y
  sigue pendiente; véase esa misma entrada de deuda técnica.
