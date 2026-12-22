<?php
declare(strict_types=1);
namespace Del001\TranslationManager\Controller\Adminhtml\Download;
class Index extends \Magento\Backend\App\Action implements \Magento\Framework\App\Action\HttpGetActionInterface
{
    public const ADMIN_RESOURCE='Del001_TranslationManager::view';
    public function __construct(\Magento\Backend\App\Action\Context $context, private \Del001\TranslationManager\Model\Jobs $jobs,
        private \Magento\Backend\Model\Auth\Session $auth, private \Magento\Framework\App\Response\Http\FileFactory $files)
    { parent::__construct($context); }
    public function execute()
    {
        // Same 404 for missing, foreign or forbidden jobs; other exceptions become an admin error page.
        try { $row=$this->jobs->owned((int)$this->getRequest()->getParam('job_id'),(int)$this->auth->getUser()->getId()); }
        catch (\InvalidArgumentException $e) { throw new \Magento\Framework\Exception\NotFoundException(__('Export not available.')); }
        if (!$this->_authorization->isAllowed('Del001_TranslationManager::'.($row['kind']==='import'?'import':'export'))) { throw new \Magento\Framework\Exception\NotFoundException(__('Export not available.')); }
        $r=json_decode($row['result']??'{}',true); $name=$r['filename']??'';
        if (!in_array($row['kind'],['export','import'],true)||$row['state']!=='done'||!preg_match('/^[a-f0-9]{32}\.csv$/D',$name)||!is_file($this->jobs->directory().'/'.$name)) { throw new \Magento\Framework\Exception\NotFoundException(__('Export not available.')); }
        return $this->files->create('translations-'.$row['id'].'.csv',['type'=>'filename','value'=>'del001_translation_manager/'.$name,'rm'=>false],\Magento\Framework\App\Filesystem\DirectoryList::VAR_DIR,'text/csv; charset=UTF-8');
    }
}
