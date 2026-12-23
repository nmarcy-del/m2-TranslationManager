<?php
declare(strict_types=1);
namespace Del001\TranslationManager\Model\Workspace;
/** Shared admission lock: requests, worker, CLI and maintenance cannot cross a purge. */
class Gate
{
    private int $depth=0;
    public function __construct(private \Magento\Framework\Lock\LockManagerInterface $locks) {}
    public function run(callable $operation, int $wait=0)
    {
        if ($this->depth) { return $operation(); }
        if (!$this->locks->lock('del001_tm_workspace_ops',$wait)) { throw new \DomainException('Another Translation Manager operation is running. Try again when it is finished. Nothing was deleted.'); }
        $this->depth++;
        try { return $operation(); } finally { $this->depth--; $this->locks->unlock('del001_tm_workspace_ops'); }
    }
}
