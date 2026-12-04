<?php

declare(strict_types=1);

namespace ZiraPHP\DebugBar\Tests\Collector;

use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Extension\ProfilerExtension;
use Twig\Loader\ArrayLoader;
use ZiraPHP\DebugBar\Collector\TemplateCollector;

final class TemplateCollectorTest extends TestCase
{
    public function testListsRenderedTemplatesWithNesting(): void
    {
        $collector = new TemplateCollector();
        $twig = new Environment(new ArrayLoader([
            'page.html.twig' => '<h1>{{ title }}</h1>{% include "partial.html.twig" %}',
            'partial.html.twig' => '<p>partial</p>',
        ]));
        $twig->addExtension(new ProfilerExtension($collector->getProfile()));

        $twig->render('page.html.twig', ['title' => 'Hello']);
        $collector->collect(new ServerRequest('GET', '/'), new Response());

        $templates = $collector->getTemplates();
        self::assertSame(['page.html.twig', 'partial.html.twig'], array_column($templates, 'name'));
        self::assertSame([0, 1], array_column($templates, 'depth'));
        self::assertSame('2', $collector->getBadge());
        self::assertFalse($collector->hasWarning());
        self::assertStringContainsString('  partial.html.twig', $collector->renderPanel());

        $timing = $collector->getServerTiming();
        self::assertSame('views', $timing[0]['name']);
        self::assertGreaterThanOrEqual(0.0, $timing[0]['duration']);
    }

    public function testResetClearsTheProfile(): void
    {
        $collector = new TemplateCollector();
        $twig = new Environment(new ArrayLoader(['a.twig' => 'a']));
        $twig->addExtension(new ProfilerExtension($collector->getProfile()));
        $twig->render('a.twig');

        $collector->reset();
        $collector->collect(new ServerRequest('GET', '/'), new Response());

        self::assertSame([], $collector->getTemplates());
        self::assertSame('', $collector->getBadge());
        self::assertSame([], $collector->getServerTiming());
        self::assertStringContainsString('No templates were rendered.', $collector->renderPanel());
        self::assertSame('templates', $collector->getName());
        self::assertSame('Templates', $collector->getTitle());
    }
}
