<?php
declare(strict_types=1);
namespace Del001\TranslationManager\Model\ResourceModel;
use Magento\Framework\App\ResourceConnection;
class Storage
{
    private ?string $charset=null;
    public function __construct(private ResourceConnection $resource) {}
    public function db(): \Magento\Framework\DB\Adapter\AdapterInterface { return $this->resource->getConnection(); }
    public function table(string $name): string { return $this->resource->getTableName('del001_tm_'.$name); }
    public function coreTable(string $name): string { return $this->resource->getTableName($name); }
    /** Emoji need utf8mb4 on the connection (Magento < 2.4.9 uses utf8) and on the table: otherwise MySQL silently stores "?". */
    public function storable(string $text): bool
    {
        if (!preg_match('/[\x{10000}-\x{10FFFF}]/u',$text)) { return true; }
        $this->charset??=(string)$this->db()->fetchOne(
            "SELECT IF(@@character_set_connection='utf8mb4',CHARACTER_SET_NAME,@@character_set_connection) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME='value'",[$this->table('override')]);
        return $this->charset==='utf8mb4';
    }
    public function context(int $id): array
    {
        $row=$this->db()->fetchRow($this->db()->select()->from($this->table('context'))->where('id = ?', $id));
        if (!$row || !$row['generation']) { throw new \InvalidArgumentException('Context not indexed. Run del001:translation:index.'); }
        return $row;
    }
}
