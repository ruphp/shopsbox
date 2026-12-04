<?php
declare(strict_types=1);
namespace App\Commerce\Console;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
#[AsCommand(name:'shopsbox:commerce:cleanup',description:'Remove expired login challenges and temporary exchange/notification data; retain stock ledger and buyers')]
final class CleanupCommand extends Command
{
    public function __construct(private readonly Connection $db) { parent::__construct(); }
    protected function execute(InputInterface $input,OutputInterface $output): int
    {
        $counts=$this->db->transactional(function ():array {
            $counts=[];
            $counts['uploads']=$this->db->executeStatement("DELETE FROM one_c_uploads WHERE created_at<CURRENT_TIMESTAMP-INTERVAL '1 day'");
            $counts['jobs']=$this->db->executeStatement("DELETE FROM commerce_jobs WHERE status IN ('completed','completed_errors','failed','cancelled') AND updated_at<CURRENT_TIMESTAMP-INTERVAL '7 days'");
            $counts['codes']=$this->db->executeStatement("DELETE FROM buyer_login_codes WHERE expires_at<CURRENT_TIMESTAMP-INTERVAL '1 day'");
            $counts['limits']=$this->db->executeStatement('DELETE FROM buyer_login_limits WHERE expires_at<CURRENT_TIMESTAMP');
            $counts['connections']=$this->db->executeStatement("DELETE FROM notification_connections WHERE expires_at<CURRENT_TIMESTAMP-INTERVAL '1 day'");
            $counts['notifications']=$this->db->executeStatement("DELETE FROM notification_events WHERE created_at<CURRENT_TIMESTAMP-INTERVAL '30 days'");
            $counts['unknown']=$this->db->executeStatement("UPDATE notification_deliveries SET state='unknown',error_code='delivery_unknown' WHERE state='sending' AND updated_at<CURRENT_TIMESTAMP-INTERVAL '15 minutes'");
            return $counts;
        });
        $output->writeln(json_encode($counts,JSON_THROW_ON_ERROR));return Command::SUCCESS;
    }
}
