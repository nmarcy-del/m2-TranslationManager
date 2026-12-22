<?php
declare(strict_types=1);
namespace Del001\TranslationManager\Model;
use Del001\TranslationManager\Model\ResourceModel\Storage;
use Magento\Framework\App\CacheInterface;
class RuntimeDictionary
{
    public const TAG = 'DEL001_TRANSLATIONS';
    public function __construct(private Storage $storage, private CacheInterface $cache) {}
    public function get(Scope $scope): array
    {
        $db=$this->storage->db();
        $rows=$db->fetchAll($db->select()->from($this->storage->table('override'), ['phrase','value'])
            ->where('scope_hash = ?', $scope->hash())->where('is_deleted = 0'));
        $data=[]; foreach ($rows as $row) { $data[$row['phrase']]=$row['value']; }
        // No cache write here: avoids an in-flight reader repopulating a stale dictionary after invalidation.
        return $data;
    }
    public function invalidate(): void { $this->cache->clean([self::TAG]); }
}
