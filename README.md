# ziraphp/debugbar

A debug toolbar for [ZiraPHP](https://github.com/Subu-07/ZiraPHP). In debug
mode, every HTML page gets a bar at the bottom showing what happened during
the request.

- **Request:** method, URL, status, the matched route and its parameters,
  query string and headers. Secrets in headers, cookies and query strings
  are masked, and bodies are never shown.
- **Time:** how long the request took, peak memory, and your own
  measurements.
- **Logs:** everything logged through `ziraphp/logging` or Monolog, with
  warnings and errors highlighted.
- **Queries:** every `ziraphp/orm` query with its bindings and timing.
  Statements that ran more than once are flagged, which usually means an
  N+1 query.
- **Templates:** each Twig template rendered, nested, with its timing.

Every response, including JSON and AJAX responses, also gets a
[`Server-Timing`](https://developer.mozilla.org/docs/Web/HTTP/Headers/Server-Timing)
header, so the timings show up in your browser's network panel.

The toolbar is plain HTML and CSS with no JavaScript, so it works with a
strict Content Security Policy that allows inline styles.

```shell
composer require --dev ziraphp/debugbar
```

Requires PHP 8.2+ and `ziraphp/framework` ^0.1. Twig profiling needs
`twig/twig`; log capture needs `monolog/monolog`.

> **Only use it in development.** The toolbar shows routes, queries and log
> messages. It is off unless the application is in debug mode.

## Setup

With `ziraphp/service-provider`, `DebugBarServiceProvider` is discovered
automatically. In debug mode it pipes `DebugBarMiddleware` and connects the
collectors to `ziraphp/logging`, `ziraphp/orm` and Twig (from
`ziraphp/templating`) when they are installed. To change the defaults, add
`config/debugbar.php`:

```php
// config/debugbar.php
return [
    'enabled' => null,          // defaults to the application's debug mode
    'except' => ['/admin/*'],   // paths that never get the toolbar; * matches anything
];
```

Without `ziraphp/service-provider`, register the provider yourself:

```php
$app->register(new DebugBarServiceProvider());
```

Register it after the providers for logging, the ORM and templating, and
pipe it early, so it sees the whole request. The toolbar is only added to
`text/html` responses that have a `</body>` tag. AJAX and HTMX requests,
downloads and paths in `except` get the `Server-Timing` header only.

## Measuring your own code

```php
use ZiraPHP\DebugBar\DebugBar;

$report = $debugBar->measure('Build report', fn () => $reports->build());
```

Inject `DebugBar` (or `TimeCollector`) from the container. Measurements show
in the Time tab and in `Server-Timing`. For code that does not fit in a
closure, use `startMeasure()` and `stopMeasure()` on `TimeCollector`.

## Logging and queries elsewhere

`LogCollector` is a PSR-3 logger, so you can add it to any logging setup,
and `QueryCollector::record()` takes any query:

```php
$queries->record('select * from users where id = ?', [7], milliseconds: 1.2, connection: 'main');
```

## Your own tabs

Implement `CollectorInterface` and add it to the bar. `renderPanel()` returns
HTML, so escape anything you did not write. Implement `ServerTimingInterface`
as well to add metrics to the header.

```php
use ZiraPHP\DebugBar\Collector\CollectorInterface;

final class CacheCollector implements CollectorInterface
{
    private int $hits = 0;

    public function hit(): void { ++$this->hits; }

    public function getName(): string { return 'cache'; }
    public function getTitle(): string { return 'Cache'; }
    public function reset(): void { $this->hits = 0; }
    public function collect($request, $response): void {}
    public function getBadge(): string { return (string) $this->hits; }
    public function hasWarning(): bool { return false; }
    public function renderPanel(): string { return '<p>' . $this->hits . ' hits</p>'; }
}

$debugBar->addCollector($cacheCollector);
```

## Without the provider

```php
use ZiraPHP\DebugBar\Collector\LogCollector;
use ZiraPHP\DebugBar\Collector\QueryCollector;
use ZiraPHP\DebugBar\Collector\RequestCollector;
use ZiraPHP\DebugBar\Collector\TimeCollector;
use ZiraPHP\DebugBar\DebugBar;
use ZiraPHP\DebugBar\DebugBarMiddleware;

$debugBar = new DebugBar([
    new RequestCollector($router),
    new TimeCollector(),
    $logs = new LogCollector(),
    $queries = new QueryCollector(),
]);
$app->pipe(new DebugBarMiddleware($debugBar, $streamFactory, except: ['/admin/*']));
```

## Development

```shell
composer install
composer check   # tests, PHPStan, Psalm and coding standards
```

## License

MIT. See [LICENSE](LICENSE).
