<?php
declare(strict_types=1);
namespace Del001\TranslationManager\Model\Workspace;
use Del001\TranslationManager\Model\{WebsiteScope,Scope};
use Del001\TranslationManager\Model\ResourceModel\Storage;
/** Admission gate is held by API/worker. Only index tables and private read snapshots are purge targets. */
class Maintenance
{
    public function __construct(private Storage $storage,private Catalog $catalog,private WebsiteScope $websites,
        private Reading $reading,private \Psr\Log\LoggerInterface $logger) {}
    private function planDirectory(): string
    {
        $p=dirname($this->catalog->directory()).'/maintenance_plans';
        if(!is_dir($p)&&!mkdir($p,0700,true)&&!is_dir($p)){throw new \RuntimeException('Cannot create maintenance plan directory.');}return $p;
    }
    private function planPath(string $token): string
    {
        if(!preg_match('/^[a-f0-9]{32}$/D',$token)){throw new \InvalidArgumentException('Invalid maintenance token.');}return $this->planDirectory().'/'.$token.'.json';
    }
    private function storePlan(array $data,int $user): string
    {
        // Separate reserve: filling the reading-cache quota must never prevent its cleanup.
        foreach(glob($this->planDirectory().'/*.json')?:[] as $p){if(filemtime($p)<time()-900)unlink($p);}
        if(count(glob($this->planDirectory().'/*.json')?:[])>=100){throw new \DomainException('Trop d’aperçus de maintenance récents. Attendre leur expiration (15 minutes).');}
        $token=bin2hex(random_bytes(16));$data['owner']=$user;$data['expires']=time()+900;$bytes=json_encode($data,JSON_THROW_ON_ERROR);
        if(strlen($bytes)>256*1024){throw new \InvalidArgumentException('Maintenance plan too large. Narrow the scope.');}
        $path=$this->planPath($token);if(file_put_contents($path,$bytes)===false){throw new \RuntimeException('Cannot write maintenance plan.');}chmod($path,0600);return $token;
    }
    private function readPlan(string $token,int $user): array
    {
        $path=$this->planPath($token);if(!is_file($path)){throw new \InvalidArgumentException('Aperçu de maintenance introuvable.');}
        $data=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
        if($data['owner']!==$user||$data['expires']<time()){throw new \InvalidArgumentException('Aperçu expiré ou propriétaire différent.');}return $data;
    }
    private function active(): array
    {
        $db=$this->storage->db();return $db->fetchAll($db->select()->from($this->storage->table('job'),['id','kind','state'])
            ->where('state IN (?)',['queued','running','cancelling','preview']));
    }
    public function inventory(array $p): array
    {
        $db=$this->storage->db();$views=[];
        foreach ($this->websites->websites() as $w) {foreach($w['views'] as $v){$views[$v['id']]=['website'=>$w['name'],'store_code'=>$v['code']];}}
        $rows=$db->fetchAll($db->select()->from($this->storage->table('context'))->order('id ASC'));
        foreach($rows as &$row){$row+=($views[(int)$row['store_id']]??['website'=>'Administration / ancienne Store View','store_code'=>(string)$row['store_id']]);
            $row['keys']=(int)$db->fetchOne($db->select()->from($this->storage->table('entry'),new \Zend_Db_Expr('COUNT(*)'))->where('context_id = ?',$row['id'])->where('generation = ?',$row['generation']));
        }unset($row);
        $temporary=$this->catalog->snapshotInventory();
        return ['indexes'=>$rows,'snapshots'=>$temporary['snapshots'],'expired'=>$temporary['expired'],'bytes'=>$temporary['bytes'],
            'valid'=>$temporary['valid'],'retained'=>$temporary['retained'],'invalid'=>$temporary['invalid'],'last_cleanup'=>$temporary['last_cleanup'],
            'cleanup_blocked'=>$temporary['cleanup_blocked'],'active_jobs'=>$this->active(),
            'selected'=>$this->reading->indexState($p),'warning'=>'Cache de lecture et index uniquement. Les surcharges, l’historique et les caches Magento restent conservés.'];
    }
    private function targets(array $p): array
    {
        $action=$p['action']??'';$ids=[];$files=[];
        if (!in_array($action,['delete_index','delete_all_indexes','clear_direct','purge_expired'],true)) {throw new \InvalidArgumentException('Action de maintenance invalide.');}
        $selected=$this->reading->selected($p);$meta=$this->websites->resolve($selected);$scope=Scope::fromArray($meta['contexts'][0]['scope']);$db=$this->storage->db();
        if ($action==='delete_index'||$action==='delete_all_indexes') {
            $q=$db->select()->from($this->storage->table('context'),['id','scope_hash','controller_module','index_module','generation']);
            if ($action==='delete_index') {$q->where('scope_hash = ?',$scope->hash())->where('controller_module = ?',trim((string)($p['controller_module']??'')))->where('index_module = ?',(string)($p['index_module']??''));}
            $ids=$db->fetchAll($q->order('id ASC'));
        } else {
            $files=$this->catalog->snapshotTargets($action,$scope->hash());
        }
        ksort($files);return ['indexes'=>$ids,'files'=>$files,'scope'=>$scope->toArray(),'action'=>$action];
    }
    private function idle(): void
    {
        if ($this->active()) {throw new \DomainException('Maintenance bloquée : terminer ou annuler les jobs actifs/en attente (y compris prévisualisations historiques). Aucune donnée supprimée.');}
    }
    public function preview(array $p,int $user): array
    {
        $this->idle();$targets=$this->targets($p);$count=count($targets['indexes'])+count($targets['files']);
        $confirmation=$targets['action']==='delete_all_indexes'?'SUPPRIMER '.$count.' INDEX':'CONFIRMER '.$count;
        $payload=['type'=>'maintenance-preview','request'=>$p,'targets'=>$targets,'confirmation'=>$confirmation];
        return ['preview_token'=>$this->storePlan($payload,$user),'indexes'=>count($targets['indexes']),'files'=>count($targets['files']),
            'scope'=>$targets['scope'],'confirmation'=>$confirmation,'warning'=>'Suppression ciblée : les aperçus/onglets dépendants devront être rechargés. Aucun override, historique, CSV ni cache Magento supprimé.'];
    }
    public function apply(array $p,int $user): array
    {
        $preview=$this->readPlan((string)($p['preview_token']??''),$user);
        if (($preview['type']??'')==='maintenance-done') {return $preview['result']+['already_applied'=>true];}
        if (($preview['type']??'')!=='maintenance-preview'||($p['confirmation']??'')!==$preview['confirmation']) {throw new \InvalidArgumentException('Recopier la confirmation exacte de cet aperçu.');}
        $this->idle();$current=$this->targets($preview['request']);
        if ($current!==$preview['targets']) {throw new \DomainException('Les cibles ont changé. Recalculer l’aperçu avant suppression.');}
        $db=$this->storage->db();$db->beginTransaction();
        try {
            foreach($current['indexes'] as $c){
                foreach(['entry','occurrence'] as $table){$db->delete($this->storage->table($table),['context_id = ?'=>$c['id']]);}
                $db->delete($this->storage->table('context'),['id = ?'=>$c['id']]);
            }
            $db->commit();
        }catch(\Throwable $e){$db->rollBack();throw $e;}
        foreach($current['indexes'] as $context){$this->reading->forgetMetadata($context);}
        foreach($current['files'] as $name=>$signature){if(!$this->catalog->deleteSnapshot($name,$signature)){throw new \DomainException('Fichier temporaire absent ou modifié. Recalculer l’aperçu pour terminer la maintenance.');}}
        $result=['deleted_indexes'=>count($current['indexes']),'deleted_files'=>count($current['files']),'preserved'=>['overrides','history','native_translations','source_csv','magento_caches']];
        $record=['date'=>gmdate('c'),'administrator'=>$user,'action'=>$current['action'],'scope'=>$current['scope'],'result'=>$result];
        $this->logger->info('Translation Manager targeted maintenance',$record);
        $audit=dirname($this->catalog->directory()).'/maintenance-audit.jsonl';
        if(file_put_contents($audit,json_encode($record,JSON_THROW_ON_ERROR)."\n",FILE_APPEND|LOCK_EX)===false){throw new \RuntimeException('Maintenance effectuée ; journal fichier indisponible. Voir les logs Magento.');}chmod($audit,0600);
        $preview['type']='maintenance-done';$preview['result']=$result;
        $path=$this->planPath($p['preview_token']);$temp=$path.'.tmp';file_put_contents($temp,json_encode($preview,JSON_THROW_ON_ERROR));chmod($temp,0600);rename($temp,$path);
        return $result;
    }
}
