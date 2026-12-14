<?php

namespace ModxPro\PdoTools\Parsing\Fenom\Providers;

use Fenom\Provider;
use MODX\Revolution\modX;
use ModxPro\PdoTools\CoreTools;

class File extends Provider
{
    /** @var modX $modx */
    public $modx;
    /** @var CoreTools $pdoTools */
    public $pdoTools;
    /** @var string|null Directory captured at construction (#44) */
    private $elementsPath = null;
    /** @var string|null Configured directory before fallback (#97) */
    private $requestedElementsPath = null;

    public function __construct(modX $modx, CoreTools $pdoTools)
    {
        // #97: a missing configured directory used to fall back to
        // MODX_CORE_PATH.'cache/' silently, so file: templates read
        // from the wrong place with nothing in the log. The fallback
        // stays (the Fenom base provider throws on a missing dir),
        // but it is warned about once per missing path.
        $requested = (string)$pdoTools->config('elementsPath');
        $missing = !file_exists($requested);
        $dir = $missing ? MODX_CORE_PATH . 'cache/' : $requested;

        parent::__construct($dir);

        $this->modx = $modx;
        $this->pdoTools = $pdoTools;
        $this->elementsPath = $dir;
        $this->requestedElementsPath = $requested;

        if ($missing) {
            $pdoTools->warnIgnoredParameter(
                'elementsPath',
                'Fenom File provider',
                'directory "' . $requested . '" does not exist; falling back to "' . $dir . '"'
            );
        }
    }

    /**
     * Elements directory this provider was created for (#44).
     *
     * @return string
     */
    public function getElementsPath()
    {
        return $this->elementsPath;
    }

    /**
     * Configured elements directory before the missing-dir fallback
     * (#97), so CoreTools::getFenom() can compare requested paths
     * without re-deriving the fallback.
     *
     * @return string
     */
    public function getRequestedElementsPath()
    {
        return $this->requestedElementsPath;
    }
}
