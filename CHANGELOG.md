# Changelog

All notable changes to this package are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the package
follows [Semantic Versioning](https://semver.org/). Until 1.0, minor versions
may contain breaking changes.

## [0.1.0] - 2026-12-04

### Added

- `DebugBar`, holding the collectors and rendering a toolbar of HTML and CSS
  with no JavaScript.
- `DebugBarMiddleware`, adding the toolbar to HTML pages and a
  `Server-Timing` header to every response.
- Collectors for the request and route (`RequestCollector`), timing and
  memory (`TimeCollector`), log messages (`LogCollector`), database queries
  with repeated-statement warnings (`QueryCollector`) and Twig templates
  (`TemplateCollector`).
- `DebugBarServiceProvider`, enabled in debug mode, configured from
  `config/debugbar.php`, connecting `ziraphp/logging`, Monolog, `ziraphp/orm`
  and Twig when installed, and discoverable by `ziraphp/service-provider`.

[0.1.0]: https://github.com/Subu-07/ziraphp-debugbar/releases/tag/v0.1.0
