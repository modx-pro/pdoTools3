<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Unit\CoreTools;

use ModxPro\PdoTools\CoreTools;
use ModxPro\PdoTools\Tests\TestCase;

class CheckPermissionsTest extends TestCase
{
    /**
     * @param string|array<int, string> $pk
     * @param callable $deny receives the hydrated _fields array, true = deny
     */
    private function makeTools($pk, callable $deny): CoreTools
    {
        $modx = new class($pk, $deny) extends \MODX\Revolution\modX {
            /** @var string|array<int, string> */
            public $pkValue;
            /** @var callable */
            private $deny;

            public function __construct($pk, callable $deny)
            {
                parent::__construct();
                $this->pkValue = $pk;
                $this->deny = $deny;
            }

            public function getPK($class)
            {
                return $this->pkValue;
            }

            public function newObject($class, $fields = [])
            {
                $deny = $this->deny;

                return new class($deny) extends \MODX\Revolution\modAccessibleObject {
                    /** @var callable */
                    private $deny;

                    public function __construct(callable $deny)
                    {
                        $this->deny = $deny;
                    }

                    public function fromArray($data, $keyField = '', $raw = false, $cacheFlag = null)
                    {
                        $this->_fields = array_merge($this->_fields, (array)$data);

                        return true;
                    }

                    public function checkPolicy($permissions = '')
                    {
                        return !($this->deny)($this->_fields);
                    }
                };
            }
        };

        return new CoreTools($modx, [
            'class' => 'FakeClass',
            'checkPermissions' => 'list',
        ]);
    }

    public function testCheckPermissionsUsesClassPkInsteadOfHardcodedId(): void
    {
        // #88: the PK is class-defined and need not be 'id'. Reading
        // $row['id'] verbatim warned, bound a null id, and leaked rows
        // whose real PK field was present.
        $tools = $this->makeTools('uid', static fn($f) => ($f['uid'] ?? null) === 2);

        $rows = [
            ['uid' => 1, 'pagetitle' => 'public'],
            ['uid' => 2, 'pagetitle' => 'protected'],
            3,
        ];

        $this->assertSame(
            [0 => ['uid' => 1, 'pagetitle' => 'public'], 2 => 3],
            $tools->checkPermissions($rows)
        );
    }

    public function testScalarDeniedRowIsExcluded(): void
    {
        $tools = $this->makeTools('uid', static fn($f) => ($f['uid'] ?? null) === 2);

        $this->assertSame([0 => 1, 2 => 3], $tools->checkPermissions([1, 2, 3]));
    }

    public function testCompositePkFailsClosedWhenComponentMissing(): void
    {
        $tools = $this->makeTools(
            ['a', 'b'],
            static fn($f) => ($f['a'] ?? null) === 1 && ($f['b'] ?? null) === 2
        );

        $rows = [
            ['a' => 1, 'b' => 2],
            ['a' => 1, 'b' => 3],
            ['a' => 1],
        ];

        $this->assertSame([1 => ['a' => 1, 'b' => 3]], $tools->checkPermissions($rows));
    }

    public function testHydratedNonPkFieldDrivesPolicy(): void
    {
        // Real modElement/modCategory findPolicy() binds 'category', not
        // the PK — hydration from the row must carry it through.
        $tools = $this->makeTools('id', static fn($f) => ($f['category'] ?? null) === 5);

        $rows = [
            ['id' => 1, 'category' => 5],
            ['id' => 2, 'category' => 1],
        ];

        $this->assertSame([1 => ['id' => 2, 'category' => 1]], $tools->checkPermissions($rows));
    }

    public function testRowWithoutPkIsExcludedFailClosed(): void
    {
        // Without the PK in the row the policy cannot be bound; the row
        // must be excluded rather than pass through unchecked (#88).
        // (Fetch prevents this shape by forcing the PK into the select.)
        $tools = $this->makeTools('uid', static fn($f) => false);

        $this->assertSame([], $tools->checkPermissions([['pagetitle' => 'no-pk-here']]));
    }

    public function testPkKeyCaseDifferenceStillBindsPolicy(): void
    {
        // #88 Codecov follow-up: FETCH_ASSOC may return the PK under a
        // differently-cased key (e.g. 'UID'); the case-insensitive
        // fallback must still bind it into _fields['uid'].
        $tools = $this->makeTools('uid', static fn($f) => ($f['uid'] ?? null) === 2);

        $rows = [
            ['UID' => 1, 'pagetitle' => 'public'],
            ['UID' => 2, 'pagetitle' => 'protected'],
        ];

        $this->assertSame(
            [0 => ['UID' => 1, 'pagetitle' => 'public']],
            $tools->checkPermissions($rows)
        );
    }

    public function testScalarRowWithCompositePkFailsClosed(): void
    {
        // #88 Codecov follow-up: a scalar row cannot carry every
        // component of a composite PK, so it is excluded fail-closed
        // even when checkPolicy would allow it.
        $tools = $this->makeTools(['a', 'b'], static fn($f) => false);

        $rows = [
            ['a' => 1, 'b' => 3],
            5,
        ];

        $this->assertSame([0 => ['a' => 1, 'b' => 3]], $tools->checkPermissions($rows));
    }
}
