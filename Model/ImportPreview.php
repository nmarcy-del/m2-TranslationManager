<?php
declare(strict_types=1);
namespace Del001\TranslationManager\Model;
use Del001\TranslationManager\Model\ResourceModel\Storage;
class ImportPreview
{
    public function __construct(private Storage $storage, private CsvCodec $csv) {}
    public function prepare(int $contextId, $handle, string $emptyPolicy='skip'): array
    {
        if (!in_array($emptyPolicy,['skip','write'],true)) { throw new \InvalidArgumentException('Empty policy must be skip or write.'); }
        $context=$this->storage->context($contextId); $scope=Scope::fromArray($context);
        $rows=$this->csv->parse($handle,$scope); $changes=[]; $skipped=0; $unchanged=0;
        $db=$this->storage->db();
        $existing=$db->fetchAll($db->select()->from($this->storage->table('override'))->where('scope_hash = ?',$scope->hash()));
        $map=[]; foreach ($existing as $r) { $map[$r['key_hash']]=$r; }
        foreach ($rows as $r) {
            if ($r['value']==='' && $emptyPolicy==='skip') { $skipped++; continue; }
            $old=$map[hash('sha256',$r['phrase'])]??null;
            if ($old && !$old['is_deleted'] && $old['value']===$r['value']) { $unchanged++; continue; }
            $changes[]=$r+['revision'=>(int)($old['revision']??0),'previous_override'=>$old && !$old['is_deleted']?$old['value']:null];
        }
        return ['scope'=>$scope->toArray(),'context_id'=>$contextId,'changes'=>$changes,'skipped_empty'=>$skipped,'unchanged'=>$unchanged,'total'=>count($rows)];
    }
}
