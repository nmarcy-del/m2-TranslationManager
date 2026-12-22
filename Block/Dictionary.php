<?php
declare(strict_types=1);
namespace Del001\TranslationManager\Block;
class Dictionary extends \Magento\Framework\View\Element\Template
{
    public function __construct(\Magento\Framework\View\Element\Template\Context $context, private \Del001\TranslationManager\Model\CurrentScope $scope, private \Del001\TranslationManager\Model\RuntimeDictionary $dictionary, array $data=[]) { parent::__construct($context,$data); }
    public function scriptUrl(): string
    {
        $s=$this->scope->get();
        if ($s->area==='adminhtml') { return $this->getUrl('del001_tm/dictionary/index',['_nosid'=>true]); }
        // The store goes in the URL: a page opened with ?___store=x sets no cookie for this second request.
        return $this->getUrl('translationmanager/dictionary/index',['_scope'=>$s->storeId,'_scope_to_url'=>true,'_nosid'=>true,'_query'=>['theme'=>$s->themeId,'locale'=>$s->locale,'v'=>hash('sha256',$this->dictionary->json($s))]]);
    }
}
