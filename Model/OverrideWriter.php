<?php
declare(strict_types=1);
namespace Del001\TranslationManager\Model;
use Del001\TranslationManager\Model\ResourceModel\Storage;
use Magento\Framework\App\Cache\TypeListInterface;
class OverrideWriter implements \Del001\TranslationManager\Api\TranslationWriterInterface
{
    public function __construct(private Storage $storage, private RuntimeDictionary $dictionary, private TypeListInterface $cacheTypes) {}
    public function apply(Scope $scope, array $changes, int $user, string $operation = 'edit', bool $transaction = true): array
    {
        if (!array_is_list($changes) || !$changes || count($changes)>10000) { throw new \InvalidArgumentException('Expected 1–10000 changes.'); }
        foreach ($changes as $change) {
            if (!is_array($change) || !isset($change['phrase']) || !is_string($change['phrase']) || !array_key_exists('value',$change)
                || !isset($change['revision']) || filter_var($change['revision'],FILTER_VALIDATE_INT,['options'=>['min_range'=>0]])===false) {
                throw new \InvalidArgumentException('Each change requires a string phrase, explicit value (or null) and a nonnegative integer revision.');
            }
        }
        $db=$this->storage->db(); $table=$this->storage->table('override');
        // Deterministic lock ordering for overlapping imports.
        usort($changes, static fn($a,$b)=>strcmp(hash('sha256',(string)$a['phrase']),hash('sha256',(string)$b['phrase'])));
        if ($transaction) { $db->beginTransaction(); } $result=[]; $seen=[];
        try {
            foreach ($changes as $c) {
                $phrase=(string)($c['phrase']??''); $value=$c['value']??null;
                if ($phrase==='' || strlen($phrase)>65535 || ($value!==null && (!is_string($value) || strlen($value)>65535))
                    || !mb_check_encoding($phrase,'UTF-8') || ($value!==null && !mb_check_encoding($value,'UTF-8')) || !isset($c['revision'])) {
                    throw new \InvalidArgumentException('Invalid phrase, UTF-8, value or missing revision.');
                }
                if (!$this->storage->storable($phrase.$value)) { throw new \InvalidArgumentException('Caractère non pris en charge par la connexion MySQL de Magento (emoji) : '.mb_substr($phrase,0,80)); }
                $hash=hash('sha256',$phrase);
                if (isset($seen[$hash])) { throw new \InvalidArgumentException('Duplicate phrase in changes.'); } $seen[$hash]=true;
                // Insert a tombstone before locking also serializes concurrent first writes.
                $db->insertOnDuplicate($table,['scope_hash'=>$scope->hash(),'key_hash'=>$hash,'phrase'=>$phrase,'value'=>'','revision'=>0,'is_deleted'=>1],['key_hash']);
                $row=$db->fetchRow($db->select()->from($table)->where('scope_hash = ?', $scope->hash())->where('key_hash = ?', $hash)->forUpdate(true));
                if ($row['phrase']!==$phrase || (int)$row['revision']!==(int)$c['revision']) { throw new \DomainException('Translation changed concurrently; reload the preview.'); }
                $revision=(int)$row['revision']+1;
                $db->update($table,['value'=>$value??'', 'is_deleted'=>$value===null?1:0, 'revision'=>$revision],['id = ?'=>(int)$row['id']]);
                $db->insert($this->storage->table('history'),['scope_hash'=>$scope->hash(),'key_hash'=>$hash,'phrase'=>$phrase,'old_value'=>$row['is_deleted']?null:$row['value'],'new_value'=>$value,'revision'=>$revision,'user_id'=>$user,'operation'=>$operation]);
                // Make newly imported keys visible in every active index for this exact scope.
                $contexts=$db->fetchAll($db->select()->from($this->storage->table('context'),['id','generation'])->where('scope_hash = ?',$scope->hash())->where('generation <> ?', ''));
                foreach ($contexts as $context) {
                    $db->insertOnDuplicate($this->storage->table('entry'),[
                        'context_id'=>$context['id'],'generation'=>$context['generation'],'key_hash'=>$hash,'phrase'=>$phrase,
                        'native_value'=>null,'kind'=>'mixed','has_definition'=>0,'conflict'=>0,'sources'=>'[]'
                    ],['key_hash']);
                }
                $result[]=['phrase'=>$phrase,'revision'=>$revision];
            }
            if ($transaction) { $db->commit(); }
        } catch (\Throwable $e) { if ($transaction) { $db->rollBack(); } throw $e; }
        if ($transaction) { $this->dictionary->invalidate();
        // Existing full-page HTML includes PHP translations. There is no phrase-level FPC tag in core.
        $this->cacheTypes->cleanType('full_page'); }
        return $result;
    }
    /** One real transaction across all locales, with cache invalidation after commit. */
    public function applyBatch(array $groups,int $user,string $operation): array
    {
        usort($groups,static fn($a,$b)=>strcmp(Scope::fromArray($a['scope'])->hash(),Scope::fromArray($b['scope'])->hash()));
        $count=array_sum(array_map(static fn($g)=>count($g['changes']),$groups));
        if (!$count||$count>10000) { throw new \InvalidArgumentException('Import requires 1–10000 changed cells.'); }
        $db=$this->storage->db(); $db->beginTransaction(); $result=[];
        try { foreach ($groups as $g) { $result=array_merge($result,$this->apply(Scope::fromArray($g['scope']),$g['changes'],$user,$operation,false)); } $db->commit(); }
        catch (\Throwable $e) { $db->rollBack(); throw $e; }
        $this->dictionary->invalidate(); $this->cacheTypes->cleanType('full_page'); return $result;
    }
}
