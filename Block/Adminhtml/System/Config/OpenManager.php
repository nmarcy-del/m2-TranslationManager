<?php
declare(strict_types=1);
namespace Del001\TranslationManager\Block\Adminhtml\System\Config;

use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;

/** Navigation control only: no config value is persisted. */
class OpenManager extends Field
{
    protected function _getElementHtml(AbstractElement $element)
    {
        return sprintf(
            '<a class="action-default" href="%s">%s</a>',
            $this->escapeUrl($this->getUrl('del001_tm/manager/index')),
            $this->escapeHtml((string)__('Ouvrir Translation Manager'))
        );
    }
}
