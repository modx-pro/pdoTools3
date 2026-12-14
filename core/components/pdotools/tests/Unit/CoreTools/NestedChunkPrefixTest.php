<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Unit\CoreTools;

use ModxPro\PdoTools\CoreTools;
use ModxPro\PdoTools\Tests\TestCase;

class NestedChunkPrefixTest extends TestCase
{
    private function toolsForChunk(string $content, array $config = []): CoreTools
    {
        $element = new \MODX\Revolution\modChunk();
        $element->name = 'testchunk45';
        $element->setContent($content);
        $element->setProperties([]);

        $modx = new class($element) extends \MODX\Revolution\modX {
            /** @var \MODX\Revolution\modChunk */
            public $fakeElement;

            public function __construct($element)
            {
                parent::__construct();
                $this->fakeElement = $element;
            }

            public function getObject($class, $criteria = null)
            {
                return $this->fakeElement;
            }
        };

        // setConfig() re-reads useFenom from pdotools_fenom_default,
        // so pin it off there to actually exercise the non-Fenom path
        // instead of Fenom's early return on non-Fenom content.
        $modx->config['pdotools_fenom_default'] = false;

        return new CoreTools($modx, array_merge(['useFenom' => false], $config));
    }

    public function testQuickPlaceholderInsertsContentWhenPropertyPresent(): void
    {
        // #45: <!--pdotools_introtext <em>[[+introtext]]</em>--> is a
        // 2.x quick placeholder: with introtext present, its content
        // is substituted at [[+introtext]] and the comment is gone.
        $tools = $this->toolsForChunk(
            '[[+introtext]]<!--pdotools_introtext <em>[[+introtext]]</em>--> (id=[[+id]])'
        );

        $output = $tools->getChunk('testchunk45', ['introtext' => 'Intro', 'id' => 7]);

        $this->assertSame('<em>Intro</em> (id=7)', $output);
        $this->assertStringNotContainsString('<!--pdotools_', $output);
    }

    public function testQuickPlaceholderClearsWhenPropertyEmpty(): void
    {
        $tools = $this->toolsForChunk(
            '[[+introtext]]<!--pdotools_introtext <em>[[+introtext]]</em>--> (id=[[+id]])'
        );

        $output = $tools->getChunk('testchunk45', ['introtext' => '', 'id' => 7]);

        $this->assertSame(' (id=7)', $output);
        $this->assertStringNotContainsString('<!--pdotools_', $output);
    }

    public function testBangQuickPlaceholderInsertsWhenPropertyEmpty(): void
    {
        $tools = $this->toolsForChunk(
            '[[+introtext]]<!--pdotools_!introtext <em>none</em>-->'
        );

        $this->assertSame(
            '<em>none</em>',
            $tools->getChunk('testchunk45', ['introtext' => ''])
        );
        $this->assertSame(
            'Intro',
            $tools->getChunk('testchunk45', ['introtext' => 'Intro'])
        );
    }

    public function testCommentDoesNotLeakIntoParseChunk(): void
    {
        $tools = $this->toolsForChunk(
            'Hello [[+name]]<!--pdotools_name <b>[[+name]]</b>-->'
        );

        $output = $tools->parseChunk('testchunk45', ['name' => 'World']);

        // parseChunk has no quick-placeholder stage (2.x parity): the
        // comment is extracted at load time and the anchor takes the
        // plain property value.
        $this->assertSame('Hello World', $output);
    }

    public function testCustomNestedChunkPrefix(): void
    {
        $tools = $this->toolsForChunk(
            '[[+x]]<!--myprefix_x <i>[[+x]]</i>-->',
            ['nestedChunkPrefix' => 'myprefix_']
        );

        $output = $tools->getChunk('testchunk45', ['x' => 'val']);

        $this->assertSame('<i>val</i>', $output);
    }

    public function testRegexMetacharsInPrefixAreQuoted(): void
    {
        $tools = $this->toolsForChunk(
            '[[+x]]<!--a.b#c-_x <i>[[+x]]</i>-->',
            ['nestedChunkPrefix' => 'a.b#c-_']
        );

        $output = $tools->getChunk('testchunk45', ['x' => 'val']);

        $this->assertSame('<i>val</i>', $output);
    }

    public function testEmptyPrefixDisablesExtraction(): void
    {
        $tools = $this->toolsForChunk(
            '[[+x]]<!--pdotools_x <i>[[+x]]</i>-->',
            ['nestedChunkPrefix' => '']
        );

        $output = $tools->getChunk('testchunk45', ['x' => 'val']);

        // Opt-out: with an empty prefix the mechanism is disabled and
        // the comment is left untouched (guard against '<!--' matching
        // every HTML comment).
        $this->assertStringContainsString('<!--pdotools_x', $output);
    }

