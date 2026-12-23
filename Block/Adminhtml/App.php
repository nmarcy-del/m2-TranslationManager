<?php
declare(strict_types=1);
namespace Del001\TranslationManager\Block\Adminhtml;
class App extends \Magento\Backend\Block\Template
{
    public function __construct(\Magento\Backend\Block\Template\Context $context, private \Magento\Framework\Locale\ResolverInterface $localeResolver, array $data = [])
    {
        parent::__construct($context, $data);
    }
    public function config(): string
    {
        return json_encode(['endpoint'=>$this->getUrl('del001_tm/api/request'),'download'=>$this->getUrl('del001_tm/download/index'),
            'locale'=>$this->localeResolver->getLocale(),'i18n'=>(object)$this->dictionary()],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR);
    }
    /** js-translation.json does not cover the bundle: i18n/en_US.csv lists its texts and the API messages. */
    private function dictionary(): array
    {
        $out=[]; $handle=fopen(dirname(__DIR__,2).'/i18n/en_US.csv','rb');
        while (($row=fgetcsv($handle,0,',','"',''))!==false) {
            $text=(string)__($row[0]); if ($text!==$row[0]) { $out[$row[0]]=$text; }
        }
        fclose($handle); return $out;
    }
}
