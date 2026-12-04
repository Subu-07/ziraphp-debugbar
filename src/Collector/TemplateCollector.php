<?php

declare(strict_types=1);

namespace ZiraPHP\DebugBar\Collector;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Twig\Profiler\Profile;
use ZiraPHP\DebugBar\Html;

/**
 * Twig templates rendered during the request (needs twig/twig). Add
 * ProfilerExtension with getProfile() to the Twig environment; the service
 * provider does this for ziraphp/templating.
 */
final class TemplateCollector implements CollectorInterface, ServerTimingInterface
{
    /** @var list<array{name: string, milliseconds: float, depth: int}> */
    private array $templates = [];

    private float $total = 0.0;

    public function __construct(private readonly Profile $profile = new Profile())
    {
    }

    public function getProfile(): Profile
    {
        return $this->profile;
    }

    public function getName(): string
    {
        return 'templates';
    }

    public function getTitle(): string
    {
        return 'Templates';
    }

    public function reset(): void
    {
        $this->profile->reset();
        $this->templates = [];
        $this->total = 0.0;
    }

    public function collect(ServerRequestInterface $request, ResponseInterface $response): void
    {
        $this->templates = [];
        $this->total = 0.0;
        foreach ($this->profile->getProfiles() as $profile) {
            $this->walk($profile, 0);
        }
    }

    /** @return list<array{name: string, milliseconds: float, depth: int}> */
    public function getTemplates(): array
    {
        return $this->templates;
    }

    public function getBadge(): string
    {
        return $this->templates === [] ? '' : (string) count($this->templates);
    }

    public function hasWarning(): bool
    {
        return false;
    }

    public function renderPanel(): string
    {
        $rows = [];
        foreach ($this->templates as $template) {
            $rows[] = [
                str_repeat('  ', $template['depth']) . $template['name'],
                Html::milliseconds($template['milliseconds']),
            ];
        }

        return Html::grid(['Template', 'Took'], $rows, 'No templates were rendered.');
    }

    public function getServerTiming(): array
    {
        if ($this->templates === []) {
            return [];
        }

        return [['name' => 'views', 'duration' => $this->total, 'description' => 'Templates']];
    }

    private function walk(Profile $profile, int $depth): void
    {
        if ($profile->isTemplate()) {
            $milliseconds = $profile->getDuration() * 1000.0;
            $this->templates[] = [
                'name' => $profile->getTemplate(),
                'milliseconds' => $milliseconds,
                'depth' => $depth,
            ];
            if ($depth === 0) {
                $this->total += $milliseconds;
            }
            ++$depth;
        }
        foreach ($profile->getProfiles() as $child) {
            $this->walk($child, $depth);
        }
    }
}
