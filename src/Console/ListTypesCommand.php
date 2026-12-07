<?php

declare(strict_types=1);

namespace MoodleArtisan\Console;

use MoodleArtisan\Support\MoodleRootDetector;
use MoodleArtisan\Support\PluginType;
use MoodleArtisan\Support\PluginTypeRegistry;
use RuntimeException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Lists all Moodle 5.3+ plugin and subplugin types supported by moodleartisan.
 */
#[AsCommand(
    name: 'list:types',
    description: 'List all supported Moodle 5.3+ plugin and subplugin types',
)]
final class ListTypesCommand extends Command
{
    public function __construct(
        private readonly MoodleRootDetector $detector,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('moodle-root', null, InputOption::VALUE_REQUIRED, 'Path to the Moodle 5.3+ root directory')
            ->addOption('subplugins', 's', InputOption::VALUE_NONE, 'Include discovered subplugin types')
            ->addOption('tier', null, InputOption::VALUE_REQUIRED, 'Filter by generator tier (tier1, tier3)')
            ->addOption('json', null, InputOption::VALUE_NONE, 'Output machine-readable JSON');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $explicitRoot = $input->getOption('moodle-root');
        $explicitRoot = is_string($explicitRoot) ? $explicitRoot : null;

        try {
            $moodleRoot = $this->detector->tryDetect($explicitRoot);
        } catch (RuntimeException $e) {
            $io->error($e->getMessage());
            return Command::FAILURE;
        }

        $registry = PluginTypeRegistry::fromMoodleRoot($moodleRoot);
        $includeSubplugins = (bool) $input->getOption('subplugins');
        $tierOption = $input->getOption('tier');
        $tier = is_string($tierOption) && $tierOption !== '' ? strtolower($tierOption) : null;

        if ($tier !== null && !in_array($tier, ['tier1', 'tier2', 'tier3'], true)) {
            $io->error(sprintf('Invalid --tier "%s". Expected tier1, tier2, or tier3.', $tier));
            return Command::FAILURE;
        }

        $types = $registry->all($includeSubplugins, $tier);

        if ((bool) $input->getOption('json')) {
            $payload = [
                'source' => ($registry->isUsingFallback() || $moodleRoot === null) ? 'fallback' : $moodleRoot->rootPath,
                'count' => count($types),
                'types' => array_map(static fn (PluginType $t): array => $t->toArray(), $types),
            ];
            $output->writeln((string) json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
            return Command::SUCCESS;
        }

        $io->title('Moodle 5.3+ Supported Plugin Types');

        if ($registry->isUsingFallback() || $moodleRoot === null) {
            $io->note('No Moodle 5.3+ root detected — showing built-in fallback map (45 core types). Pass --moodle-root=<path> to discover installed subplugins.');
        } else {
            $io->text(sprintf(
                'Detected Moodle %s (branch %d) at <info>%s</info>',
                $moodleRoot->release !== '' ? $moodleRoot->release : '5.3',
                $moodleRoot->branch,
                $moodleRoot->rootPath
            ));
        }

        $rows = [];
        foreach ($types as $type) {
            $rows[] = [
                $type->name,
                $type->relativeDir,
                strtoupper($type->tier),
                implode(', ', $type->supportedModes),
                $type->isSubplugin ? ($type->parentComponent ?? 'subplugin') : '-',
            ];
        }

        $io->table(['Type', 'Target Directory', 'Tier', 'Modes', 'Parent'], $rows);
        $io->text(sprintf('Total: <info>%d</info> type(s).', count($types)));

        if (!$includeSubplugins && !$registry->isUsingFallback()) {
            $io->text('Tip: pass <comment>--subplugins</comment> to include discovered subplugin types (e.g. tiny, assignsubmission, logstore).');
        }

        return Command::SUCCESS;
    }
}
