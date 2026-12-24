<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Unit\Parsing;

use ModxPro\PdoTools\CoreTools;
use ModxPro\PdoTools\Parsing\Fenom\Fenom;
use ModxPro\PdoTools\Tests\TestCase;

class FenomEventRestoreTest extends TestCase
{
    public function testConstructorRestoresOuterEventAfterFenomInit(): void
    {
        $holder = new \stdClass();
        $holder->seen = null;

        $modx = new class($holder) extends \MODX\Revolution\modX {
            /** @var \stdClass */
            public $holder;

            public function __construct(\stdClass $holder)
            {
                parent::__construct();
                $this->holder = $holder;
            }

            public function invokeEvent($name, array $params = [])
            {
                parent::invokeEvent($name, $params);
                $this->holder->seen = $this->event->name ?? null;

                return [];
            }
        };

        $outer = new \stdClass();
        $outer->name = 'OnSiteRefresh';
        $outerClone = clone $outer;
        $modx->event = $outer;
        $modx->Event = $outerClone;

        $tools = new CoreTools($modx, [
            'useFenom' => true,
            'useFenomCache' => false,
            'cachePath' => dirname(__DIR__, 3) . '/tests/tmp/cache/pdotools',
        ]);
        $this->ensureCompileDir(dirname(__DIR__, 3) . '/tests/tmp/cache/pdotools/file');
        new Fenom($modx, $tools);

        $this->assertSame('pdoToolsOnFenomInit', $holder->seen);
        $this->assertSame($outer, $modx->event);
        $this->assertSame('OnSiteRefresh', $modx->event->name);
        $this->assertSame($outerClone, $modx->Event);
        $this->assertSame('OnSiteRefresh', $modx->Event->name);
    }

    public function testStubInvokeEventReplacementDoesNotLeakPastConstructor(): void
    {
        $outer = new \stdClass();
        $outer->name = 'OnSiteRefresh';
        $this->modx->event = $outer;
        $this->modx->Event = clone $outer;

        $this->ensureCompileDir(dirname(__DIR__, 3) . '/tests/tmp/cache/pdotools/file');
        new Fenom($this->modx, $this->pdoTools);

        $this->assertSame($outer, $this->modx->event);
        $this->assertSame('OnSiteRefresh', $this->modx->event->name);
        $this->assertSame('OnSiteRefresh', $this->modx->Event->name);
    }
}
