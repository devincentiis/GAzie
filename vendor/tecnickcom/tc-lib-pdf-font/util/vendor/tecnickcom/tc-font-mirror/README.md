# tc-font-mirror

> Curated mirror of open-source font assets used by the Tecnick PDF toolchain.

[![License](https://poser.pugx.org/tecnickcom/tc-font-mirror/license)](https://packagist.org/packages/tecnickcom/tc-font-mirror)
[![Downloads](https://poser.pugx.org/tecnickcom/tc-font-mirror/downloads)](https://packagist.org/packages/tecnickcom/tc-font-mirror)

[![Sponsor on GitHub](https://img.shields.io/badge/sponsor-github-EA4AAA.svg?logo=githubsponsors&logoColor=white)](https://github.com/sponsors/tecnickcom)

> 💖 Part of the [tc-lib-pdf / TCPDF](https://github.com/tecnickcom/tc-lib-pdf) ecosystem (100M+ installs). [Sponsor its maintenance →](https://github.com/sponsors/tecnickcom)

---

## Overview

`tc-font-mirror` is a data-only repository containing redistributed and normalized font resources used across the Tecnick PDF ecosystem.

The repository exists to make font asset delivery deterministic: downstream libraries can pin a version and rely on stable filenames, checksums, and metadata across environments. It is intentionally code-free and optimized for redistribution, packaging, and repeatable build pipelines.

---

## Features

### Included Sources
- GNU FreeFont (TTF source set)
- PDF/A Type1 derivatives from `tc-font-pdfa`
- DejaVu fonts
- Adobe Core14 AFM files
- GNU Unifont (TTF build artifacts)

### Repository Layout
- Organized by family (`core`, `pdfa`, `freefont`, `dejavu`, `unifont`, `cid0`)
- Each family directory has a non-empty `LICENSE` file with the licence text
- An optional `NOTICE` file holds copyright lines, the licence grant and any exception that is not part of `LICENSE`
- Designed for tooling and packaging pipelines
- No runtime PHP code or autoload layer

---

## Licensing

Each family keeps the terms of its source. Read `NOTICE` (when present) together with `LICENSE`.

| Family | Source | SPDX expression | Terms |
|---|---|---|---|
| `core` | Adobe Core14 AFM files | `APAFML` | `LICENSE` |
| `pdfa` | tc-font-pdfa (derived from GNU FreeFont) | `GPL-3.0-or-later WITH Font-exception-2.0` | `NOTICE`, `LICENSE` |
| `freefont` | GNU FreeFont | `GPL-3.0-or-later WITH Font-exception-2.0` | `NOTICE`, `LICENSE` |
| `dejavu` | DejaVu Fonts | `Bitstream-Vera AND LicenseRef-Arev AND LicenseRef-AMSFonts AND LicenseRef-Public-Domain` | `LICENSE` |
| `unifont` | GNU Unifont | `(GPL-2.0-or-later WITH Font-exception-2.0 OR OFL-1.1) AND LicenseRef-Public-Domain` | `LICENSE` |
| `cid0` | GNU Unifont | `GPL-2.0-or-later WITH Font-exception-2.0` | `LICENSE` |

`LicenseRef-AMSFonts` covers the Euler Fraktur glyphs in `dejavu/ttf/DejaVuMathTeXGyre.ttf`. `LicenseRef-Public-Domain` covers the DejaVu changes, the TeX Gyre math extensions in `dejavu/ttf/DejaVuMathTeXGyre.ttf`, and the jiskan16 glyphs compiled into `unifont/unifont_jp.ttf`.

---

## Requirements

- No runtime requirements
- Any workflow that consumes these fonts (build tooling, font conversion, PDF generation)

---

## Installation

```bash
composer require tecnickcom/tc-font-mirror
```

---

## Quick Start

Use this package as a font asset source in your build or conversion workflow.

```text
tc-font-mirror/
  core/
  pdfa/
  freefont/
  dejavu/
  unifont/
  cid0/
```

---

## Development

```bash
make help
make check
```

`make check` fails when a family directory has a missing or empty `LICENSE` file.

This repository is asset-focused, so development usually means updating sources, validating licensing, and tagging releases.

---

## Packaging

This repository is primarily distributed through Composer as a dependency for tools that need local font assets.
