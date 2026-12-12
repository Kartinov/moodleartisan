<?php

declare(strict_types=1);

namespace MoodleArtisan\Tests\Unit;

use MoodleArtisan\Support\PluginValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PluginValidator::class)]
final class PluginValidatorTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/moodleartisan-pv-' . bin2hex(random_bytes(4));
        mkdir($this->tempDir . '/lang/en', 0777, true);
        mkdir($this->tempDir . '/classes/privacy', 0777, true);
        mkdir($this->tempDir . '/classes/route/api', 0777, true);
        mkdir($this->tempDir . '/db', 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->tempDir);
    }

    public function testCatchesSystemContextVariantsAndMissingMoodleInternal(): void
    {
        // version.php without MOODLE_INTERNAL
        file_put_contents($this->tempDir . '/version.php', <<<'EOT'
<?php
/**
 * Version.
 * @package mod_sample
 * @license http://www.gnu.org/copyleft/gpl.html GNU General Public License
 */
$plugin->component = 'mod_sample';
$plugin->version = 2026121200;
$plugin->requires = 2026100500;
EOT);

        file_put_contents($this->tempDir . '/LICENSE', 'GPL');
        file_put_contents($this->tempDir . '/lang/en/sample.php', <<<'EOT'
<?php
/**
 * Strings.
 * @package mod_sample
 * @license http://www.gnu.org/copyleft/gpl.html GNU General Public License
 */
defined('MOODLE_INTERNAL') || die();
$string['pluginname'] = 'Sample';
$string['privacy:metadata'] = 'None';
EOT);
        file_put_contents($this->tempDir . '/classes/privacy/provider.php', <<<'EOT'
<?php
/**
 * Privacy.
 * @package mod_sample
 * @license http://www.gnu.org/copyleft/gpl.html GNU General Public License
 */
namespace mod_sample\privacy;
class provider {}
EOT);

        // Route file using \context_system::instance($cm->id)
        file_put_contents($this->tempDir . '/classes/route/api/example_api.php', <<<'EOT'
<?php
/**
 * Route.
 * @package mod_sample
 * @license http://www.gnu.org/copyleft/gpl.html GNU General Public License
 */
namespace mod_sample\route\api;
class example_api {
    public function test(object $cm): void {
        require_capability('mod/sample:view', \context_system::instance($cm->id));
    }
}
EOT);

        // Route file using \core\context\system::instance()
        file_put_contents($this->tempDir . '/classes/route/api/other_api.php', <<<'EOT'
<?php
/**
 * Route 2.
 * @package mod_sample
 * @license http://www.gnu.org/copyleft/gpl.html GNU General Public License
 */
namespace mod_sample\route\api;
class other_api {
    public function test(): void {
        require_capability('mod/sample:view', \core\context\system::instance());
    }
}
EOT);

        $validator = new PluginValidator();
        $result = $validator->validate($this->tempDir);

        self::assertFalse($result['valid']);
        $joined = implode("\n", $result['errors']);
        self::assertStringContainsString("Missing defined('MOODLE_INTERNAL') || die(); guard in version.php.", $joined);
        self::assertStringContainsString('Contextual security bug in classes/route/api/example_api.php', $joined);
        self::assertStringContainsString('Contextual security bug in classes/route/api/other_api.php', $joined);
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = scandir($dir);
        if ($items === false) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_dir($path)) {
                $this->removeDir($path);
            } else {
                unlink($path);
            }
        }
        rmdir($dir);
    }
}
