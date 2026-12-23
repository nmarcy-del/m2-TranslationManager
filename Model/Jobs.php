<?php
declare(strict_types=1);
namespace Del001\TranslationManager\Model;
use Del001\TranslationManager\Model\ResourceModel\Storage;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Lock\LockManagerInterface;
use Psr\Log\LoggerInterface;
class Jobs
{
    public function __construct(private Storage $storage, private Indexer $indexer, private \Del001\TranslationManager\Model\Workspace\Indexing $indexing, private Exporter $exporter,
        private OverrideWriter $writer, private \Del001\TranslationManager\Model\Workspace\Catalog $catalog,
        private \Del001\TranslationManager\Model\Workspace\Transfers $transfers,
        private \Del001\TranslationManager\Model\Workspace\Gate $gate,
        private \Del001\TranslationManager\Model\Workspace\Reading $reading, private DirectoryList $dirs, private LockManagerInterface $locks, private LoggerInterface $logger) {}
    public function directory(): string
    {
        $dir=$this->dirs->getPath('var').'/del001_translation_manager';
        if (!is_dir($dir) && !mkdir($dir,0700,true) && !is_dir($dir)) { throw new \RuntimeException('Cannot create private job directory.'); }
        return $dir;
    }
    public function create(string $kind, array $payload, int $user, string $state='queued'): int
    {
        if (!in_array($kind,['index','export','import'],true) || !in_array($state,['queued','preview'],true)) { throw new \InvalidArgumentException('Invalid job.'); }
        $encoded=json_encode($payload,JSON_THROW_ON_ERROR);
        if (strlen($encoded)>12*1024*1024) { throw new \InvalidArgumentException('Operation exceeds 12 MiB payload limit. Split the import.'); }
        $db=$this->storage->db();
        $pending=(int)$db->fetchOne($db->select()->from($this->storage->table('job'),new \Zend_Db_Expr('COUNT(*)'))->where('user_id = ?',$user)->where('state IN (?)',['queued','running','preview']));
        if ($pending>=10) { throw new \RuntimeException('At most 10 pending jobs per administrator.'); }
        $db->insert($this->storage->table('job'),['user_id'=>$user,'kind'=>$kind,'state'=>$state,'payload'=>$encoded]);
        return (int)$db->lastInsertId($this->storage->table('job'));
    }
    public function owned(int $id, int $user): array
    {
        $r=$this->storage->db()->fetchRow($this->storage->db()->select()->from($this->storage->table('job'))->where('id = ?',$id)->where('user_id = ?',$user));
        if (!$r) { throw new \InvalidArgumentException('Job not found.'); } return $r;
    }
    public function queueImport(int $id,int $user): void
    {
        $r=$this->owned($id,$user);
        if ($r['kind']!=='import'||$r['state']!=='preview') { throw new \InvalidArgumentException('Import preview is no longer pending.'); }
        $this->storage->db()->update($this->storage->table('job'),['state'=>'queued'],['id = ?'=>$id,'state = ?'=>'preview']);
    }
    public function cancel(int $id,int $user): void
    {
        $r=$this->owned($id,$user);
        if ($r['kind']==='import'&&$r['state']==='running') { throw new \InvalidArgumentException('Running import transaction cannot be cancelled.'); }
        if (in_array($r['state'],['preview','queued','running'],true)) { $this->storage->db()->update($this->storage->table('job'),['state'=>$r['state']==='running'?'cancelling':'cancelled'],['id = ?'=>$id,'state = ?'=>$r['state']]); }
    }
    public function run(): void
    {
        // A busy HTTP read or maintenance simply defers this cron tick. No queue state is changed.
        try { $this->gate->run(fn()=>$this->runUnlocked()); }
        catch (\DomainException $e) { $this->logger->info('Translation Manager worker deferred: '.$e->getMessage()); }
    }
    private function runUnlocked(): void
    {
        if (!$this->locks->lock('del001_tm_jobs',0)) { return; }
        try {
            try{$this->catalog->cleanup();}catch(\Throwable $e){$this->logger->error('Translation Manager periodic snapshot cleanup failed',['exception'=>$e]);}
            $db=$this->storage->db(); $table=$this->storage->table('job');
            $db->update($table,['state'=>'failed','result'=>json_encode(['error'=>'Worker interrupted; preview and retry.'])],['state = ?'=>'running','updated_at < ?'=>gmdate('Y-m-d H:i:s',time()-3600)]);
            $rows=$db->fetchAll($db->select()->from($table)->where('state = ?','queued')->order('id ASC')->limit(5));
            foreach ($rows as $row) {
                if (!$db->update($table,['state'=>'running'],['id = ?'=>$row['id'],'state = ?'=>'queued'])) { continue; }
                try {
                    $p=json_decode($row['payload'],true,512,JSON_THROW_ON_ERROR);
                    $progress=function(int $done,int $total,string $message) use ($db,$table,$row) {
                        $state=$db->fetchOne($db->select()->from($table,'state')->where('id = ?',$row['id']));
                        if ($state==='cancelling'||$state==='cancelled') { throw new \RuntimeException('Operation cancelled at a safe boundary.'); }
                        $db->update($table,['result'=>json_encode(['progress'=>$done,'total'=>$total,'message'=>$message])],['id = ?'=>$row['id']]);
                    };
                    $progress(0,1,'Starting');
                    if (($p['v03']??false) && in_array($row['kind'],['index','discover'],true)) { $result=$this->catalog->prepare($p,(int)$row['user_id'],$progress);if ($row['kind']==='index') { $this->reading->stamp($result,(int)$row['user_id']); } }
                    elseif (($p['v03']??false) && $row['kind']==='export') { $result=$this->transfers->export($p,(int)$row['user_id'],$this->directory().'/'.bin2hex(random_bytes(16)).'.csv',$progress); }
                    elseif (($p['v03']??false) && $row['kind']==='import') {
                        $progress(0,1,'Applying everything at once: cannot be cancelled during the transaction');
                        $result=$this->transfers->applyImport($p,(int)$row['user_id']);
                        $result+=$this->transfers->report($p,(int)$row['user_id'],$this->directory().'/'.bin2hex(random_bytes(16)).'.csv');
                    }
                    elseif ($row['kind']==='index') { $result=$this->indexing->execute(Scope::fromArray($p['scope']),(string)($p['controller_module']??'')); }
                    elseif ($row['kind']==='import') { $result=['applied'=>$this->writer->apply(Scope::fromArray($p['scope']),$p['changes'],(int)$row['user_id'],'import')]; }
                    else { $result=$this->exporter->export($p,$this->directory().'/'.bin2hex(random_bytes(16)).'.csv'); }
                    $db->update($table,['state'=>'done','result'=>json_encode($result,JSON_THROW_ON_ERROR),'payload'=>'{}'],['id = ?'=>$row['id']]);
                } catch (\Throwable $e) {
                    $this->logger->error('Del001 translation job failed',['job'=>$row['id'],'exception'=>$e]);
                    $current=$db->fetchOne($db->select()->from($table,'state')->where('id = ?',$row['id']));
                    $db->update($table,['state'=>$current==='cancelling'?'cancelled':'failed','result'=>json_encode(['error'=>$e->getMessage()],JSON_INVALID_UTF8_SUBSTITUTE)],['id = ?'=>$row['id']]);
                }
            }
            foreach ($db->fetchAll($db->select()->from($this->storage->table('context'),['id','generation'])) as $context) {
                foreach (['entry','occurrence'] as $name) {
                    $db->delete($this->storage->table($name),['context_id = ?'=>$context['id'],'generation <> ?'=>$context['generation'],'created_at < ?'=>gmdate('Y-m-d H:i:s',time()-86400)]);
                }
            }
            $cutoff=gmdate('Y-m-d H:i:s',time()-7*86400);
            foreach ($db->fetchAll($db->select()->from($table)->where('updated_at < ?',$cutoff)->where('state IN (?)',['done','failed','preview','cancelled'])) as $old) {
                $result=json_decode($old['result']??'{}',true); $filename=$result['filename']??'';
                if (preg_match('/^[a-f0-9]{32}\.csv$/D',$filename) && is_file($this->directory().'/'.$filename)) { unlink($this->directory().'/'.$filename); }
                $db->delete($table,['id = ?'=>$old['id']]);
            }
        } finally { $this->locks->unlock('del001_tm_jobs'); }
    }
}
