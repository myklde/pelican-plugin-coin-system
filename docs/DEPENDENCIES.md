# Dependency and License Overview

Coin-System does not declare or bundle its own Composer packages. It is installed as a Pelican plugin
inside a host Pelican Panel, which provides the runtime framework and libraries listed below.

## Coin-System License

Coin-System is **proprietary software**.

Copyright (c) 2026 Mika N. All rights reserved.

See [LICENSE](../LICENSE). No MIT license applies to the Coin-System source code. Versions that were
previously distributed under another license remain governed by the terms under which they were distributed.

## Runtime platform

| Component | License | Bundled with Coin-System? |
|---|---|---|
| Pelican Panel | AGPL-3.0-only | No; host platform |
| Pelican Wings | MIT | No; separate host service |
| Laravel Framework | MIT | No; panel dependency |
| Filament | MIT | No; panel dependency |
| Livewire | MIT | No; panel dependency |
| Symfony components | MIT | No; panel dependency |
| Carbon | MIT | No; panel dependency |
| Composer runtime (`InstalledVersions`) | MIT | No; panel dependency |
| spatie/laravel-permission | MIT | No; panel dependency |
| spatie/laravel-health | MIT | No; panel dependency |
| calebporzio/sushi | MIT | No; panel dependency |
| guzzlehttp/guzzle | MIT | No; Laravel HTTP dependency |
| Nette packages (`php-generator`, `schema`, `utils`) | BSD-3-Clause, GPL-2.0-only, or GPL-3.0-only; BSD-3-Clause may be selected | No; transitive Filament dependency |
| MariaDB/MySQL server | GPL-2.0 (server) | No; separate database process |
| PHP | PHP License 3.01 | No; runtime |
| PHP extensions (`intl`, `mbstring`, `pdo`, `zip`, `zlib`, `bcmath`, `openssl`, `curl`, `fileinfo`) | Host-provided extension licenses, including ICU, PHP License, BSD-3-Clause, zlib, Apache-2.0 and the curl license | No; host runtime |
| Discord REST API | External service terms | No; optional external service |

## Development tooling

The following packages are provided by the Pelican development toolchain and are not shipped with the
plugin or included in a release ZIP:

| Package | License |
|---|---|
| PHPUnit | BSD-3-Clause |
| Pest | MIT |
| Mockery | BSD-3-Clause |
| Larastan | MIT |
| Laravel Pint | MIT |
| Collision | MIT |

## Third-party compatibility

- MIT, BSD-3-Clause, Apache-2.0 and PHP-licensed components are compatible with proprietary software
  when their copyright and license notices are retained.
- Nette packages are multi-licensed. If they are ever redistributed with Coin-System, the BSD-3-Clause
  option should be selected.
- Pelican Panel is AGPL-3.0-only. The official Pelican plugin policy states that plugins do not modify
  the panel source, may be licensed under any terms, including proprietary terms, and do not require a
  Pelican commercial license for plugin development or use:
  - https://pelican.dev/faq
  - https://pelican.dev/docs/panel/advanced/plugins
- MariaDB is used as a separate server process and is not bundled with Coin-System. Invoking
  `mariadb-dump` as an external process does not incorporate MariaDB source into the plugin.
- Discord is an external service, not a bundled software library. Discord's own terms and privacy
  requirements apply to that integration.

## Bundled third-party code and notices

No third-party source code, vendor directory, JavaScript bundle, font, image, or other third-party asset
is bundled with Coin-System. No third-party copyright or license notice has been removed. Any future
distribution of third-party code must retain that component's copyright and license notices and comply
with its terms.

This overview is an engineering compliance summary, not legal advice. The AGPL status of Pelican and
the proprietary status of Coin-System should be reviewed by qualified legal counsel before a commercial
or public release.
