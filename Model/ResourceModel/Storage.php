<?php
declare(strict_types=1);
namespace Del001\TranslationManager\Model\ResourceModel;
use Magento\Framework\App\ResourceConnection;
class Storage
{
    public function __construct(private ResourceConnection $resource) {}
    public function db(): \Magento\Framework\DB\Adapter\AdapterInterface { return $this->resource->getConnection(); }
    public function table(string $name): string { return $this->resource->getTableName('del001_tm_'.$name); }
    public function coreTable(string $name): string { return $this->resource->getTableName($name); }
    public function context(int $id): array
    {
        $row=$this->db()->fetchRow($this->db()->select()->from($this->table('context'))->where('id = ?', $id));
        if (!$row || !$row['generation']) { throw new \InvalidArgumentException('Context not indexed. Run del001:translation:index.'); }
        return $row;
    }
}
