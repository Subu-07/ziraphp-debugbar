<?php

declare(strict_types=1);

namespace ZiraPHP\DebugBar\Collector;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/** One tab of the debug bar. */
interface CollectorInterface
{
    /** A unique id such as "queries". */
    public function getName(): string;

    public function getTitle(): string;

    /** Clear data from the previous request. Called before each request. */
    public function reset(): void;

    /** Gather data once the response exists. */
    public function collect(ServerRequestInterface $request, ResponseInterface $response): void;

    /** Short text shown in the bar, such as "3 queries"; "" for none. */
    public function getBadge(): string;

    /** Whether the badge should stand out, e.g. when errors were logged. */
    public function hasWarning(): bool;

    /** The panel's HTML. Every value in it must be escaped. */
    public function renderPanel(): string;
}