    public function testParseChunkFileWithZeroContent(): void
    {
        // #99: a @FILE element whose whole content is '0' must load
        // (file_get_contents result was checked as a boolean).
        $dir = sys_get_temp_dir() . '/pdotools99-' . uniqid('', true);
        mkdir($dir, 0777, true);
        file_put_contents($dir . '/zero99.tpl', '0');
        file_put_contents($dir . '/zero99.php', '0');
        file_put_contents($dir . '/empty99.tpl', '');

        try {
            $modx = new class extends \MODX\Revolution\modX {
                public function newObject($class, $fields = [])
                {
                    // Stub elements have no set(): name is a public property.
                    // The snippet flavour extends stub modScript: the @FILE
                    // branch writes _scriptName via getScriptName() there.
                    $object = $class === 'modSnippet'
                        ? new class extends \MODX\Revolution\modScript {
                            /** @var string */
                            public $_scriptName = '';

                            public function getScriptName()
                            {
                                return '';
                            }
                        }
                        : new \MODX\Revolution\modChunk();
                    $object->name = (string)($fields['name'] ?? '');

                    return $object;
                }
            };
            // Same pdotools_fenom_default pin as in toolsForChunk().
            $modx->config['pdotools_fenom_default'] = false;
            $tools = new CoreTools($modx, [
                'useFenom' => false,
                'elementsPath' => $dir . '/',
            ]);

            $this->assertSame('0', $tools->parseChunk('@FILE zero99.tpl', ['x' => 1]));
            $this->assertSame('0', $tools->parseChunk('@FILE zero99.tpl'));
            $this->assertSame('0', $tools->getChunk('@FILE zero99.tpl', ['x' => 1]));
            // Empty file: element loads with empty content; parseChunk's
            // dump branch (gate from #85) still applies, getChunk does not dump.
            $this->assertSame('', $tools->getChunk('@FILE empty99.tpl', ['x' => 1]));
            $this->assertStringContainsString(
                '&#91;x&#93;',
                $tools->parseChunk('@FILE empty99.tpl', ['x' => 1])
            );

            // The @FILE branch is shared by element types: a '0' snippet
            // file loads too (via reflection, runSnippet needs a real
            // modSnippet the stubs do not provide).
            $loadElement = new \ReflectionMethod(CoreTools::class, '_loadElement');
            // Snippet files must carry the .php extension (allowlist).
            $snippetData = $loadElement->invoke($tools, '@FILE zero99.php', 'modSnippet', []);
            $this->assertSame('0', $snippetData['content']);
        } finally {
            @unlink($dir . '/zero99.tpl');
            @unlink($dir . '/zero99.php');
            @unlink($dir . '/empty99.tpl');
            @rmdir($dir);
        }
    }

    public function testFileFilterConfinesToElementsPath(): void
    {
        // #151: with filterPath on, @FILE names resolve via realpath
        // inside the elements path: '..' staying inside works,
        // escapes are refused like missing files. The old regex
        // stripping dots mangled legitimate paths instead.
        $base = sys_get_temp_dir() . '/pdotools151-' . uniqid('', true);
        $root = $base . '/root';
        mkdir($root . '/sub', 0777, true);
        mkdir($base . '/root-evil', 0777, true);
        file_put_contents($root . '/inside151.tpl', 'INSIDE151');
        file_put_contents($base . '/outside151.tpl', 'OUTSIDE151');
        file_put_contents($base . '/root-evil/evil151.tpl', 'EVIL151');

        try {
            $modx = new class extends \MODX\Revolution\modX {
                public function newObject($class, $fields = [])
                {
                    $object = new \MODX\Revolution\modChunk();
                    $object->name = (string)($fields['name'] ?? '');

                    return $object;
                }
            };
            $modx->config['pdotools_fenom_default'] = false;

            $filtered = new CoreTools($modx, [
                'useFenom' => false,
                'elementsPath' => $root . '/',
                'filterPath' => true,
            ]);
            $this->assertSame('INSIDE151', $filtered->parseChunk('@FILE sub/../inside151.tpl'));
            $this->assertSame('INSIDE151', $filtered->parseChunk('@FILE inside151.tpl'));
            $this->assertSame('INSIDE151', $filtered->parseChunk('@FILE sub\\..\\inside151.tpl'));
            $this->assertSame('', $filtered->parseChunk('@FILE ../outside151.tpl'));
            // Missing file under the root: same refusal path.
            $this->assertSame('', $filtered->parseChunk('@FILE missing151.tpl'));

            // Missing elements root entirely: same refusal again.
            $rootless = new CoreTools($modx, [
                'useFenom' => false,
                'elementsPath' => $base . '/no-such-root/',
                'filterPath' => true,
            ]);
            $this->assertSame('', $rootless->parseChunk('@FILE inside151.tpl'));
            // Sibling directory sharing the root name prefix is outside.
            $this->assertSame('', $filtered->parseChunk('@FILE ../root-evil/evil151.tpl'));
            // The root directory itself is not a file element.
            $this->assertSame('', $filtered->parseChunk('@FILE'));

            $unfiltered = new CoreTools($modx, [
                'useFenom' => false,
                'elementsPath' => $root . '/',
                'filterPath' => false,
            ]);
            $this->assertSame('OUTSIDE151', $unfiltered->parseChunk('@FILE ../outside151.tpl'));
        } finally {
            @unlink($root . '/inside151.tpl');
            @unlink($base . '/outside151.tpl');
            @unlink($base . '/root-evil/evil151.tpl');
            @rmdir($root . '/sub');
            @rmdir($root . '-evil');
            @rmdir($root);
            @rmdir($base);
        }
    }

