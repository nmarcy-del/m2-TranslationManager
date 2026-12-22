<?php
declare(strict_types=1);
namespace Del001\TranslationManager\Block\Adminhtml;
class App extends \Magento\Backend\Block\Template
{
    public function config(): string
    {
        return json_encode(['endpoint'=>$this->getUrl('del001_tm/api/request'),'download'=>$this->getUrl('del001_tm/download/index')],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR);
    }
}
