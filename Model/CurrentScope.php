<?php
declare(strict_types=1);
namespace Del001\TranslationManager\Model;
use Magento\Framework\App\State;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Store\Model\StoreManagerInterface;
class CurrentScope
{
    public function __construct(private State $state, private ResolverInterface $locale, private DesignInterface $design, private StoreManagerInterface $stores,
        private \Magento\Framework\View\Design\Theme\ThemeProviderInterface $themes) {}
    public function get(?string $locale = null, ?string $area = null): Scope
    {
        $area ??= $this->state->getAreaCode();
        $store=$area === 'adminhtml' ? 0 : (int)$this->stores->getStore()->getId();
        if ($area === 'webapi_rest') {
            // The checkout talks to REST, which loads no theme: use the one configured for the Store View.
            $area='frontend'; $theme=$this->design->getConfigurationDesignTheme($area, ['store'=>$store]);
            if (!is_numeric($theme)) { $theme=$this->themes->getThemeByFullPath($area.'/'.$theme)->getId(); }
        } else { $theme=$this->design->getDesignTheme()->getId(); }
        return new Scope($store, $locale ?? $this->locale->getLocale(), (int)$theme, $area);
    }
}
