<?php
declare(strict_types=1);
namespace Del001\TranslationManager\Console;
use Del001\TranslationManager\Model\Indexer;
use Del001\TranslationManager\Model\Scope;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
class IndexCommand extends Command
{
    public function __construct(private \Del001\TranslationManager\Model\Workspace\Indexing $indexer, private \Del001\TranslationManager\Model\Workspace\Gate $gate, private \Del001\TranslationManager\Model\Workspace\Reading $reading) { parent::__construct(); }
    protected function configure(): void
    {
        $this->setName('del001:translation:index')->setDescription('Index all translation sources for a store/locale/theme; controller is optional');
        foreach (['store'=>null,'locale'=>null,'theme'=>null,'area'=>'frontend','controller-module'=>''] as $name=>$default) { $this->addOption($name,null,InputOption::VALUE_REQUIRED,$name,$default); }
    }
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try { $result=$this->gate->run(function() use($input) {
            $result=$this->indexer->execute(new Scope((int)$input->getOption('store'),(string)$input->getOption('locale'),(int)$input->getOption('theme'),(string)$input->getOption('area')),(string)$input->getOption('controller-module'));
            $this->reading->stampContext((int)$result['context_id']); return $result;
        }); $output->writeln(json_encode($result,JSON_THROW_ON_ERROR)); return 0; }
        catch (\Throwable $e) { $output->writeln('<error>'.htmlspecialchars($e->getMessage()).'</error>'); return 1; }
    }
}
