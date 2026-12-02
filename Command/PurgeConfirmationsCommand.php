<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Command;

use MauticPlugin\MauticMcpBundle\Service\Confirmation\ConfirmationService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/** Deletes the expired dryRun confirmation keys (run daily by cron). */
class PurgeConfirmationsCommand extends Command
{
    public const COMMAND_NAME = 'mautic:mcp:confirmations:purge';

    public function __construct(private ConfirmationService $confirmations)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName(self::COMMAND_NAME)->setDescription('Delete the expired MCP dryRun confirmation keys.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln(sprintf('%d expired confirmation key(s) deleted.', $this->confirmations->purge()));

        return Command::SUCCESS;
    }
}
