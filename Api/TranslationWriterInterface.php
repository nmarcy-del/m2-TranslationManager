<?php
declare(strict_types=1);
namespace Del001\TranslationManager\Api;
interface TranslationWriterInterface
{
    /** Atomic scope-specific changes. Each item requires phrase, value (null removes override), revision. */
    public function apply(\Del001\TranslationManager\Model\Scope $scope, array $changes, int $user, string $operation='edit'): array;
}