    public function testEmptyElementNameDoesNotWarn(): void
    {
        // #100: '@CHUNK' without a name recurses into _loadElement('')
        // where $cache_name[0] used to raise "Uninitialized string
        // offset 0" on PHP 8. Empty names load nothing (no warning).
        $tools = $this->toolsForChunk('CHUNK100_MARKER');

        $loadElement = new \ReflectionMethod(CoreTools::class, '_loadElement');
        $this->assertFalse($loadElement->invoke($tools, '', 'modChunk', []));
        $this->assertFalse($loadElement->invoke($tools, '!', 'modChunk', []));
        $this->assertFalse($loadElement->invoke($tools, '@SNIPPET', 'modSnippet', []));

        // '@TEMPLATE' without a name still takes the row template.
        $templateData = $loadElement->invoke($tools, '@TEMPLATE', 'modTemplate', ['template' => 'testchunk45']);
        $this->assertStringContainsString('CHUNK100_MARKER', (string)$templateData['content']);
        $this->assertSame('', $tools->parseChunk('@CHUNK'));
        $this->assertSame('', $tools->getChunk('@CHUNK'));
        $this->assertStringContainsString(
            '&#91;x&#93;',
            $tools->parseChunk('@CHUNK', ['x' => 1])
        );

        // The '!' uncacheable prefix keeps working on real names.
        $bangData = $loadElement->invoke($tools, '!testchunk45', 'modChunk', []);
        $this->assertFalse($bangData['cacheable']);
    }

    public function testMissingPropertyIsTreatedAsEmpty(): void
    {
        $tools = $this->toolsForChunk(
            '[[+x]]<!--pdotools_x <i>[[+x]]</i>-->'
        );

        $output = $tools->getChunk('testchunk45', ['other' => 1]);

        $this->assertSame('', $output);
    }

    public function testParseChunkTreatsZeroContentAsContent(): void
    {
        // #85: content '0' is valid content; empty() called it missing
        // and parseChunk returned the properties dump instead.
        $tools = $this->toolsForChunk('0');

        $this->assertSame('0', $tools->parseChunk('testchunk45', ['x' => 1]));
        $this->assertSame('0', $tools->parseChunk('testchunk45'));

        // An actually empty chunk still takes the dump branch.
        $emptyTools = $this->toolsForChunk('');
        $dump = $emptyTools->parseChunk('testchunk45', ['x' => 1]);
        $this->assertStringContainsString('&#91;x&#93; =&gt; 1', $dump);
    }

    public function testParseChunkInlineZeroIsContent(): void
    {
        // #85: the exact repro from the issue through the @INLINE path.
        $modx = new class extends \MODX\Revolution\modX {
            public function newObject($class, $fields = [])
            {
                $object = new class {
                    private $content = '';
                    private $fields = [];

                    public function setContent($content)
                    {
                        $this->content = $content;
                    }

                    public function getContent()
                    {
                        return $this->content;
                    }

                    public function setProperties($properties)
                    {
                    }

                    public function getProperties()
                    {
                        return [];
                    }

                    public function getPropertySet($name)
                    {
                        return [];
                    }

                    public function get($key)
                    {
                        return $this->fields[$key] ?? null;
                    }

                    public function set($key, $value)
                    {
                        $this->fields[$key] = $value;
                    }
                };
                foreach ((array)$fields as $key => $value) {
                    $object->set($key, $value);
                }

                return $object;
            }
        };
        $modx->config['pdotools_fenom_default'] = false;
        $tools = new CoreTools($modx, ['useFenom' => false]);

        $this->assertSame('0', $tools->parseChunk('@INLINE 0', ['x' => 1]));
        $this->assertSame('0', $tools->parseChunk('@INLINE 0'));
    }
}
