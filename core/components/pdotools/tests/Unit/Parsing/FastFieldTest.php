<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Unit\Parsing;

use ModxPro\PdoTools\CoreTools;
use ModxPro\PdoTools\Parsing\Parser;
use ModxPro\PdoTools\Tests\TestCase;
use MODX\Revolution\modResource;

/**
 * #91: FastField [[#id.field]] must return falsy field values
 * (0, '0', '', false) instead of treating them as missing and
 * falling through both branches to an empty output.
 */
class FastFieldTest extends TestCase
{
    private function parserForFields(array $fields, array $tvValues = []): Parser
    {
        $resource = new class($fields, $tvValues) {
            private array $fields;
            private array $tvValues;

            public function __construct(array $fields, array $tvValues)
            {
                $this->fields = $fields;
                $this->tvValues = $tvValues;
            }

            public function get($key)
            {
                return $this->fields[$key] ?? null;
            }

            public function getContent()
            {
                return 'CONTENT91';
            }

            public function getTVValue($key)
            {
                return $this->tvValues[$key] ?? '';
            }

            public function toArray()
            {
                return $this->fields;
            }
        };

        $modx = new class($resource) extends \MODX\Revolution\modX {
            private object $fakeResource;

            public function __construct(object $resource)
            {
                parent::__construct();
                $this->fakeResource = $resource;
            }

            public function getObject($class, $criteria = null)
            {
                return $class === modResource::class ? $this->fakeResource : null;
            }
        };

        return new Parser($modx, new CoreTools($modx, []));
    }

    public function testFalsyFieldValuesAreReturned(): void
    {
        $parser = $this->parserForFields([
            'menuindex' => 0,
            'longtitle' => '',
            'deleted' => false,
            'pagetitle' => 'Title91',
        ]);

        $this->assertSame(0, $parser->processTag(['[[', '#5.menuindex', ']]']));
        $this->assertSame('', $parser->processTag(['[[', '#5.longtitle', ']]']));
        // false is normalized to '': the parent parser treats a false
        // return as "not processed" and would leave the literal tag.
        $this->assertSame('', $parser->processTag(['[[', '#5.deleted', ']]']));
        $this->assertSame('Title91', $parser->processTag(['[[', '#5.pagetitle', ']]']));
    }

    public function testStringZeroFieldIsReturned(): void
    {
        $parser = $this->parserForFields(['longtitle' => '0']);

        $this->assertSame('0', $parser->processTag(['[[', '#5.longtitle', ']]']));
    }

    public function testNestedFalsyArrayLeafRendersAsValue(): void
    {
        // #91 (Codecov follow-up): nested falsy leaves of an array field
        // go through the same branch: false leaf renders empty, 0 renders 0.
        $parser = $this->parserForFields([
            'arrfield' => ['sub' => false, 'zero' => 0],
        ]);

        $this->assertSame('', $parser->processTag(['[[', '#5.arrfield.sub', ']]']));
        $this->assertSame(0, $parser->processTag(['[[', '#5.arrfield.zero', ']]']));
    }

    public function testAbsentFieldFallsThroughToTvValue(): void
    {
        $parser = $this->parserForFields([], ['zero91' => '0', 'mark91' => 'MARK91']);

        $this->assertSame('0', $parser->processTag(['[[', '#5.zero91', ']]']));
        $this->assertSame('MARK91', $parser->processTag(['[[', '#5.mark91', ']]']));
        $this->assertSame('', $parser->processTag(['[[', '#5.absent91', ']]']));
    }
}
