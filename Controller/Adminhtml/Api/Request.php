<?php
declare(strict_types=1);
namespace Del001\TranslationManager\Controller\Adminhtml\Api;
use Magento\Backend\App\Action;
use Del001\TranslationManager\Model\ResourceModel\Storage;
use Del001\TranslationManager\Model\Query;
use Del001\TranslationManager\Model\Scope;
use Del001\TranslationManager\Model\OverrideWriter;
use Del001\TranslationManager\Model\ImportPreview;
use Del001\TranslationManager\Model\Jobs;
class Request extends Action implements \Magento\Framework\App\Action\HttpPostActionInterface
{
    public const ADMIN_RESOURCE='Del001_TranslationManager::view';
    public function __construct(Action\Context $context, private Storage $storage, private Query $query, private OverrideWriter $writer,
        private ImportPreview $importer, private Jobs $jobs, private \Magento\Backend\Model\Auth\Session $auth,
        private \Magento\Store\Model\StoreManagerInterface $stores, private \Magento\Framework\Locale\ConfigInterface $locales,
        private \Magento\Theme\Model\ResourceModel\Theme\CollectionFactory $themes,
        private \Del001\TranslationManager\Model\WebsiteScope $websiteScope,
        private \Del001\TranslationManager\Model\Workspace\Catalog $catalog,
        private \Del001\TranslationManager\Model\Workspace\Transfers $transfers,
        private \Del001\TranslationManager\Model\Workspace\Reading $reading,
        private \Del001\TranslationManager\Model\Workspace\Gate $gate,
        private \Del001\TranslationManager\Model\Workspace\Maintenance $maintenance,
        private \Del001\TranslationManager\Model\Workspace\Comparison $comparison,
        private \Del001\TranslationManager\Model\Workspace\Dormant $dormant,
        private \Del001\TranslationManager\Model\Workspace\DisplayPreferences $displayPreferences,
        private \Magento\Framework\Module\ModuleListInterface $modules, private \Psr\Log\LoggerInterface $logger)
    { parent::__construct($context); }
    private function allow(string $permission): void
    { if (!$this->_authorization->isAllowed('Del001_TranslationManager::'.$permission)) { throw new \UnexpectedValueException('Permission denied.'); } }
    private function json(array $p,string $key): array
    {
        $r=json_decode((string)($p[$key]??'{}'),true,32,JSON_THROW_ON_ERROR);
        if (!is_array($r)) { throw new \InvalidArgumentException('Invalid request field: '.$key); } return $r;
    }
    public function execute()
    {
        // Long reads must not hold the admin session: queued polls would hit Redis max_concurrency and fail with 500.
        $this->_session->writeClose();
        $post=$this->getRequest()->getPostValue();$op=is_array($post)?(string)($post['op']??''):'';
        if (in_array($op,['jobs','bootstrap','resolveWebsite','dormantOverrides','cancelJob','displayPreferencesGet','displayPreferencesSave','displayPreferencesReset'],true)) { return $this->process(); }
        // Requests of one admin used to queue on that session lock (30 s by default); they now queue here.
        try { return $this->gate->run(fn()=>$this->process(),30); }
        catch (\DomainException $e) { return $this->resultFactory->create(\Magento\Framework\Controller\ResultFactory::TYPE_JSON)->setHttpResponseCode(409)->setData(['ok'=>false,'error'=>$e->getMessage()]); }
    }
    private function process()
    {
        $response=$this->resultFactory->create(\Magento\Framework\Controller\ResultFactory::TYPE_JSON);
        try {
            $p=$this->getRequest()->getPostValue(); if (!is_array($p)) { throw new \InvalidArgumentException('POST body required.'); }
            $op=(string)($p['op']??''); $user=(int)$this->auth->getUser()->getId();
            $db=$this->storage->db(); $id=(int)($p['context_id']??0);
            $filters=json_decode((string)($p['filters']??'{}'),true,32,JSON_THROW_ON_ERROR);
            if (!is_array($filters)) { throw new \InvalidArgumentException('Invalid filters.'); }
            switch ($op) {
            case 'bootstrap':
                $contexts=$db->fetchAll($db->select()->from($this->storage->table('context'))->order('id ASC'));
                $permissions=[]; foreach (['view','edit','import','export','index','maintenance'] as $name) { $permissions[$name]=$this->_authorization->isAllowed('Del001_TranslationManager::'.$name); }
                $result=['contexts'=>$contexts,'websites'=>$this->websiteScope->websitesWithThemes(),'modules'=>$this->modules->getNames(),'permissions'=>$permissions,'version'=>'0.4.0','compare_lot_a'=>true]; break;
            case 'resolveWebsite':
                $result=$this->websiteScope->describeSelection($this->json($p,'request')); break;
            case 'dormantOverrides':
                $result=$this->dormant->page((int)($p['page']??1)); break;
            case 'directRead':
            case 'openIndex':
                $request=$this->json($p,'request');$request['mode']=$op==='directRead'?'direct':'indexed';
                if ($op==='directRead') {
                    @ini_set('display_errors','0');$reserve=str_repeat('x',65536);
                    register_shutdown_function(static function() use(&$reserve) {
                        $e=error_get_last();if ($e&&in_array($e['type'],[E_ERROR,E_CORE_ERROR,E_COMPILE_ERROR],true)) {
                            $reserve='';if (!headers_sent()) { http_response_code(504);header('Content-Type: application/json'); }
                            echo json_encode(['ok'=>false,'error'=>'Direct read interrupted by a server limit. Narrow the scope or start an indexing run. No background job was started.']);
                        }
                    });
                }
                $result=$this->reading->open($request,$user);break;
            case 'indexState':
                $result=$this->reading->indexState($this->json($p,'request'));break;
            case 'prepareWorkspace':
                $request=$this->json($p,'request');$mode=$request['mode']??'direct';
                if ($mode!=='index') { $request['mode']=$mode;$result=$this->reading->open($request,$user);break; }
                $this->allow('index');$request=$this->reading->selected($request);
                $result=['job_id'=>$this->jobs->create('index',['v03'=>true]+$request,$user),'operation'=>'index','state'=>'queued'];break;
            case 'maintenanceList':
                $this->allow('maintenance');$result=$this->maintenance->inventory($this->json($p,'request'));break;
            case 'maintenancePreview':
                $this->allow('maintenance');$result=$this->maintenance->preview($this->json($p,'request'),$user);break;
            case 'maintenanceApply':
                $this->allow('maintenance');$result=$this->maintenance->apply($this->json($p,'request'),$user);break;
            case 'workspaceList':
                $snapshot=$this->catalog->read((string)$p['token'],$user);
                $readState=$this->reading->indexState($snapshot['request']);
                if (($snapshot['read_mode']??'')==='indexed'&&$readState['state']!=='available') {$result=['items'=>[],'total'=>0,'unfiltered_total'=>count($snapshot['keys']),'read_mode'=>'indexed','index'=>$readState];break;}
                $result=$this->catalog->page((string)$p['token'],$user,$this->json($p,'request'));$result['index']=$readState;break;
            case 'workspaceHistory':
            case 'workspaceSave':
            case 'workspaceRestore':
                $catalog=$this->catalog->read((string)$p['token'],$user); $this->catalog->validate($catalog);
                $hash=(string)($p['scope_hash']??''); $target=$catalog['contexts'][$hash]??null;
                if (!$target) { throw new \InvalidArgumentException('Choose an explicit reference Store View for editing.'); }
                if ($op==='workspaceHistory') { $result=$db->fetchAll($db->select()->from($this->storage->table('history'))->where('scope_hash = ?',$hash)->where('key_hash = ?',(string)$p['key_hash'])->order('id DESC')->limit(200)); }
                else {
                    $this->allow('edit');
                    if ($op==='workspaceRestore') {
                        $h=$db->fetchRow($db->select()->from($this->storage->table('history'))->where('scope_hash = ?',$hash)->where('id = ?',(int)$p['history_id']));
                        if (!$h) { throw new \InvalidArgumentException('History not found.'); }
                        $changes=[['phrase'=>$h['phrase'],'value'=>$h['new_value'],'revision'=>(int)$p['revision']]];
                    } else { $changes=$this->json($p,'changes'); }
                    $result=$this->writer->apply(Scope::fromArray($target['scope']),$changes,$user,$op==='workspaceRestore'?'restore':'edit');
                } break;
            case 'displayPreferencesGet':
                $this->allow('view');$result=$this->displayPreferences->get($user);break;
            case 'displayPreferencesSave':
                $this->allow('view');$result=$this->displayPreferences->save($user,$this->json($p,'request'));break;
            case 'displayPreferencesReset':
                $this->allow('view');$result=$this->displayPreferences->reset($user,$this->json($p,'request'));break;
            case 'comparePrepare':
                $this->allow('view');$result=$this->comparison->prepare($this->json($p,'request'),$user);break;
            case 'comparePage':
                $this->allow('view');$result=$this->comparison->page((string)($p['token']??''),$user,$this->json($p,'request'));break;
            case 'compareDetail':
                $this->allow('view');$result=$this->comparison->detail((string)($p['token']??''),$user,
                    (string)($p['key_hash']??''),(string)($p['phrase']??''));break;
            case 'workspaceExportSources':
                $this->allow('export');$result=$this->transfers->exportSources($this->json($p,'request'));break;
            case 'workspaceExportPreview':
                $this->allow('export'); $result=$this->transfers->exportPreview($this->json($p,'request'),$user); break;
            case 'workspaceExport':
                $this->allow('export'); $preview=$this->catalog->read((string)$p['preview_token'],$user);
                if (($preview['type']??'')!=='export-preview') { throw new \InvalidArgumentException('Invalid export preview.'); }
                $result=['job_id'=>$this->jobs->create('export',['v03'=>true,'preview_token'=>(string)$p['preview_token']],$user)]; break;
            case 'workspaceUpload':
                $this->allow('import'); $upload=$this->getRequest()->getFiles('file');
                if (!$upload || (int)$upload['error']!==UPLOAD_ERR_OK || (int)$upload['size']>10*1024*1024 || !is_uploaded_file($upload['tmp_name'])) { throw new \InvalidArgumentException('Upload failed or exceeds 10 MiB.'); }
                $result=$this->transfers->upload(file_get_contents($upload['tmp_name']),$user); break;
            case 'workspaceImportPreview':
                $this->allow('import'); $result=$this->transfers->importPreview($this->json($p,'request'),$user); break;
            case 'workspaceImportPage':
                $this->allow('import'); $result=$this->transfers->importPage($this->json($p,'request'),$user); break;
            case 'workspaceImport':
                $this->allow('import'); $preview=$this->catalog->read((string)$p['preview_token'],$user);
                if (($preview['type']??'')!=='import-preview'||$preview['errors']||!$preview['groups']) { throw new \InvalidArgumentException('Valid dry-run required.'); }
                $result=['job_id'=>$this->jobs->create('import',['v03'=>true,'preview_token'=>(string)$p['preview_token']],$user)]; break;
            case 'cancelJob':
                $job=$this->jobs->owned((int)$p['job_id'],$user); $this->allow($job['kind']==='discover'?'view':$job['kind']);
                $this->jobs->cancel((int)$p['job_id'],$user); $result=['cancelled'=>true]; break;
            case 'list':
                $result=$this->query->page($id,$filters,(int)($p['page']??1),(int)($p['size']??50),(string)($p['sort']??'phrase'),(string)($p['direction']??'ASC')); break;
            case 'save':
                $this->allow('edit'); $c=$this->storage->context($id);
                $changes=json_decode((string)($p['changes']??'[]'),true,32,JSON_THROW_ON_ERROR);
                $result=$this->writer->apply(Scope::fromArray($c),$changes,$user); break;
            case 'history':
                $c=$this->storage->context($id); $key=(string)($p['key_hash']??'');
                $result=$db->fetchAll($db->select()->from($this->storage->table('history'))->where('scope_hash = ?',$c['scope_hash'])->where('key_hash = ?',$key)->order('id DESC')->limit(200)); break;
            case 'restore':
                $this->allow('edit'); $c=$this->storage->context($id);
                $h=$db->fetchRow($db->select()->from($this->storage->table('history'))->where('scope_hash = ?',$c['scope_hash'])->where('id = ?',(int)$p['history_id']));
                if (!$h) { throw new \InvalidArgumentException('History entry not found.'); }
                $result=$this->writer->apply(Scope::fromArray($c),[['phrase'=>$h['phrase'],'value'=>$h['new_value'],'revision'=>(int)$p['revision']]],$user,'restore'); break;
            case 'previewImport':
                $this->allow('import'); $upload=$this->getRequest()->getFiles('file');
                if (!$upload || (int)$upload['error']!==UPLOAD_ERR_OK || (int)$upload['size']>10*1024*1024 || !is_uploaded_file($upload['tmp_name'])) { throw new \InvalidArgumentException('Upload failed or exceeds 10 MiB.'); }
                $h=fopen($upload['tmp_name'],'rb');
                try { $preview=$this->importer->prepare($id,$h,(string)($p['empty_policy']??'skip')); } finally { fclose($h); }
                $job=$this->jobs->create('import',$preview,$user,'preview');
                $result=['job_id'=>$job,'changes'=>array_slice($preview['changes'],0,100),'change_count'=>count($preview['changes']),'total'=>$preview['total'],'skipped_empty'=>$preview['skipped_empty'],'unchanged'=>$preview['unchanged']]; break;
            case 'applyImport':
                $this->allow('import'); $this->jobs->queueImport((int)$p['job_id'],$user); $result=['queued'=>true]; break;
            case 'exportPreview':
            case 'export':
                $this->allow('export'); $c=$this->storage->context($id); $mode=(string)($p['mode']??'filtered');
                $ids=json_decode((string)($p['ids']??'[]'),true,32,JSON_THROW_ON_ERROR);
                if (!in_array($mode,['all','filtered','selected'],true) || !is_array($ids) || ($mode==='selected'&&!$ids)) { throw new \InvalidArgumentException('Invalid export selection.'); }
                $payload=['context_id'=>$id,'generation'=>$c['generation'],'mode'=>$mode,'filters'=>$mode==='all'?[]:$filters,'ids'=>$mode==='selected'?$ids:[],'format'=>(string)($p['format']??'standard')];
                if (!in_array($payload['format'],['standard','enriched'],true)) { throw new \InvalidArgumentException('Invalid export format.'); }
                $result=['count'=>$this->query->count($id,$payload['filters'],$payload['ids']),'scope'=>Scope::fromArray($c)->toArray(),'generation'=>$c['generation']];
                if ($op==='export') {
                    if (($p['generation']??'')!==$c['generation']) { throw new \DomainException('Index changed. Preview again.'); }
                    $result['job_id']=$this->jobs->create('export',$payload,$user);
                } break;
            case 'index':
                $this->allow('index'); $scope=json_decode((string)$p['scope'],true,32,JSON_THROW_ON_ERROR);
                $validated=Scope::fromArray($scope);
                $result=['job_id'=>$this->jobs->create('index',['scope'=>$validated->toArray(),'controller_module'=>trim((string)($p['controller_module']??''))],$user)]; break;
            case 'jobs':
                $rows=$db->fetchAll($db->select()->from($this->storage->table('job'),['id','kind','state','result','created_at','updated_at'])->where('user_id = ?',$user)->order('id DESC')->limit(30));
                $rows=array_values(array_filter($rows, fn($r)=>$this->_authorization->isAllowed('Del001_TranslationManager::'.($r['kind']==='discover'?'view':($r['kind']==='index'?'index':($r['kind']==='import'?'import':'export'))))));
                foreach ($rows as &$row) {
                    $row['result']=json_decode($row['result']??'{}',true);
                } unset($row); $result=$rows; break;
            default: throw new \InvalidArgumentException('Unknown operation.');
            }
            return $response->setData(['ok'=>true,'data'=>$result]);
        } catch (\UnexpectedValueException $e) { return $response->setHttpResponseCode(403)->setData(['ok'=>false,'error'=>$e->getMessage()]); }
        catch (\Del001\TranslationManager\Model\Workspace\CapacityException $e) { return $response->setHttpResponseCode($e->reason==='snapshot_size'?413:409)->setData(['ok'=>false,'error_code'=>'TEMPORARY_STORAGE_FULL','retryable'=>$e->reason!=='snapshot_size','error'=>$e->getMessage()]); }
        catch (\DomainException $e) { return $response->setHttpResponseCode(409)->setData(['ok'=>false,'error'=>$e->getMessage()]); }
        catch (\InvalidArgumentException|\JsonException $e) { return $response->setHttpResponseCode(400)->setData(['ok'=>false,'error'=>$e->getMessage()]); }
        catch (\Throwable $e) { $this->logger->error('Del001 admin API error',['exception'=>$e]); return $response->setHttpResponseCode(500)->setData(['ok'=>false,'error'=>'Operation failed. Consult Magento exception logs.']); }
    }
}
