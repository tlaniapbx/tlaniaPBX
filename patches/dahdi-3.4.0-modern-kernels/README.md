# DAHDI Linux 3.4.0 patch series for modern kernels (EL10 / 6.x+)

Working patch series that builds `dahdi-linux-3.4.0` out of the box against
modern kernels. Validated end-to-end on 2026-11-16 (two hosts): clean
tarball → apply series → `make modules` → exit 0, **33 `.ko` modules
generated**.

* EL10 build container: `kernel-devel` `6.12.0-264.16.1.el10_3.x86_64_v2`
  (AlmaLinux 10, gcc 14.4.1) — see `framework/tests/dahdi_el10_build_test.sh`
  for the reproducible fresh-extract check.
* `7.3.4-arch1-1` (newer than EL10's 6.x — covers it a fortiori) with
  gcc 16.2.1.
* Upstream source: `dahdi-linux-3.4.0.tar.gz`
  (https://downloads.asterisk.org/pub/telephony/dahdi-linux/releases/),
  sha256 `fccd6f147b58cbc8f9afb2235bd2eb2140b99d06eec572cf9860ef8d4bf370d1`.
  This is the last official upstream release (2024-06-18); Asterisk 22/24
  need the 3.x line for `chan_dahdi`.

## Why the patches are needed

1. Buildroot's set (0001–0006) fixes kernels from ~5.x through 6.9
   (timer API wrappers, `const struct device`, `ccflags-y`, 32-bit build).
   **0002 is deliberately absent**: its single hunk is already in upstream
   3.4.0.
2. `7000` (ours): kbuild ≥ 6.3 dropped `.o_shipped → .o` support, so the
   prebuilt closed-source `vpmadt032` echo-canceller blob has no rule and
   the build dies. We materialize the blob explicitly with `cp`, exclude it
   from objtool, and turn the whole loader **opt-in** — on
   `CONFIG_X86_KERNEL_IBT` kernels the blob cannot pass objtool nor execute
   safely (no `ENDBR`). Default build excludes it; opt in with
   `make modules VPMADT032_LOADER=y` if you accept that (Digium TE-series
   hardware echo cancellation only).
3. `7100` (ours): `drivers/dahdi/opvxa1200/Kbuild` wrote its
   `-DDAHDI_SPAN_OPS` detection result into `EXTRA_CFLAGS`, which modern
   kbuild (≥ 5.x) no longer reads — the ops struct was compiled out while
   its unguarded user at `base.c:2447` remained, breaking the build. We set
   `ccflags-y += -DDAHDI_SPAN_OPS` unconditionally (dahdi ≥ 3.x always
   provides `struct dahdi_span_ops`; `base.c` has zero
   `DAHDI_SPAN_MODULE` users).
4. `7200` (ours): RHEL kernels (`RHEL_RELEASE_CODE`) carry the
   `from_timer` → `timer_container_of` rename as a backport long before
   the mainline 6.16 version bump (RHEL 8.9+, EL10 6.12), so the pure
   version guard in `0006` misses them and five timer callbacks fail with
   `implicit declaration of 'from_timer'`. Backport of upstream commit
   `276c914ea7d5` (kernel.h hunk only): introduce `RHEL_VERSION_GE(maj,
   min)` and extend the guard to `|| RHEL_VERSION_GE(9, 8)`.
5. `patches/reference/upstream-pr77-not-in-3.4.0.diff` is kept for
   documentation only: the upstream `wctdm` MMIO modern-host fix conflicts
   with the buildroot series (equivalent coverage already present).

## Rebuild recipe

```sh
tar xzf dahdi-linux-3.4.0.tar.gz && cd dahdi-linux-3.4.0
while read -r p; do patch -p1 -N --batch < ../patches/"$p"; done < ../series
make modules          # add VPMADT032_LOADER=y only if you need the TE-series EC blob
```

Result on the validation host: 33 modules including `dahdi.ko`,
`wctdm.ko`, `wcte13xp.ko`, `opvxa1200.ko`, `xpp/` modules, etc.

## AlmaLinux 10 packaging notes (M10 pipeline)

* EPEL 10 does **not** package `dahdi`/`libpri` (see
  `docs/modernization`, TD-13) — a distro RPM must be built from this
  series against the EL10 `kernel-devel`/`kernel-headers`, plus
  `dahdi-tools` (userspace) from the same upstream release.
* Re-validate the build inside the EL10 build container: the host kernel
  used for validation is newer than EL10's; API-wise it is a superset
  exercise, but pin the exact `kernel-devel` release in CI.
* Runtime (card probing, `dahdi_cfg`) requires the actual hardware and is
  tracked as TD-13 / Fase 6.
