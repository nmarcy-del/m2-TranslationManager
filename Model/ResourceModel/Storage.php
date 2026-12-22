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
    /** Magento connects with "SET NAMES utf8" by default: MySQL then silently stores emoji as "?". */
    public function storable(string $text): bool
    {
        if (!preg_match('/[\x{10000}-\x{10FFFF}]/u',$text)) { return true; }
        $this->charset??=(string)$this->db()->fetchOne('SELECT @@character_set_connection');
        return $this->charset==='utf8mb4';
    }
    public function context(int $id): array
    {
        $row=$this->db()->fetchRow($this->db()->select()->from($this->table('context'))->where('id = ?', $id));
        if (!$row || !$row['generation']) { throw new \InvalidArgumentException('Context not indexed. Run del001:translation:index.'); }
        return $row;
    }
}
