<?php

declare(strict_types=1);

namespace App\Sales\Presentation\Console;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:shipping:purge-offers', description: 'Delete expired checkout delivery offers without changing orders')]
final class PurgeShippingOffersCommand extends Command
{
    public function __construct(private readonly Connection $db)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $count = $this->db->executeStatement('DELETE FROM store_shipping_offers WHERE expires_at <= CURRENT_TIMESTAMP');
        $output->writeln('Expired shipping offers removed: ' . $count);

        return Command::SUCCESS;
    }
}
