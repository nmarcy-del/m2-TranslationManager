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
    /** Sorted, so that the same overrides always give the same hash: it is the version in the script URL. */
    public function json(Scope $scope): string
    {
        $data=$this->get($scope); ksort($data,SORT_STRING);
        return json_encode((object)$data,JSON_THROW_ON_ERROR|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_QUOT|JSON_HEX_APOS);
    }
    public function invalidate(): void { $this->cache->clean([self::TAG]); }
}
