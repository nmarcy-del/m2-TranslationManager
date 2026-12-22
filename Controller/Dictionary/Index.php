<?php
declare(strict_types=1);
namespace Del001\TranslationManager\Controller\Dictionary;
class Index extends \Magento\Framework\App\Action\Action implements \Magento\Framework\App\Action\HttpGetActionInterface
{
    public function __construct(\Magento\Framework\App\Action\Context $context, private \Del001\TranslationManager\Model\RuntimeDictionary $dictionary,
        private \Magento\Store\Model\StoreManagerInterface $stores, private \Magento\Framework\View\Design\Theme\ThemeProviderInterface $themes,
        private \Magento\Framework\Controller\Result\RawFactory $rawFactory)
    { parent::__construct($context); }
    public function execute()
    {
        $r=$this->rawFactory->create();
        $r->setHeader('Content-Type','application/javascript; charset=UTF-8',true)->setHeader('X-Content-Type-Options','nosniff',true);
        try {
            $store=$this->stores->getStore(); $themeId=(int)$this->getRequest()->getParam('theme'); $theme=$this->themes->getThemeById($themeId);
            if (!(int)$store->getId() || !$store->isActive() || !$theme->getId() || $theme->getArea()!=='frontend') { throw new \InvalidArgumentException('Invalid storefront context.'); }
            $s=new \Del001\TranslationManager\Model\Scope((int)$store->getId(),(string)$this->getRequest()->getParam('locale'),$themeId);
            $json=$this->dictionary->json($s);
            $version=hash('sha256',$json);
            $r->setHeader('X-Translation-Version',$version,true);
            // An outdated version still gets the current overrides, but must not be stored under its URL.
            if ($this->getRequest()->getParam('v')===$version) { $this->getResponse()->setPrivateHeaders(31536000); }
            return $r->setContents('window.del001TranslationOverrides=JSON.parse('.json_encode($json,JSON_THROW_ON_ERROR|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_QUOT|JSON_HEX_APOS).');');
        } catch (\InvalidArgumentException $e) { return $r->setHttpResponseCode(400)->setContents('/* Invalid translation context. */'); }
    }
}
