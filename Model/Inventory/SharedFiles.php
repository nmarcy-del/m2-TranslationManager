<?php
declare(strict_types=1);
namespace Del001\TranslationManager\Model\Inventory;
/** Request/worker-batch cache only. Source bytes are read once, independently of consumers. */
class SharedFiles
{
    private static array $values=[];
    public static int $reads=0;
    public static function reset(): void { self::$values=[]; self::$reads=0; }
    public static function remember(string $key, callable $load): array
    {
        if (!isset(self::$values[$key])) { self::$values[$key]=$load(); self::$reads++; }
        return self::$values[$key];
    }
}
