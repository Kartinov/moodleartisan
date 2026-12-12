<?php

declare(strict_types=1);

namespace MoodleArtisan\Console;

use MoodleArtisan\Generator\GeneratedFile;
use MoodleArtisan\Support\NameValidator;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'make:route',
    description: 'Create a Moodle 5.3 REST v2 route controller (classes/route/api/)',
)]
final class MakeRouteCommand extends AbstractMakeComponentCommand
{
    protected function configure(): void
    {
        $this->configureBaseArguments();
        $this
            ->addOption('method', 'm', InputOption::VALUE_REQUIRED, 'HTTP method (GET, POST, PUT, PATCH, DELETE)', 'GET')
            ->addOption('route-path', null, InputOption::VALUE_REQUIRED, 'Relative route path (defaults to /<name>)')
            ->addOption('scoped', null, InputOption::VALUE_REQUIRED, 'Optional scope class short name under classes/route/scope/')
            ->addOption('capability', null, InputOption::VALUE_REQUIRED, 'Optional capability check (e.g. local/demo:view)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $ctx = $this->resolvePluginContext($input, $io);
        if ($ctx === null) {
            return Command::FAILURE;
        }

        /** @var string $rawName */
        $rawName = $input->getArgument('name');
        $stem = $this->stripSuffix($rawName, '_api');
        if (!$this->validateStem($stem, $io)) {
            return Command::FAILURE;
        }

        $methodOpt = $input->getOption('method');
        $httpMethod = strtoupper(is_string($methodOpt) ? trim($methodOpt) : 'GET');
        if (!in_array($httpMethod, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            $io->error(sprintf('Invalid HTTP method "%s".', $httpMethod));
            return Command::FAILURE;
        }

        $routePathOpt = $input->getOption('route-path');
        $routePath = is_string($routePathOpt) && trim($routePathOpt) !== ''
            ? '/' . ltrim(trim($routePathOpt), '/')
            : '/' . str_replace('_', '-', $stem);

        $scopedOpt = $input->getOption('scoped');
        $scopeName = is_string($scopedOpt) && trim($scopedOpt) !== '' ? strtolower(trim($scopedOpt)) : '';

        $plugin = $ctx['plugin'];
        $capOpt = $input->getOption('capability');
        $capability = is_string($capOpt) && trim($capOpt) !== ''
            ? trim($capOpt)
            : (in_array($plugin['type'], ['local', 'mod', 'tool', 'report'], true)
                ? $plugin['type'] . '/' . $plugin['name'] . ':view'
                : '');

        $tokens = [
            'COMPONENT' => $plugin['component'],
            'COPYRIGHT' => $ctx['copyright'],
            'STEM' => $stem,
            'CLASS_TITLE' => NameValidator::toTitle($stem),
            'HTTP_METHOD' => $httpMethod,
            'ROUTE_PATH' => $routePath,
            'SCOPE_CLASS' => $scopeName,
            'VIEW_CAPABILITY' => $capability,
            'ACTION_METHOD' => strtolower($httpMethod) . '_' . $stem,
        ];
        $flags = [
            'SCOPED' => $scopeName !== '',
            'HAS_CAP' => $capability !== '',
        ];

        $files = [
            new GeneratedFile(
                sprintf('classes/route/api/%s_api.php', $stem),
                $this->renderer->renderFile('components/route_api.php.stub', $tokens, $flags)
            ),
        ];

        $notes = [
            sprintf('Endpoint URL: %s /api/rest/v2/%s%s', $httpMethod, $plugin['component'], $routePath),
        ];

        return $this->finalizeWrite($input, $io, $plugin, $files, $notes, [], $output);
    }
}
