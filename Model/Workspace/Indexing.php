<?php
declare(strict_types=1);
namespace Del001\TranslationManager\Model\Workspace;
use Del001\TranslationManager\Model\{Scope,Indexer};
use Del001\TranslationManager\Model\ResourceModel\Storage;
/** Persistence only. All native values/provenance come unchanged from the V0.3.0 collector. */
class Indexing
{
    public function __construct(private Storage $storage,private Indexer $collector) {}
    public function execute(Scope $scope,string $controller='',string $module=''): array
    {
        if ($module!==''&&!preg_match('/^[A-Za-z][A-Za-z0-9]*_[A-Za-z0-9_]+$/D',$module)) {throw new \InvalidArgumentException('Module invalide.');}
        $native=$this->collector->execute($scope,$controller,true);$rows=[];
        foreach($native['rows'] as $r){
            $sources=json_decode($r['sources'],true,512,JSON_THROW_ON_ERROR);
            if($module!==''&&!array_filter($sources,static fn($s)=>$s['module']===$module)){continue;}
            $rows[]=$r;
        }
        $db=$this->storage->db();$table=$this->storage->table('context');$generation=bin2hex(random_bytes(16));$db->beginTransaction();
        try {
            $c=$scope->toArray()+['scope_hash'=>$scope->hash(),'controller_module'=>$controller,'index_module'=>$module,'generation'=>'','state'=>'indexing'];
            $db->insertOnDuplicate($table,$c,['state']);
            $id=(int)$db->fetchOne($db->select()->from($table,'id')->where('scope_hash = ?',$scope->hash())->where('controller_module = ?',$controller)->where('index_module = ?',$module));
            $entries=[];$occurrences=[];
            foreach($rows as $r){
                unset($r['id'],$r['created_at']);$r['context_id']=$id;$r['generation']=$generation;$entries[]=$r;
                foreach(json_decode($r['sources'],true,512,JSON_THROW_ON_ERROR) as $s){$occurrences[]=['context_id'=>$id,'generation'=>$generation,'key_hash'=>$r['key_hash'],'module'=>$s['module'],'category'=>$s['category'],'package'=>$s['package'],'path'=>$s['path'],'kind'=>$s['kind']];}
            }
            foreach(array_chunk($entries,300)as $batch){$db->insertMultiple($this->storage->table('entry'),$batch);}
            foreach(array_chunk($occurrences,500)as $batch){$db->insertMultiple($this->storage->table('occurrence'),$batch);}
            $db->update($table,['generation'=>$generation,'state'=>'ready','error'=>null,'indexed_at'=>gmdate('Y-m-d H:i:s')],['id = ?'=>$id]);$db->commit();
        }catch(\Throwable $e){$db->rollBack();throw $e;}
        return ['context_id'=>$id,'entries'=>count($rows),'generation'=>$generation,'index_module'=>$module];
    }
}
