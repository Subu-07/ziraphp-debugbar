<?php

declare(strict_types=1);

namespace ZiraPHP\DebugBar\Tests;

use PHPUnit\Framework\TestCase;
use ZiraPHP\DebugBar\Html;

final class HtmlTest extends TestCase
{
    public function testEscapes(): void
    {
        self::assertSame('&lt;a href=&quot;x&quot;&gt;&#039;', Html::e('<a href="x">\''));
        self::assertSame('5', Html::e(5));
        self::assertSame('', Html::e(null));
    }

    public function testTablesAndGrids(): void
    {
        self::assertSame('<p class="zdb-empty">Nothing</p>', Html::table([], 'Nothing'));
        self::assertSame('<table><tr><th>a&amp;b</th><td>&lt;i&gt;</td></tr></table>', Html::table(['a&b' => '<i>']));

        $grid = Html::grid(['A', 'B'], [['1', 2], ['3', null]], 'None', ['', 'zdb-warn']);
        self::assertSame(
            '<table class="zdb-grid"><tr><th>A</th><th>B</th></tr><tr><td>1</td><td>2</td></tr>'
            . '<tr class="zdb-warn"><td>3</td><td></td></tr></table>',
            $grid,
        );
        self::assertSame('<p class="zdb-empty">None</p>', Html::grid(['A'], []));
    }

    public function testSensitiveNames(): void
    {
        self::assertTrue(Html::sensitive('Authorization'));
        self::assertTrue(Html::sensitive('X-CSRF-Token'));
        self::assertTrue(Html::sensitive('api_key'));
        self::assertFalse(Html::sensitive('Accept'));
    }

    public function testExport(): void
    {
        self::assertSame('text', Html::export('text'));
        self::assertSame('1.5', Html::export(1.5));
        self::assertSame('true', Html::export(true));
        self::assertSame('null', Html::export(null));
        self::assertSame('stdClass', Html::export(new \stdClass()));
        self::assertSame('{"a":[1,2]}', Html::export(['a' => [1, 2]]));
        self::assertSame('"str"', Html::export(new class () implements \Stringable {
            public function __toString(): string
            {
                return 'str';
            }
        }));
        self::assertSame('abc…', Html::export('abcdef', 3));
    }

    public function testFormatsDurationsAndSizes(): void
    {
        self::assertSame('1.25 ms', Html::milliseconds(1.25));
        self::assertSame('12.5 ms', Html::milliseconds(12.5));
        self::assertSame('1.50 s', Html::milliseconds(1500.0));
        self::assertSame('2.0 KB', Html::bytes(2048));
        self::assertSame('3.0 MB', Html::bytes(3 * 1048576));
    }
}
