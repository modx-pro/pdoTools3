<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Unit\Resolvers;

use ModxPro\PdoTools\Tests\TestCase;

class ResolverParserFakeSetting53
{
    public array $fields = [];
    public bool $saved = false;
    public bool $removed = false;

    public function fromArray(array $fields, $restrict = false, $rawValues = false, $excludeEmpty = false): bool
    {
        $this->fields = array_merge($this->fields, $fields);

        return true;
    }

    public function save(): bool
    {
        $this->saved = true;

        return true;
    }

    public function remove(): bool
    {
        $this->removed = true;

        return true;
    }
}

class ResolverParserFakeXpdo53
{
    /** @var array<int, array> Recorded getObject criteria, in call order */
    public array $queries = [];
    public ?ResolverParserFakeSetting53 $existing = null;
    public ?ResolverParserFakeSetting53 $created = null;

    public function getObject($class, array $criteria = [])
    {
        $this->queries[] = $criteria;
        if ($this->existing !== null
            && (!isset($criteria['key']) || ($this->existing->fields['key'] ?? null) === $criteria['key'])
            && (!isset($criteria['value']) || ($this->existing->fields['value'] ?? null) === $criteria['value'])
        ) {
            return $this->existing;
        }

        return null;
    }

    public function newObject($class): ResolverParserFakeSetting53
    {
        $this->created = new ResolverParserFakeSetting53();

        return $this->created;
    }
}

class ResolverParserFakeTransport53
{
    public ResolverParserFakeXpdo53 $xpdo;

    public function __construct(ResolverParserFakeXpdo53 $xpdo)
    {
        $this->xpdo = $xpdo;
    }
}

class ResolverParserTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        // The resolver references xPDOTransport unqualified from global
        // scope, as the transport includes it. In the unit environment
        // the real class may be absent (no MODX core): alias it when
        // available, otherwise stub the constants it uses (values
        // mirror xPDO\Transport\xPDOTransport in MODX 3).
        if (!class_exists('xPDOTransport', false)) {
            if (class_exists(\xPDO\Transport\xPDOTransport::class)) {
                class_alias(\xPDO\Transport\xPDOTransport::class, 'xPDOTransport');
            } else {
                eval('class xPDOTransport { const PACKAGE_ACTION = \'package_action\'; const ACTION_INSTALL = 0; const ACTION_UPGRADE = 1; const ACTION_UNINSTALL = 2; }');
            }
        }
    }

    public function testInstallSetsParserWithoutFallingThroughToUninstall(): void
    {
        // #53: install must not reach the uninstall branch (the old
        // value-match guard only saved the setting by accident).
        [$xpdo, $result] = $this->runResolver53(\xPDOTransport::ACTION_INSTALL, null);

        $this->assertTrue($result);
        $this->assertNotNull($xpdo->created);
        $this->assertTrue($xpdo->created->saved);
        $this->assertSame('\ModxPro\PdoTools\Parsing\Parser', $xpdo->created->fields['value'] ?? null);
        $this->assertFalse($xpdo->created->removed);
        // Exactly one lookup (by key only) — no uninstall-branch query.
        $this->assertSame([['key' => 'modParser.class']], $xpdo->queries);
    }

    public function testUpgradeOverwritesParserWithoutFallingThrough(): void
    {
        [$xpdo, $result] = $this->runResolver53(\xPDOTransport::ACTION_UPGRADE, '\MODX\Revolution\Parser');

        $this->assertTrue($result);
        $this->assertNotNull($xpdo->existing);
        $this->assertTrue($xpdo->existing->saved);
        $this->assertSame('\ModxPro\PdoTools\Parsing\Parser', $xpdo->existing->fields['value'] ?? null);
        $this->assertFalse($xpdo->existing->removed);
        $this->assertSame([['key' => 'modParser.class']], $xpdo->queries);
    }

    public function testUninstallRemovesOnlyOwnValue(): void
    {
        // Own = the value the install branch sets.
        [$xpdo, $result] = $this->runResolver53(\xPDOTransport::ACTION_UNINSTALL, '\ModxPro\PdoTools\Parsing\Parser');
        $this->assertTrue($result);
        $this->assertNotNull($xpdo->existing);
        $this->assertTrue($xpdo->existing->removed);
        $this->assertSame(
            [['key' => 'modParser.class', 'value' => '\ModxPro\PdoTools\Parsing\Parser']],
            $xpdo->queries
        );

        // A stock (or foreign) value is not ours to remove.
        [$xpdoKept, $resultKept] = $this->runResolver53(\xPDOTransport::ACTION_UNINSTALL, '\MODX\Revolution\Parser');
        $this->assertTrue($resultKept);
        $this->assertNotNull($xpdoKept->existing);
        $this->assertFalse($xpdoKept->existing->removed);
        $this->assertSame(
            [['key' => 'modParser.class', 'value' => '\ModxPro\PdoTools\Parsing\Parser']],
            $xpdoKept->queries
        );
    }

    /**
     * @return array{0: ResolverParserFakeXpdo53, 1: mixed}
     */
    private function runResolver53(int $action, ?string $existingValue): array
    {
        $xpdo = new ResolverParserFakeXpdo53();
        if ($existingValue !== null) {
            $xpdo->existing = new ResolverParserFakeSetting53();
            $xpdo->existing->fields = ['key' => 'modParser.class', 'value' => $existingValue];
        }
        $object = new ResolverParserFakeTransport53($xpdo);
        $options = [\xPDOTransport::PACKAGE_ACTION => $action];

        $resolverFile = $this->findResolverFile53();
        $code = (string)file_get_contents($resolverFile);
        $code = preg_replace('/^\s*<\?php/', '', $code) ?? $code;

        // The resolver runs in global scope under the transport (it
        // references xPDOTransport unqualified); eval in a global
        // namespace block to reproduce exactly that.
        $result = eval('namespace {' . $code . '}');

        return [$xpdo, $result];
    }

    private function findResolverFile53(): string
    {
        $dir = __DIR__;
        for ($i = 0; $i < 8; $i++) {
            $candidate = $dir . '/_build/resolvers/resolve.parser.php';
            if (is_file($candidate)) {
                return $candidate;
            }
            $dir = dirname($dir);
        }
        self::fail('resolve.parser.php not found walking up from ' . __DIR__);

        return '';
    }
}
