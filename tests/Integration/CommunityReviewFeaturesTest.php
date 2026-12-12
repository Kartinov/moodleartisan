<?php

declare(strict_types=1);

namespace MoodleArtisan\Tests\Integration;

use MoodleArtisan\Console\Application;
use MoodleArtisan\Console\McpServeCommand;
use MoodleArtisan\Support\ConfigLoader;
use MoodleArtisan\Support\LangFileManager;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use PHPUnit\Framework\TestCase;

final class CommunityReviewFeaturesTest extends TestCase
{
    private string $tmpDir;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/martisan-v02-' . bin2hex(random_bytes(4));
        mkdir($this->tmpDir, 0775, true);
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->tmpDir);
    }

    public function testContextualSecurityInModAndReportRestAndAjaxApis(): void
    {
        $app = new Application();
        $makePlugin = new CommandTester($app->find('make:plugin'));

        // Mod plugin with both REST v2 and AJAX External API
        $modDir = $this->tmpDir . '/mod_quizhelper';
        $code = $makePlugin->execute([
            '--type' => 'mod',
            '--name' => 'quizhelper',
            '--mode' => 'hybrid',
            '--transport' => 'both',
            '--mod-features' => 'backup,events,generator,completion,gradebook,groups,calendar,files,reset,behat,privacy_data',
            '--langs' => 'en,pt_br,es',
            '--output' => $modDir,
        ], ['interactive' => false]);
        self::assertSame(Command::SUCCESS, $code, $makePlugin->getDisplay());

        // Task 01: Mod REST API uses path_coursemodule + context_module, never context_system
        $modRoute = (string) file_get_contents($modDir . '/classes/route/api/example_api.php');
        self::assertStringContainsString('path_coursemodule', $modRoute);
        self::assertStringContainsString('\context_module::instance($cm->id)', $modRoute);
        self::assertStringContainsString('access_denied_exception', $modRoute);
        self::assertStringContainsString("has_capability('mod/quizhelper:view', \$context)", $modRoute);
        self::assertStringNotContainsString('require_capability', $modRoute);
        self::assertStringNotContainsString('context_system', $modRoute);

        // Task 01 + 11: Mod External API uses cmid + context_module
        $modExternal = (string) file_get_contents($modDir . '/classes/external/get_summary.php');
        self::assertStringContainsString('\context_module::instance($cm->id)', $modExternal);
        self::assertStringContainsString("require_capability('mod/quizhelper:view', \$context)", $modExternal);
        self::assertFileExists($modDir . '/db/services.php');

        // Task 02: Enrolment API in example_service and test
        $service = (string) file_get_contents($modDir . '/classes/service/example_service.php');
        self::assertStringContainsString('enrol_get_all_users_courses', $service);
        self::assertStringNotContainsString("count_records('course')", $service);
        $serviceTest = (string) file_get_contents($modDir . '/tests/service/example_service_test.php');
        self::assertStringContainsString('enrol_user', $serviceTest);

        // Task 05: Sorted English + secondary languages
        $langManager = new LangFileManager();
        $enLang = (string) file_get_contents($modDir . '/lang/en/quizhelper.php');
        self::assertTrue($langManager->isAlphabeticallySorted($enLang));
        self::assertFileExists($modDir . '/lang/pt_br/quizhelper.php');
        self::assertFileExists($modDir . '/lang/es/quizhelper.php');

        // Task 06: view.php single query + event trigger
        $viewPhp = (string) file_get_contents($modDir . '/view.php');
        self::assertStringContainsString('get_course((int) $cm->course)', $viewPhp);
        self::assertStringContainsString('course_module_viewed::create', $viewPhp);
        self::assertStringContainsString('set_module_viewed', $viewPhp);

        // Task 07: AMD JS module + uniqid + aria-live
        self::assertFileExists($modDir . '/amd/src/main.js');
        self::assertFileExists($modDir . '/amd/build/main.min.js');
        $viewTpl = (string) file_get_contents($modDir . '/templates/view_page.mustache');
        self::assertStringContainsString("require(['mod_quizhelper/main']", $viewTpl);
        self::assertStringContainsString('{{uniqid}}', $viewTpl);
        self::assertStringContainsString('aria-live="polite"', $viewTpl);

        // Task 08: LICENSE + moodle-ci.yml
        self::assertFileExists($modDir . '/LICENSE');
        self::assertFileExists($modDir . '/.github/workflows/moodle-ci.yml');

        // Task 12: Mustache mod/index.php (no html_table)
        $indexPhp = (string) file_get_contents($modDir . '/index.php');
        self::assertStringNotContainsString('html_table', $indexPhp);
        self::assertFileExists($modDir . '/templates/index_page.mustache');
        self::assertFileExists($modDir . '/classes/output/index_page.php');

        // Task 13: Backup/restore, upgrade.php, event, generator, lifecycle test, behat, privacy userdata, lib.php features
        self::assertFileExists($modDir . '/db/upgrade.php');
        self::assertFileExists($modDir . '/backup/moodle2/backup_quizhelper_activity_task.class.php');
        self::assertFileExists($modDir . '/backup/moodle2/backup_quizhelper_stepslib.php');
        self::assertFileExists($modDir . '/backup/moodle2/restore_quizhelper_activity_task.class.php');
        self::assertFileExists($modDir . '/backup/moodle2/restore_quizhelper_stepslib.php');
        self::assertFileExists($modDir . '/classes/event/course_module_viewed.php');
        self::assertFileExists($modDir . '/tests/generator/lib.php');
        self::assertFileExists($modDir . '/tests/instance_lifecycle_test.php');
        self::assertFileExists($modDir . '/tests/behat/view_activity.feature');
        $libPhp = (string) file_get_contents($modDir . '/lib.php');
        self::assertStringContainsString('FEATURE_BACKUP_MOODLE2 => true', $libPhp);
        self::assertStringContainsString('quizhelper_pluginfile', $libPhp);
        self::assertStringContainsString('quizhelper_reset_userdata', $libPhp);
        self::assertStringContainsString('quizhelper_grade_item_update', $libPhp);
        self::assertStringContainsString('mod_quizhelper_core_calendar_provide_event_action', $libPhp);
        $privacy = (string) file_get_contents($modDir . '/classes/privacy/provider.php');
        self::assertStringContainsString('core_userlist_provider', $privacy);

        // Task 17: Validate strictly passes with 0 errors and 0 warnings
        $validate = new CommandTester($app->find('validate'));
        $vCode = $validate->execute(['target' => $modDir, '--strict' => true]);
        self::assertSame(Command::SUCCESS, $vCode, $validate->getDisplay());

        // Report plugin uses path_course + context_course
        $reportDir = $this->tmpDir . '/report_audit';
        $code = $makePlugin->execute([
            '--type' => 'report',
            '--name' => 'audit',
            '--mode' => 'hybrid',
            '--transport' => 'both',
            '--output' => $reportDir,
        ], ['interactive' => false]);
        self::assertSame(Command::SUCCESS, $code, $makePlugin->getDisplay());

        $reportRoute = (string) file_get_contents($reportDir . '/classes/route/api/example_api.php');
        self::assertStringContainsString('path_course', $reportRoute);
        self::assertStringContainsString('$coursecontext', $reportRoute);
        self::assertStringContainsString('access_denied_exception', $reportRoute);
        self::assertStringContainsString("has_capability('report/audit:view', \$coursecontext)", $reportRoute);
        self::assertStringNotContainsString('require_capability', $reportRoute);
        self::assertStringNotContainsString('context_system', $reportRoute);

        $vCode = $validate->execute(['target' => $reportDir, '--strict' => true]);
        self::assertSame(Command::SUCCESS, $vCode, $validate->getDisplay());
    }

    public function testMinimalProfileAndPlainPresenterAndCustomAgents(): void
    {
        $app = new Application();
        $makePlugin = new CommandTester($app->find('make:plugin'));
        $validate = new CommandTester($app->find('validate'));

        // Task 10: Minimal profile skips service/DTO/presenter/API/AMD
        $minDir = $this->tmpDir . '/local_simple';
        $code = $makePlugin->execute([
            '--type' => 'local',
            '--name' => 'simple',
            '--profile' => 'minimal',
            '--no-ci' => true,
            '--no-agents' => true,
            '--output' => $minDir,
        ], ['interactive' => false]);
        self::assertSame(Command::SUCCESS, $code, $makePlugin->getDisplay());
        self::assertFileDoesNotExist($minDir . '/classes/service/example_service.php');
        self::assertFileDoesNotExist($minDir . '/classes/dto/summary_dto.php');
        self::assertFileDoesNotExist($minDir . '/classes/output/main_page.php');
        self::assertFileDoesNotExist($minDir . '/.github/workflows/moodle-ci.yml');
        self::assertFileDoesNotExist($minDir . '/AGENTS.md');
        self::assertFileExists($minDir . '/index.php');
        self::assertFileExists($minDir . '/templates/main_page.mustache');
        self::assertFileExists($minDir . '/LICENSE');
        self::assertSame(Command::SUCCESS, $validate->execute(['target' => $minDir, '--strict' => true]), $validate->getDisplay());

        // Task 12 & 04: Plain presenter + custom AGENTS.md template
        $customTpl = $this->tmpDir . '/custom_agents.stub';
        file_put_contents($customTpl, "# Custom Guide for {{COMPONENT}} ({{PROFILE}})\n");
        $plainDir = $this->tmpDir . '/local_plain';
        $code = $makePlugin->execute([
            '--type' => 'local',
            '--name' => 'plain',
            '--mode' => 'ssr',
            '--presenter-style' => 'plain',
            '--agents-template' => $customTpl,
            '--output' => $plainDir,
        ], ['interactive' => false]);
        self::assertSame(Command::SUCCESS, $code, $makePlugin->getDisplay());
        $presenter = (string) file_get_contents($plainDir . '/classes/output/main_page.php');
        self::assertStringNotContainsString('implements renderable, templatable', $presenter);
        self::assertStringContainsString('to_template_context', $presenter);
        self::assertSame("# Custom Guide for local_plain (layered)\n", (string) file_get_contents($plainDir . '/AGENTS.md'));
        self::assertSame(Command::SUCCESS, $validate->execute(['target' => $plainDir, '--strict' => true]), $validate->getDisplay());
    }

    public function testMoodle45TargetWithPhp81ExplicitPropsAndAnnotationCovers(): void
    {
        $app = new Application();
        $makePlugin = new CommandTester($app->find('make:plugin'));
        $dir = $this->tmpDir . '/local_legacy45';

        $code = $makePlugin->execute([
            '--type' => 'local',
            '--name' => 'legacy45',
            '--mode' => 'hybrid',
            '--moodle' => '4.5',
            '--php' => '8.1',
            '--property-style' => 'explicit',
            '--covers-style' => 'annotation',
            '--output' => $dir,
        ], ['interactive' => false]);
        self::assertSame(Command::SUCCESS, $code, $makePlugin->getDisplay());

        $version = (string) file_get_contents($dir . '/version.php');
        self::assertStringContainsString('$plugin->requires = 2024100700;', $version);
        self::assertStringContainsString('$plugin->supported = [405, 503];', $version);

        // Moodle 4.5 automatically switches REST to External API (core/ajax)
        self::assertFileDoesNotExist($dir . '/classes/route/api/example_api.php');
        self::assertFileExists($dir . '/classes/external/get_summary.php');
        self::assertFileExists($dir . '/db/services.php');

        // PHP 8.1 syntax: no readonly class, explicit properties, @covers annotation
        $dto = (string) file_get_contents($dir . '/classes/dto/summary_dto.php');
        self::assertStringNotContainsString('readonly class', $dto);
        self::assertStringContainsString('public readonly int $userid;', $dto);
        $test = (string) file_get_contents($dir . '/tests/service/example_service_test.php');
        self::assertStringContainsString('@covers', $test);
        self::assertStringNotContainsString('#[CoversClass', $test);

        // Validate passes strictly
        $validate = new CommandTester($app->find('validate'));
        self::assertSame(Command::SUCCESS, $validate->execute(['target' => $dir, '--strict' => true]), $validate->getDisplay());
    }

    public function testAllTwelveNewMoodleSubGeneratorsAndSafeEditing(): void
    {
        $app = new Application();
        $dir = $this->tmpDir . '/local_subgen';
        $makePlugin = new CommandTester($app->find('make:plugin'));
        self::assertSame(Command::SUCCESS, $makePlugin->execute([
            '--type' => 'local',
            '--name' => 'subgen',
            '--mode' => 'ssr',
            '--output' => $dir,
        ], ['interactive' => false]));

        $runs = [
            ['make:task', ['component' => 'local_subgen', 'name' => 'sync_users', '--path' => $dir]],
            ['make:task', ['component' => 'local_subgen', 'name' => 'send_digest', '--adhoc' => true, '--path' => $dir]],
            ['make:event', ['component' => 'local_subgen', 'name' => 'item_processed', '--crud' => 'c', '--path' => $dir]],
            ['make:observer', ['component' => 'local_subgen', 'name' => 'course_observer', '--path' => $dir]],
            ['make:external', ['component' => 'local_subgen', 'name' => 'fetch_items', '--path' => $dir]],
            ['make:form', ['component' => 'local_subgen', 'name' => 'edit_item', '--path' => $dir]],
            ['make:settings', ['component' => 'local_subgen', '--path' => $dir]],
            ['make:capability', ['component' => 'local_subgen', 'name' => 'manage', '--captype' => 'write', '--path' => $dir]],
            ['make:upgrade', ['component' => 'local_subgen', '--target-version' => '2026121201', '--path' => $dir]],
            ['make:upgrade', ['component' => 'local_subgen', '--target-version' => '2026121202', '--path' => $dir]],
            ['make:generator', ['component' => 'local_subgen', '--path' => $dir]],
            ['make:privacy', ['component' => 'local_subgen', '--mode' => 'userdata', '--force' => true, '--path' => $dir]],
            ['make:report', ['component' => 'local_subgen', 'name' => 'activity_log', '--table' => 'course', '--path' => $dir]],
            ['make:hook', ['component' => 'local_subgen', 'name' => 'footer_notice', '--path' => $dir]],
            ['make:scope', ['component' => 'local_subgen', 'name' => 'read', '--path' => $dir]],
        ];

        foreach ($runs as [$cmdName, $args]) {
            $tester = new CommandTester($app->find($cmdName));
            $exit = $tester->execute($args, ['interactive' => false]);
            self::assertSame(Command::SUCCESS, $exit, $cmdName . ': ' . $tester->getDisplay());
        }

        // Verify safe non-destructive merges preserved originals AND added new entries
        $access = (string) file_get_contents($dir . '/db/access.php');
        self::assertStringContainsString("'local/subgen:view'", $access);
        self::assertStringContainsString("'local/subgen:manage'", $access);

        $upgrade = (string) file_get_contents($dir . '/db/upgrade.php');
        self::assertStringContainsString('$oldversion < 2026121201', $upgrade);
        self::assertStringContainsString('$oldversion < 2026121202', $upgrade);

        $hooks = (string) file_get_contents($dir . '/db/hooks.php');
        self::assertStringContainsString('hook_listener', $hooks);
        self::assertStringContainsString('footer_notice_listener', $hooks);

        // Verify lang file stayed alphabetically sorted after 7+ merges!
        $langManager = new LangFileManager();
        $lang = (string) file_get_contents($dir . '/lang/en/local_subgen.php');
        self::assertTrue($langManager->isAlphabeticallySorted($lang));
        self::assertStringContainsString("\$string['subgen:manage']", $lang);
        self::assertStringContainsString("\$string['task_sync_users']", $lang);
        self::assertStringContainsString("\$string['report_datasource_activity_log']", $lang);

        // Validate entire enriched plugin strictly!
        $validate = new CommandTester($app->find('validate'));
        self::assertSame(Command::SUCCESS, $validate->execute(['target' => $dir, '--strict' => true]), $validate->getDisplay());

        // Also verify make:backup on a mod plugin without backup feature
        $modDir = $this->tmpDir . '/mod_nobackup';
        self::assertSame(Command::SUCCESS, $makePlugin->execute([
            '--type' => 'mod',
            '--name' => 'nobackup',
            '--mod-features' => 'none',
            '--output' => $modDir,
        ], ['interactive' => false]));
        $backupCmd = new CommandTester($app->find('make:backup'));
        self::assertSame(Command::SUCCESS, $backupCmd->execute(['component' => 'mod_nobackup', '--path' => $modDir], ['interactive' => false]));
        self::assertFileExists($modDir . '/backup/moodle2/backup_nobackup_activity_task.class.php');
        self::assertSame(Command::SUCCESS, $validate->execute(['target' => $modDir, '--strict' => true]), $validate->getDisplay());
    }

    public function testBlueprintRoundTripJsonFormatValidateFailureAndMcpServer(): void
    {
        $app = new Application();
        $blueprintFile = $this->tmpDir . '/demo.blueprint.json';
        $dir1 = $this->tmpDir . '/local_bp1';
        $dir2 = $this->tmpDir . '/local_bp2';

        $makePlugin = new CommandTester($app->find('make:plugin'));
        $code = $makePlugin->execute([
            '--type' => 'local',
            '--name' => 'bp1',
            '--profile' => 'minimal',
            '--langs' => 'en,es',
            '--save-blueprint' => $blueprintFile,
            '--format' => 'json',
            '--output' => $dir1,
        ], ['interactive' => false]);
        self::assertSame(Command::SUCCESS, $code, $makePlugin->getDisplay());
        $json = json_decode($makePlugin->getDisplay(), true, 512, JSON_THROW_ON_ERROR);
        self::assertTrue($json['success']);
        self::assertSame('minimal', $json['profile']);
        self::assertFileExists($blueprintFile);

        // Replay blueprint with new name & output
        $code = $makePlugin->execute([
            '--blueprint' => $blueprintFile,
            '--name' => 'bp2',
            '--output' => $dir2,
        ], ['interactive' => false]);
        self::assertSame(Command::SUCCESS, $code, $makePlugin->getDisplay());
        self::assertFileExists($dir2 . '/lang/es/local_bp2.php');
        self::assertFileDoesNotExist($dir2 . '/classes/service/example_service.php');

        // Validator detects security error when mod route checks context_system
        $badMod = $this->tmpDir . '/mod_badsec';
        $makePlugin->execute(['--type' => 'mod', '--name' => 'badsec', '--mode' => 'hybrid', '--output' => $badMod], ['interactive' => false]);
        file_put_contents(
            $badMod . '/classes/route/api/example_api.php',
            str_replace('\context_module::instance($cm->id)', '\context_system::instance()', (string) file_get_contents($badMod . '/classes/route/api/example_api.php'))
        );
        $validate = new CommandTester($app->find('validate'));
        $vExit = $validate->execute(['target' => $badMod, '--format' => 'json']);
        self::assertSame(Command::FAILURE, $vExit);
        $vJson = json_decode($validate->getDisplay(), true, 512, JSON_THROW_ON_ERROR);
        self::assertFalse($vJson['valid']);
        self::assertNotEmpty($vJson['errors']);

        // MCP Server JSON-RPC protocol test
        /** @var McpServeCommand $mcp */
        $mcp = $app->find('mcp:serve');
        $initResp = $mcp->handleRawLine(json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize'], JSON_THROW_ON_ERROR));
        self::assertNotNull($initResp);
        self::assertSame('moodleartisan', $initResp['result']['serverInfo']['name']);

        $listResp = $mcp->handleRawLine(json_encode(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list'], JSON_THROW_ON_ERROR));
        self::assertNotNull($listResp);
        self::assertCount(4, $listResp['result']['tools']);

        $callResp = $mcp->handleRawLine(json_encode([
            'jsonrpc' => '2.0',
            'id' => 3,
            'method' => 'tools/call',
            'params' => [
                'name' => 'validate_plugin',
                'arguments' => ['target' => $dir1, 'strict' => true],
            ],
        ], JSON_THROW_ON_ERROR));
        self::assertNotNull($callResp);
        self::assertFalse($callResp['result']['isError']);
        self::assertStringContainsString('"valid": true', $callResp['result']['content'][0]['text']);

        // ConfigLoader has zero hardcoded personal vendor fallback
        $loader = new ConfigLoader();
        self::assertSame('acme', $loader->defaultVendor(['vendor' => 'acme']));
        $loaderSrc = (string) file_get_contents(dirname(__DIR__, 2) . '/src/Support/ConfigLoader.php');
        self::assertStringNotContainsString('Dimche', $loaderSrc);
        self::assertStringNotContainsString('dimchekartinov', $loaderSrc);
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