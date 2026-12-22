<?php
declare(strict_types=1);
namespace Del001\TranslationManager\Controller\Adminhtml\Manager;
class Index extends \Magento\Backend\App\Action implements \Magento\Framework\App\Action\HttpGetActionInterface
{
    public const ADMIN_RESOURCE='Del001_TranslationManager::view';
    public function execute()
    {
        $page=$this->resultFactory->create(\Magento\Framework\Controller\ResultFactory::TYPE_PAGE);
        $page->setActiveMenu('Del001_TranslationManager::manager');
        $page->getConfig()->getTitle()->prepend(__('Translation Manager'));
        return $page;
    }
}
