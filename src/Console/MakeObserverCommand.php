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
    name: 'make:observer',
    description: 'Create an event observer class and register it safely in db/events.php',
)]
final class MakeObserverCommand extends AbstractMakeComponentCommand
{
    protected function configure(): void
    {
        $this->configureBaseArguments();
        $this
            ->addOption('event', null, InputOption::VALUE_REQUIRED, 'Event FQCN to observe', '\\core\\event\\course_viewed')
            ->addOption('method', null, InputOption::VALUE_REQUIRED, 'Static handler method name', 'handle');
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
        $stem = strtolower(trim($rawName));
        if (!$this->validateStem($stem, $io)) {
            return Command::FAILURE;
        }

        $eventOpt = $input->getOption('event');
        $eventClass = is_string($eventOpt) && trim($eventOpt) !== '' ? trim($eventOpt) : '\\core\\event\\course_viewed';
        if (!str_starts_with($eventClass, '\\')) {
            $eventClass = '\\' . $eventClass;
        }

        $methodOpt = $input->getOption('method');
        $method = is_string($methodOpt) && trim($methodOpt) !== '' ? strtolower(trim($methodOpt)) : 'handle';
        if (!$this->validateStem($method, $io)) {
            return Command::FAILURE;
        }

        $plugin = $ctx['plugin'];
        $tokens = [
            'COMPONENT' => $plugin['component'],
            'COPYRIGHT' => $ctx['copyright'],
            'STEM' => $stem,
            'CLASS_TITLE' => NameValidator::toTitle($stem),
            'EVENT_CLASS' => $eventClass,
            'METHOD_NAME' => $method,
        ];

        $files = [
            new GeneratedFile(
                sprintf('classes/%s.php', $stem),
                $this->renderer->renderFile('components/observer.php.stub', $tokens)
            ),
        ];

        $modified = [];
        $notes = [];
        $dryRun = (bool) $input->getOption('dry-run');
        $eventsDb = $plugin['path'] . '/db/events.php';

        if (!is_file($eventsDb)) {
            $files[] = new GeneratedFile(
                'db/events.php',
                $this->renderer->renderFile('components/events_db.php.stub', $tokens)
            );
        } else {
            $callback = sprintf('\\%s\\%s::%s', $plugin['component'], $stem, $method);
            $entry = sprintf(
                "    [\n        'eventname' => '%s',\n        'callback' => '%s',\n    ],",
                $eventClass,
                $callback
            );
            $edit = $this->safeAppendPhpArrayEntry($plugin, 'db/events.php', 'observers', $entry, $callback, $dryRun);
            if ($edit['modified']) {
                $modified[] = 'db/events.php';
            } elseif ($edit['skippedDuplicate']) {
                $notes[] = 'db/events.php already registers ' . $callback . '; skipped duplicate entry.';
            }
        }

        return $this->finalizeWrite($input, $io, $plugin, $files, $notes, $modified, $output);
    }
}