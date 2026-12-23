<?php
declare(strict_types=1);
namespace Del001\TranslationManager\Model\Workspace;
/** Expected, recoverable capacity failure; contains no private path or snapshot content. */
class CapacityException extends \DomainException
{
    public function __construct(public readonly string $reason='quota')
    {
        parent::__construct($reason==='snapshot_size'
            ? 'Snapshot larger than 64 MiB. Narrow the scope or reduce the number of locales.'
            : 'Temporary storage still full after removing expired items. Snapshots that are valid or in use are kept. Try again once they expire, or open Maintenance.');
    }
}
