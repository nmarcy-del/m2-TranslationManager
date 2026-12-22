<?php
declare(strict_types=1);
namespace Del001\TranslationManager\Model;
use Del001\TranslationManager\Model\Inventory\AuditTranslatorFactory;
use Del001\TranslationManager\Model\Inventory\PackSources;
use Del001\TranslationManager\Model\Inventory\Scanner;
use Del001\TranslationManager\Model\ResourceModel\Storage;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Module\ModuleListInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Design\Theme\ThemeProviderInterface;
use Magento\Store\Model\App\Emulation;
use Magento\Framework\Lock\LockManagerInterface;
class Indexer
{
    public function __construct(private Storage $storage, private AuditTranslatorFactory $factory, private PackSources $packs,
        private Scanner $scanner, private ComponentRegistrar $registrar, private ModuleListInterface $modules,
        private RequestInterface $request, private DesignInterface $design, private ThemeProviderInterface $themes,
        private \Magento\Framework\App\Config $appConfig, private \Magento\Store\Model\StoreManagerInterface $stores,
        private Emulation $emulation, private \Magento\Framework\App\State $state, private LockManagerInterface $locks) {}
    public function execute(Scope $scope, string $controllerModule='', bool $temporary=false): array
    {
        // Empty controller = global inventory. Magento loads all enabled module CSVs;
        // a concrete controller is only needed for context-specific precedence.
        $controllerModule=trim($controllerModule);
        if ($controllerModule!=='' && !in_array($controllerModule,$this->modules->getNames(),true)) { throw new \InvalidArgumentException('Controller module must be enabled.'); }
        $theme=$this->themes->getThemeById($scope->themeId);
        if (!$theme->getId() || $theme->getArea()!==$scope->area) { throw new \InvalidArgumentException('Theme does not match area.'); }
        $lock='del001_tm_index_'.$scope->hash().'_'.$controllerModule;
        if (!$this->locks->lock($lock,0)) { throw new \RuntimeException('Index already running for this context.'); }
        $db=$this->storage->db(); $table=$this->storage->table('context');
        $c=$scope->toArray()+['scope_hash'=>$scope->hash(),'controller_module'=>$controllerModule,'generation'=>'','state'=>'indexing','error'=>null];
        if (!$temporary) { $db->insertOnDuplicate($table,$c,['state','error']); }
        $id=$temporary?0:(int)$db->fetchOne($db->select()->from($table,'id')->where('scope_hash = ?',$scope->hash())->where('controller_module = ?',$controllerModule));
        $generation=bin2hex(random_bytes(16));
        try {
            return $this->state->emulateAreaCode($scope->area,function() use ($scope,$controllerModule,$theme,$db,$table,$id,$generation,$temporary) {
                $this->emulation->startEnvironmentEmulation($scope->storeId,$scope->area,true);
                $oldTheme=$this->design->getDesignTheme();
                $oldModule=$this->request->getControllerModule();
                try {
                    $this->design->setDesignTheme($theme,$scope->area);
                    $this->request->setControllerModule($controllerModule);
                    $roots=[]; $scan=[];
                    $registered=$this->registrar->getPaths(ComponentRegistrar::MODULE);
                    foreach ($this->modules->getNames() as $name) {
                        if (!isset($registered[$name])) { continue; } $roots[$name]=$registered[$name];
                        $scan[]=['root'=>$roots[$name],'module'=>$name,'category'=>str_starts_with($name,'Magento_')?'core':'third_party'];
                    }
                    $themePaths=$this->registrar->getPaths(ComponentRegistrar::THEME);
                    for ($t=$theme;$t && $t->getId();$t=$t->getParentTheme()) {
                        $key=$scope->area.'/'.$t->getCode();
                        if (isset($themePaths[$key])) { $scan[]=['root'=>$themePaths[$key],'category'=>'theme']; }
                    }
                    $translator=$this->factory->create();
                    $database=[];
                    $deployed=$this->appConfig->get(\Magento\Translation\App\Config\Type\Translation::CONFIG_TYPE,$scope->locale.'/'.$this->stores->getStore($scope->storeId)->getCode(),[]);
                    foreach ($deployed as $key=>$value) { $database[]=['phrase'=>(string)$key,'value'=>htmlspecialchars_decode((string)$value),'path'=>'app/etc/i18n deployed config','line'=>null,'category'=>'database','module'=>'','package'=>'','kind'=>'mixed']; }
                    foreach ($db->fetchAll($db->select()->from($this->storage->coreTable('translation'))->where('store_id IN (?)',[0,$scope->storeId])->where('locale = ?',$scope->locale)->order('store_id ASC')) as $r) {
                        $database[]=['phrase'=>$r['string'],'value'=>htmlspecialchars_decode(htmlspecialchars_decode($r['translate'])),'path'=>'database:translation/key_id='.$r['key_id'].'/store_id='.$r['store_id'],'line'=>null,'category'=>'database','module'=>'','package'=>'','kind'=>'mixed'];
                    }
                    $translator->prepare($roots,$this->packs->records($scope->locale),$database);
                    $translator->setLocale($scope->locale)->loadData($scope->area,true);
                    $native=$translator->nativeData(); $entries=[]; $occurrences=[];
                    $jsPath=BP.'/pub/static/'.$scope->area.'/'.$theme->getCode().'/'.$scope->locale.'/js-translation.json';
                    $jsAvailable=is_file($jsPath);
                    $js=$jsAvailable?json_decode(file_get_contents($jsPath),true,512,JSON_THROW_ON_ERROR):[];
                    if (!is_array($js)) { throw new \RuntimeException('Invalid deployed JS dictionary.'); }
                    $records=$translator->records();
                    foreach ($this->scanner->files($scan) as $r) { $records[]=$r; }
                    foreach ($js as $key=>$value) {
                        $records[]=['phrase'=>(string)$key,'value'=>(string)$value,'path'=>$jsPath,'line'=>null,'category'=>'deployed_js','module'=>'','package'=>'','kind'=>'js','stage'=>'js-deployed'];
                    }
                    foreach ($db->fetchAll($db->select()->from($this->storage->table('override'))->where('scope_hash = ?',$scope->hash())) as $r) {
                        $records[]=['phrase'=>$r['phrase'],'value'=>null,'path'=>'Translation Manager persistent store','line'=>null,'category'=>'manager','module'=>'','package'=>'','kind'=>'mixed','stage'=>'override-key'];
                    }
                    foreach ($records as $r) {
                        $phrase=(string)$r['phrase']; if ($phrase==='') { continue; }
                        $hash=hash('sha256',$phrase);
                        if (!isset($entries[$hash])) { $entries[$hash]=['phrase'=>$phrase,'sources'=>[],'kinds'=>[],'values'=>[],'definition'=>false]; }
                        $e=&$entries[$hash];
                        $r['path']=str_replace(BP.'/','',(string)$r['path']);
                        $e['sources'][]=$r;
                        if (in_array($r['stage'],['usage','js-deployed'],true)) { $e['kinds'][$r['kind']]=true; }
                        if ($r['stage']==='js-deployed') { $e['definition']=true; $e['values'][(string)$r['value']]=true; }
                        elseif (!in_array($r['stage'],['override-key','usage'],true)) { $e['definition']=true; $e['values'][(string)$r['value']]=true; }
                        $occurrences[]=['context_id'=>$id,'generation'=>$generation,'key_hash'=>$hash,'module'=>$r['module'],'category'=>$r['category'],'package'=>$r['package'],'path'=>$r['path'],'kind'=>$r['kind']];
                        unset($e);
                    }
                    $rows=[];
                    foreach ($entries as $hash=>$e) {
                        $kind=count($e['kinds'])===1?array_key_first($e['kinds']):'mixed';
                        $rows[]=['context_id'=>$id,'generation'=>$generation,'key_hash'=>$hash,'phrase'=>$e['phrase'],'native_value'=>$native[$e['phrase']]??null,'native_js_value'=>$js[$e['phrase']]??null,'js_deployed'=>$jsAvailable?1:0,
                            'kind'=>$kind,'has_definition'=>$e['definition']?1:0,'conflict'=>count($e['values'])>1?1:0,'sources'=>json_encode($e['sources'],JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE)];
                    }
                    if ($temporary) { return ['scope'=>$scope->toArray(),'controller_module'=>$controllerModule,'rows'=>$rows]; }
                    foreach (array_chunk($rows,300) as $batch) { $db->insertMultiple($this->storage->table('entry'),$batch); }
                    foreach (array_chunk($occurrences,500) as $batch) { $db->insertMultiple($this->storage->table('occurrence'),$batch); }
                    $db->update($table,['generation'=>$generation,'state'=>'ready','error'=>null,'indexed_at'=>gmdate('Y-m-d H:i:s')],['id = ?'=>$id]);
                    // Old generations kept for 24h so a running streaming export is not truncated by an index switch.
                    return ['context_id'=>$id,'entries'=>count($rows),'occurrences'=>count($occurrences),'generation'=>$generation];
                } finally {
                    $this->request->setControllerModule($oldModule);
                    $this->design->setDesignTheme($oldTheme,$scope->area);
                    $this->emulation->stopEnvironmentEmulation();
                }
            });
        } catch (\Throwable $e) {
            if (!$temporary) {
            $db->delete($this->storage->table('entry'),['context_id = ?'=>$id,'generation = ?'=>$generation]);
            $db->delete($this->storage->table('occurrence'),['context_id = ?'=>$id,'generation = ?'=>$generation]);
            $db->update($table,['state'=>'error','error'=>substr($e->getMessage(),0,60000)],['id = ?'=>$id]);
            }
            throw $e;
        } finally { $this->locks->unlock($lock); }
    }
}
