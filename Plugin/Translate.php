<?php
declare(strict_types=1);
namespace Del001\TranslationManager\Plugin;
use Del001\TranslationManager\Model\CurrentScope;
use Del001\TranslationManager\Model\RuntimeDictionary;
class Translate
{
    private \WeakMap $overrides;
    private bool $paused=false;
    public function __construct(private CurrentScope $scope, private RuntimeDictionary $dictionary, private \Magento\Framework\App\State $state) { $this->overrides=new \WeakMap(); }
    public function beforeLoadData(\Magento\Framework\Translate $subject, $area=null, $forceReload=false): array
    {
        unset($this->overrides[$subject]);
        return [$area,$forceReload];
    }
    public function afterLoadData(\Magento\Framework\Translate $subject, $result, $area=null)
    {
        if ($subject instanceof \Del001\TranslationManager\Model\Inventory\AuditTranslator) { return $result; }
        // Emails load 'frontend' from a REST, admin or cron request: the area asked for wins over the area of the request.
        try { $area??=$this->state->getAreaCode(); } catch (\Magento\Framework\Exception\LocalizedException $e) { return $result; }
        if (!in_array($area,['frontend','adminhtml','webapi_rest'],true)) { return $result; }
        try { $scope=$this->scope->get($subject->getLocale(),$area); } catch (\InvalidArgumentException $e) { return $result; }
        $this->overrides[$subject]=$this->dictionary->get($scope);
        return $result;
    }
    public function after_resetState(\Magento\Framework\Translate $subject, $result)
    {
        unset($this->overrides[$subject]);
        return $result;
    }
    public function afterGetData(\Magento\Framework\Translate $subject, array $result): array
    { return $this->paused ? $result : array_replace($result, $this->overrides[$subject] ?? []); }
    public function withoutOverrides(callable $operation): mixed
    {
        $before=$this->paused; $this->paused=true;
        try { return $operation(); } finally { $this->paused=$before; }
    }
}
