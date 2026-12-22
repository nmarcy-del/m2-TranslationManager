<?php
declare(strict_types=1);
namespace Del001\TranslationManager\Model;
use Magento\Framework\App\State;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Store\Model\StoreManagerInterface;
class CurrentScope
{
    public function __construct(private State $state, private ResolverInterface $locale, private DesignInterface $design, private StoreManagerInterface $stores) {}
    public function get(?string $locale = null): Scope
    {
        $area=$this->state->getAreaCode();
        return new Scope($area === 'adminhtml' ? 0 : (int)$this->stores->getStore()->getId(), $locale ?? $this->locale->getLocale(), (int)$this->design->getDesignTheme()->getId(), $area);
    }
}
