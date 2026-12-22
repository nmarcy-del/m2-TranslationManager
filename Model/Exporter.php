<?php
declare(strict_types=1);
namespace Del001\TranslationManager\Model;
use Del001\TranslationManager\Model\ResourceModel\Storage;
class Exporter
{
    public function __construct(private Storage $storage, private Query $query, private CsvCodec $csv) {}
    public function export(array $p, string $path): array
    {
        $id=(int)$p['context_id']; $context=$this->storage->context($id);
        if (!in_array($p['mode']??'',['all','filtered','selected'],true) || !in_array($p['format']??'',['standard','enriched'],true)) { throw new \InvalidArgumentException('Invalid export mode or format.'); }
        if ($p['mode']==='selected' && empty($p['ids'])) { throw new \InvalidArgumentException('Selection is empty.'); }
        if (($p['generation']??'')!==$context['generation']) { throw new \DomainException('Index changed. Preview the export again.'); }
        $filters=$p['mode']==='all'?[]:($p['filters']??[]); $ids=$p['mode']==='selected'?($p['ids']??[]):[];
        $db=$this->storage->db(); $handle=fopen($path,'xb'); if (!$handle) { throw new \RuntimeException('Cannot create export.'); }
        chmod($path,0600); $count=0;
        $db->beginTransaction();
        try {
            if ($p['format']==='enriched') { $this->csv->put($handle,CsvCodec::HEADER); }
            $base=$this->query->select($id,$filters,$ids); $last='';
            do {
                $s=clone $base;
                $s->where('e.key_hash > ?',$last)->order('e.key_hash ASC')->limit(500);
                $rows=$db->fetchAll($s);
                foreach ($rows as $row) {
                    $value=(!$row['has_definition']&&!$row['overridden'])?'':$row['effective'];
                    $r=[$row['phrase'],$value];
                    if ($p['format']==='enriched') {
                        $status=$row['overridden']?'overridden':(!$row['has_definition']?'missing':($row['effective']===$row['phrase']?'identical':'available'));
                        $sources=json_decode($row['sources'],true,512,JSON_THROW_ON_ERROR);
                        $provenance=implode('|',array_unique(array_column($sources,'category')));
                        $r=array_merge($r,[$context['locale'],$context['store_id'],$context['theme_id'],$context['area'],$row['kind'],$status,$provenance,$row['revision']]);
                    }
                    $this->csv->put($handle,$r); $last=$row['key_hash']; $count++;
                }
            } while (count($rows)===500);
            $db->commit();
        } catch (\Throwable $e) { $db->rollBack(); fclose($handle); unlink($path); throw $e; }
        fclose($handle); return ['count'=>$count,'filename'=>basename($path),'sha256'=>hash_file('sha256',$path)];
    }
}
