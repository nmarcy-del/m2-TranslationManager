<?php
declare(strict_types=1);
namespace Del001\TranslationManager\Model\Workspace;
/** Expected, recoverable capacity failure; contains no private path or snapshot content. */
class CapacityException extends \DomainException
{
    public function __construct(public readonly string $reason='quota')
    {
        parent::__construct($reason==='snapshot_size'
            ? 'Instantané supérieur à 64 Mio. Réduisez le périmètre ou le nombre de locales.'
            : 'Stockage temporaire plein après nettoyage des éléments expirés. Des instantanés valides ou utilisés sont conservés. Réessayez après leur expiration ou consultez la maintenance.');
    }
}
