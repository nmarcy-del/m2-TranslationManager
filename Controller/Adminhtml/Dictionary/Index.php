<?php
declare(strict_types=1);
namespace Del001\TranslationManager\Controller\Adminhtml\Dictionary;
class Index extends \Magento\Backend\App\Action implements \Magento\Framework\App\Action\HttpGetActionInterface
{
    public const ADMIN_RESOURCE='Magento_Backend::admin';
    public function __construct(\Magento\Backend\App\Action\Context $context, private \Del001\TranslationManager\Model\CurrentScope $scope,
        private \Del001\TranslationManager\Model\RuntimeDictionary $dictionary, private \Magento\Framework\Controller\Result\RawFactory $rawFactory)
    { parent::__construct($context); }
    public function execute()
    {
        $r=$this->rawFactory->create();
        $s=$this->scope->get();
        $json=json_encode((object)$this->dictionary->get($s),JSON_THROW_ON_ERROR|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_QUOT|JSON_HEX_APOS);
        return $r->setHeader('Content-Type','application/javascript; charset=UTF-8',true)
            ->setHeader('Cache-Control','private, no-store, max-age=0',true)->setHeader('X-Content-Type-Options','nosniff',true)
            ->setHeader('X-Translation-Version',hash('sha256',$json),true)
            ->setContents('window.del001TranslationOverrides=JSON.parse('.json_encode($json,JSON_THROW_ON_ERROR|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_QUOT|JSON_HEX_APOS).');');
    }
}
