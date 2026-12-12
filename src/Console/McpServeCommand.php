<?php

declare(strict_types=1);

namespace MoodleArtisan\Console;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Lightweight JSON-RPC 2.0 stdio Model Context Protocol (MCP) server exposing
 * moodleartisan's plugin scaffolding, component generation, and validation tools to AI agents.
 */
#[AsCommand(
    name: 'mcp:serve',
    description: 'Run a stdio Model Context Protocol (MCP) server for AI agent integration',
)]
final class McpServeCommand extends Command
{
    private const string PROTOCOL_VERSION = '2024-11-05';

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        while (($line = fgets(STDIN)) !== false) {
            $trimmed = trim($line);
            if ($trimmed === '') {
                continue;
            }

            $response = $this->handleRawLine($trimmed);
            if ($response !== null) {
                fwrite(STDOUT, json_encode($response, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");
                fflush(STDOUT);
            }
        }

        return Command::SUCCESS;
    }

    /**
     * Process a single JSON-RPC 2.0 request line and return a response array (or null for notifications).
     *
     * @return array<string, mixed>|null
     */
    public function handleRawLine(string $rawLine): ?array
    {
        try {
            $message = json_decode($rawLine, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return [
                'jsonrpc' => '2.0',
                'id' => null,
                'error' => [
                    'code' => -32700,
                    'message' => 'Parse error: invalid JSON.',
                ],
            ];
        }

        if (!is_array($message) || !isset($message['method']) || !is_string($message['method'])) {
            return [
                'jsonrpc' => '2.0',
                'id' => is_array($message) ? ($message['id'] ?? null) : null,
                'error' => [
                    'code' => -32600,
                    'message' => 'Invalid Request.',
                ],
            ];
        }

        $id = $message['id'] ?? null;
        $method = $message['method'];
        $params = isset($message['params']) && is_array($message['params']) ? $message['params'] : [];

        // Notifications have no id and expect no response.
        if (!array_key_exists('id', $message)) {
            return null;
        }

        return match ($method) {
            'initialize' => [
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => [
                    'protocolVersion' => self::PROTOCOL_VERSION,
                    'capabilities' => [
                        'tools' => (object) [],
                    ],
                    'serverInfo' => [
                        'name' => 'moodleartisan',
                        'version' => Application::VERSION,
                    ],
                ],
            ],
            'ping' => [
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => (object) [],
            ],
            'tools/list' => [
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => [
                    'tools' => $this->toolDefinitions(),
                ],
            ],
            'tools/call' => [
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => $this->callTool($params),
            ],
            default => [
                'jsonrpc' => '2.0',
                'id' => $id,
                'error' => [
                    'code' => -32601,
                    'message' => sprintf('Method not found: %s', $method),
                ],
            ],
        };
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function toolDefinitions(): array
    {
        return [
            [
                'name' => 'list_types',
                'description' => 'List supported Moodle plugin and subplugin types as JSON.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'moodle_root' => ['type' => 'string', 'description' => 'Optional Moodle root directory.'],
                        'subplugins' => ['type' => 'boolean', 'description' => 'Include discovered subplugins.'],
                        'tier' => ['type' => 'string', 'enum' => ['tier1', 'tier2', 'tier3']],
                    ],
                ],
            ],
            [
                'name' => 'scaffold_plugin',
                'description' => 'Scaffold a Moodle plugin with configurable profile, mode, transport, Moodle/PHP target, and activity features.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['type', 'name'],
                    'properties' => [
                        'type' => ['type' => 'string'],
                        'name' => ['type' => 'string'],
                        'title' => ['type' => 'string'],
                        'profile' => ['type' => 'string', 'enum' => ['layered', 'minimal']],
                        'mode' => ['type' => 'string', 'enum' => ['ssr', 'api', 'hybrid', 'none']],
                        'transport' => ['type' => 'string', 'enum' => ['rest', 'ajax', 'both', 'none']],
                        'moodle' => ['type' => 'string', 'enum' => ['4.5', '5.1', '5.3']],
                        'php' => ['type' => 'string', 'enum' => ['8.1', '8.2', '8.3']],
                        'mod_features' => ['type' => 'string'],
                        'langs' => ['type' => 'string'],
                        'output' => ['type' => 'string'],
                        'moodle_root' => ['type' => 'string'],
                        'dry_run' => ['type' => 'boolean'],
                        'force' => ['type' => 'boolean'],
                    ],
                ],
            ],
            [
                'name' => 'make_component',
                'description' => 'Generate an incremental Moodle plugin component (service, dto, presenter, route, scope, hook, test, task, event, observer, external, form, settings, capability, upgrade, generator, privacy, backup, report).',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['kind', 'component'],
                    'properties' => [
                        'kind' => ['type' => 'string'],
                        'component' => ['type' => 'string'],
                        'name' => ['type' => 'string'],
                        'path' => ['type' => 'string'],
                        'moodle_root' => ['type' => 'string'],
                        'dry_run' => ['type' => 'boolean'],
                        'force' => ['type' => 'boolean'],
                    ],
                ],
            ],
            [
                'name' => 'validate_plugin',
                'description' => 'Validate a Moodle plugin directory against Moodle coding, structure, XML, Mustache, string, and security checks.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['target'],
                    'properties' => [
                        'target' => ['type' => 'string', 'description' => 'Plugin directory path or component name.'],
                        'moodle_root' => ['type' => 'string'],
                        'strict' => ['type' => 'boolean'],
                    ],
                ],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private function callTool(array $params): array
    {
        $toolName = is_string($params['name'] ?? null) ? $params['name'] : '';
        $args = isset($params['arguments']) && is_array($params['arguments']) ? $params['arguments'] : [];

        $app = $this->getApplication();
        if ($app === null) {
            return [
                'isError' => true,
                'content' => [['type' => 'text', 'text' => 'Console application not initialised.']],
            ];
        }

        try {
            $commandArgs = match ($toolName) {
                'list_types' => $this->buildListTypesArgs($args),
                'scaffold_plugin' => $this->buildScaffoldArgs($args),
                'make_component' => $this->buildMakeComponentArgs($args),
                'validate_plugin' => $this->buildValidateArgs($args),
                default => null,
            };

            if ($commandArgs === null) {
                return [
                    'isError' => true,
                    'content' => [['type' => 'text', 'text' => sprintf('Unknown tool "%s".', $toolName)]],
                ];
            }

            $cmdName = (string) $commandArgs['command'];
            unset($commandArgs['command']);

            $command = $app->find($cmdName);
            $arrayInput = new ArrayInput($commandArgs);
            $arrayInput->setInteractive(false);
            $buffered = new BufferedOutput();
            $exitCode = $command->run($arrayInput, $buffered);

            return [
                'isError' => $exitCode !== Command::SUCCESS,
                'content' => [
                    ['type' => 'text', 'text' => trim($buffered->fetch())],
                ],
            ];
        } catch (Throwable $e) {
            return [
                'isError' => true,
                'content' => [['type' => 'text', 'text' => $e->getMessage()]],
            ];
        }
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function buildListTypesArgs(array $args): array
    {
        $out = ['command' => 'list:types', '--json' => true];
        if (is_string($args['moodle_root'] ?? null) && $args['moodle_root'] !== '') {
            $out['--moodle-root'] = $args['moodle_root'];
        }
        if (($args['subplugins'] ?? false) === true) {
            $out['--subplugins'] = true;
        }
        if (is_string($args['tier'] ?? null) && $args['tier'] !== '') {
            $out['--tier'] = $args['tier'];
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function buildScaffoldArgs(array $args): array
    {
        $out = ['command' => 'make:plugin', '--format' => 'json'];
        $map = [
            'type' => '--type',
            'name' => '--name',
            'title' => '--title',
            'profile' => '--profile',
            'mode' => '--mode',
            'transport' => '--transport',
            'moodle' => '--moodle',
            'php' => '--php',
            'mod_features' => '--mod-features',
            'langs' => '--langs',
            'output' => '--output',
            'moodle_root' => '--moodle-root',
        ];
        foreach ($map as $key => $opt) {
            if (is_string($args[$key] ?? null) && $args[$key] !== '') {
                $out[$opt] = $args[$key];
            }
        }
        if (($args['dry_run'] ?? false) === true) {
            $out['--dry-run'] = true;
        }
        if (($args['force'] ?? false) === true) {
            $out['--force'] = true;
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function buildMakeComponentArgs(array $args): array
    {
        $kind = strtolower(trim((string) ($args['kind'] ?? '')));
        $out = [
            'command' => 'make:' . $kind,
            'component' => (string) ($args['component'] ?? ''),
            '--format' => 'json',
        ];
        if (is_string($args['name'] ?? null) && $args['name'] !== '') {
            $out['name'] = $args['name'];
        }
        if (is_string($args['path'] ?? null) && $args['path'] !== '') {
            $out['--path'] = $args['path'];
        }
        if (is_string($args['moodle_root'] ?? null) && $args['moodle_root'] !== '') {
            $out['--moodle-root'] = $args['moodle_root'];
        }
        if (($args['dry_run'] ?? false) === true) {
            $out['--dry-run'] = true;
        }
        if (($args['force'] ?? false) === true) {
            $out['--force'] = true;
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function buildValidateArgs(array $args): array
    {
        $out = [
            'command' => 'validate',
            'target' => (string) ($args['target'] ?? ''),
            '--format' => 'json',
        ];
        if (is_string($args['moodle_root'] ?? null) && $args['moodle_root'] !== '') {
            $out['--moodle-root'] = $args['moodle_root'];
        }
        if (($args['strict'] ?? false) === true) {
            $out['--strict'] = true;
        }

        return $out;
    }
}