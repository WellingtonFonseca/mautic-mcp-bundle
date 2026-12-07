<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Command;

use MauticPlugin\MauticMcpBundle\Service\Glossary\GlossaryBuilder;
use MauticPlugin\MauticMcpBundle\Service\Glossary\GlossaryState;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/** Builds the AI glossary from the field descriptions. With --if-stale it builds only when something changed since the last build (cron-able). */
class GlossaryBuildCommand extends Command
{
    public const COMMAND_NAME = 'mautic:mcp:glossary:build';

    public function __construct(private GlossaryBuilder $builder, private GlossaryState $state)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName(self::COMMAND_NAME)
            ->setDescription('Build the MCP AI glossary from the field descriptions and free terms.')
            ->addOption('if-stale', null, InputOption::VALUE_NONE, 'Build only when the glossary is stale or was never built.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if ($input->getOption('if-stale') && !$this->state->get()['stale']) {
            $output->writeln('Glossary is up to date; nothing built.');

            return Command::SUCCESS;
        }

        $report = $this->builder->build('cron');
        $output->writeln(sprintf('Glossary built: %d entries (%d fields, %d without description, %d terms).', $report['entryCount'], $report['fieldCount'], $report['missingCount'], $report['termCount']));

        return Command::SUCCESS;
    }
}
