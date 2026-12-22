<?php
declare(strict_types=1);
namespace Del001\TranslationManager\Model;
use Del001\TranslationManager\Model\ResourceModel\Storage;
class Query
{
    public function __construct(private Storage $storage) {}
    public function select(int $contextId, array $filters = [], array $ids = [])
    {
        foreach ($filters as $value) {
            if (!is_string($value) || strlen($value)>4000) { throw new \InvalidArgumentException('Filter values must be strings up to 4000 bytes.'); }
        }
        $c=$this->storage->context($contextId); $db=$this->storage->db();
        $s=$db->select()->from(['e'=>$this->storage->table('entry')])
          ->joinLeft(['o'=>$this->storage->table('override')], 'o.key_hash=e.key_hash AND '.$db->quoteInto('o.scope_hash = ?', $c['scope_hash']),
            ['effective'=>new \Zend_Db_Expr("CASE WHEN o.id IS NOT NULL AND o.is_deleted=0 THEN o.value WHEN e.kind='js' AND e.js_deployed=1 THEN COALESCE(e.native_js_value,e.phrase) ELSE COALESCE(e.native_value,e.phrase) END"),
             'revision'=>new \Zend_Db_Expr('COALESCE(o.revision,0)'), 'effective_js'=>new \Zend_Db_Expr("CASE WHEN o.id IS NOT NULL AND o.is_deleted=0 THEN o.value WHEN e.js_deployed=1 THEN COALESCE(e.native_js_value,e.phrase) ELSE NULL END"), 'overridden'=>new \Zend_Db_Expr('CASE WHEN o.id IS NOT NULL AND o.is_deleted=0 THEN 1 ELSE 0 END')])
          ->where('e.context_id = ?', $contextId)->where('e.generation = ?', $c['generation']);
        $active='(o.id IS NOT NULL AND o.is_deleted=0)';
        $effective="CASE WHEN $active THEN o.value WHEN e.kind='js' AND e.js_deployed=1 THEN COALESCE(e.native_js_value,e.phrase) ELSE COALESCE(e.native_value,e.phrase) END";
        $status=(string)($filters['status']??'');
        if ($status==='missing') { $s->where('e.has_definition=0 AND NOT '.$active); }
        elseif ($status==='identical') { $s->where('CAST(('.$effective.') AS BINARY) = CAST(e.phrase AS BINARY) AND (e.has_definition=1 OR '.$active.')'); }
        elseif ($status==='available') { $s->where('(e.has_definition=1 OR '.$active.')'); }
        elseif ($status==='overridden') { $s->where($active); }
        elseif ($status==='conflict') { $s->where('e.conflict=1'); }
        elseif ($status!=='') { throw new \InvalidArgumentException('Unknown status.'); }
        if (!empty($filters['q'])) {
            $q='%'.addcslashes(mb_substr((string)$filters['q'],0,1000),'\\%_').'%';
            $s->where('(e.phrase LIKE '.$db->quote($q).' OR ('.$effective.') LIKE '.$db->quote($q).')');
        }
        if (!empty($filters['kind'])) {
            if (!in_array($filters['kind'],['php','js','mixed'],true)) { throw new \InvalidArgumentException('Unknown kind.'); }
            $s->where('e.kind IN (?)',$filters['kind']==='mixed'?['mixed']:[$filters['kind'],'mixed']);
        }
        $of=[];
        foreach (['module','category','package'] as $field) {
            if (!empty($filters[$field])) { $of[$field]=(string)$filters[$field]; }
        }
        if ($of) {
            $sub=$db->select()->from(['src'=>$this->storage->table('occurrence')],new \Zend_Db_Expr('1'))
                ->where('src.context_id=e.context_id AND src.generation=e.generation AND src.key_hash=e.key_hash');
            foreach ($of as $field=>$value) { $sub->where('src.'.$field.' = ?', $value); }
            $s->where('EXISTS ('.$sub.')');
        }
        if ($ids) {
            if (count($ids)>10000 || array_filter($ids,static fn($x)=>!is_string($x)||!preg_match('/^[a-f0-9]{64}$/D',$x))) { throw new \InvalidArgumentException('Invalid selection.'); }
            $s->where('e.key_hash IN (?)',$ids);
        }
        return $s;
    }
    public function count(int $context, array $filters=[], array $ids=[]): int
    {
        $s=$this->select($context,$filters,$ids)->reset(\Zend_Db_Select::COLUMNS)->columns(new \Zend_Db_Expr('COUNT(*)'));
        return (int)$this->storage->db()->fetchOne($s);
    }
    public function page(int $context, array $filters, int $page=1, int $size=50, string $sort='phrase', string $dir='ASC'): array
    {
        $sort=['phrase'=>'e.phrase','effective'=>'effective','kind'=>'e.kind'][$sort]??'e.phrase';
        $dir=strtoupper($dir)==='DESC'?'DESC':'ASC'; $size=max(1,min(200,$size)); $page=max(1,$page);
        $rows=$this->storage->db()->fetchAll($this->select($context,$filters)->order($sort.' '.$dir)->order('e.key_hash ASC')->limitPage($page,$size));
        foreach ($rows as &$row) { $row['sources']=json_decode($row['sources'],true,512,JSON_THROW_ON_ERROR); }
        return ['items'=>$rows,'total'=>$this->count($context,$filters),'page'=>$page,'size'=>$size];
    }
}
