<?php
declare(strict_types=1);
namespace Del001\TranslationManager\Console;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
class JobsCommand extends Command
{
    public function __construct(private \Del001\TranslationManager\Model\Jobs $jobs) { parent::__construct(); }
    protected function configure(): void { $this->setName('del001:translation:jobs')->setDescription('Run up to five pending translation jobs'); }
    protected function execute(InputInterface $input,OutputInterface $output): int { $this->jobs->run(); $output->writeln('Worker finished. Inspect job states in admin.'); return 0; }
}
