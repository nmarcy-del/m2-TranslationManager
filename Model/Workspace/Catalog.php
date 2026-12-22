<?php
declare(strict_types=1);
namespace Del001\TranslationManager\Model\Workspace;
use Del001\TranslationManager\Model\{WebsiteScope,Scope,Indexer};
use Del001\TranslationManager\Model\ResourceModel\Storage;
use Del001\TranslationManager\Model\Inventory\SharedFiles;
class Catalog
{
    public function __construct(private Storage $storage, private WebsiteScope $resolver, private Indexer $indexer, private Indexing $indexing,
        private \Magento\Framework\App\Filesystem\DirectoryList $dirs, private SnapshotLifecycle $snapshots) {}
    public function directory(): string
    {
        $p=$this->dirs->getPath('var').'/del001_translation_manager/workspaces';
        if (!is_dir($p)&&!mkdir($p,0700,true)&&!is_dir($p)) { throw new \RuntimeException('Cannot create workspace directory.'); }
        return $p;
    }
    public function path(string $token): string
    {
        if (!preg_match('/^[a-f0-9]{32}$/D',$token)) { throw new \InvalidArgumentException('Invalid workspace token.'); }
        return $this->directory().'/'.$token.'.json';
    }
    public function put(array $data, int $user): string
    {
        return $this->snapshots->put($this->directory(),$data,$user);
    }
    public function read(string $token, int $user): array
    {
        return $this->snapshots->read($this->directory(),$token,$user);
    }
    public function snapshotInventory(): array {return $this->snapshots->inventory($this->directory());}
    public function snapshotTargets(string $action,string $scope): array {return $this->snapshots->targets($this->directory(),$action,$scope);}
    public function deleteSnapshot(string $name,array $signature): bool {return $this->snapshots->delete($this->directory(),$name,$signature);}
    public function prepare(array $p, int $user, callable $progress): array
    {
        $meta=$this->resolver->resolve($p); $mode=$p['mode']??'indexed';
        if (!in_array($mode,['indexed','direct','index'],true)) { throw new \InvalidArgumentException('Unknown catalogue mode.'); }
        $controller=trim((string)($p['controller_module']??''));
        $forced=$p['forced_locales']??[];
        if (!is_array($forced)||count($forced)>8) { throw new \InvalidArgumentException('At most 8 additional locales.'); }
        $scopes=[];
        foreach ($meta['contexts'] as $context) {
            foreach (array_unique(array_merge([$context['scope']['locale']],$forced)) as $locale) {
                $a=$context['scope']; $a['locale']=$locale; $scope=Scope::fromArray($a);
                $scopes[$scope->hash()]=['scope'=>$a,'store_code'=>$context['store_code'],'chain'=>$context['chain']];
            }
        }
        $data=['type'=>'catalog','meta'=>$meta,'request'=>$p,'controller_module'=>$controller,'contexts'=>[],'sources'=>[],'keys'=>[],'mode'=>$mode];
        SharedFiles::reset(); $started=microtime(true); $count=0; $db=$this->storage->db();
        try {
            foreach ($scopes as $hash=>$context) {
                $progress($count,count($scopes),'Résolution '.$context['store_code'].' / '.$context['scope']['locale']);
                if (microtime(true)-$started>300) { throw new \RuntimeException('Preparation exceeded 300 seconds. Narrow the scope.'); }
                $scope=Scope::fromArray($context['scope']);
                if ($mode==='index') { $this->indexing->execute($scope,$controller,(string)($p['index_module']??'')); }
                $indexed=$mode!=='direct'?$db->fetchRow($db->select()->from($this->storage->table('context'))->where('scope_hash = ?',$hash)->where('controller_module = ?',$controller)->where('index_module = ?',(string)($p['index_module']??''))->where('generation <> ?','')):false;
                if ($indexed) {
                    $rows=$db->fetchAll($db->select()->from($this->storage->table('entry'))->where('context_id = ?',$indexed['id'])->where('generation = ?',$indexed['generation']));
                    $context['index_id']=(int)$indexed['id']; $context['generation']=$indexed['generation'];
                } else {
                    // Missing forced locale is resolved with the SAME collector; never represented as false missing cells.
                    if ($mode==='indexed'&&!in_array($scope->locale,$forced,true)) { throw new \InvalidArgumentException('Context not indexed: '.$context['store_code'].' / '.$scope->locale.'. Choose consultation directe.'); }
                    $rows=$this->indexer->execute($scope,$controller,true)['rows']; $context['temporary']=true;
                }
                $context['rows']=[];
                foreach ($rows as $row) {
                    $module=(string)($p['index_module']??'');
                    if ($module!==''&&!array_filter(json_decode($row['sources'],true,512,JSON_THROW_ON_ERROR),static fn($s)=>$s['module']===$module)) { continue; }
                    $sources=json_decode($row['sources'],true,512,JSON_THROW_ON_ERROR); $refs=[];
                    foreach ($sources as $source) {
                        $order=$source['order']??null; $effective=$source['effective']??false;
                        unset($source['order'],$source['effective']);
                        $sid=hash('sha256',$scope->locale."\0".json_encode($source,JSON_THROW_ON_ERROR));
                        $data['sources'][$sid]=$source; $refs[]=['id'=>$sid,'order'=>$order,'effective'=>$effective];
                    }
                    $row['sources']=$refs; unset($row['id'],$row['context_id'],$row['generation'],$row['created_at']);
                    $context['rows'][$row['key_hash']]=$row; $data['keys'][$row['key_hash']]=$row['phrase'];
                }
                $data['contexts'][$hash]=$context; $count++;
            }
            $data['metrics']=['source_records'=>count($data['sources']),'shared_loads'=>SharedFiles::$reads,'seconds'=>round(microtime(true)-$started,3)];
            $actualModes=array_unique(array_map(static fn($c)=>isset($c['index_id'])?'indexed':'direct',$data['contexts']));
            $data['read_mode']=count($actualModes)===1?reset($actualModes):'mixed';
            $token=$this->put($data,$user); $progress($count,$count,'Catalogue prêt');
            return ['token'=>$token,'count'=>count($data['keys']),'meta'=>$meta,'metrics'=>$data['metrics'],'expires_in'=>3600,'read_mode'=>$data['read_mode'],'generations'=>array_map(static fn($c)=>$c['generation']??null,$data['contexts'])];
        } finally { SharedFiles::reset(); }
    }
    public function validate(array $data): void
    {
        if (($data['type']??'')!=='catalog') { throw new \InvalidArgumentException('Not a catalogue.'); }
        $now=$this->resolver->resolve($data['request']);
        if ($now['contexts']!==$data['meta']['contexts']) { throw new \DomainException('Store locales or themes changed. Prepare the catalogue again.'); }
        $db=$this->storage->db();
        foreach ($data['contexts'] as $context) {
            if (isset($context['index_id'])) {
                $generation=$db->fetchOne($db->select()->from($this->storage->table('context'),'generation')->where('id = ?',$context['index_id']));
                if ($generation!==$context['generation']) { throw new \DomainException('Index changed. Refresh and preview again.'); }
                $key=Reading::stampKey(Scope::fromArray($context['scope'])->hash(),$data['controller_module'],(string)($data['request']['index_module']??''));
                $stamp=dirname($this->directory()).'/index_metadata/'.$key.'.json';
                if(is_file($stamp)){$fingerprint=json_decode(file_get_contents($stamp),true,512,JSON_THROW_ON_ERROR);if(($fingerprint['generation']??'')===$generation&&!Reading::filesUnchanged($fingerprint['files'])){throw new \DomainException('Index obsolète : les sources ont changé. Réindexer avant de consulter, importer ou exporter ces données indexées.');}}

            }
        }
    }
    public function overrides(array $data): array
    {
        $db=$this->storage->db(); $out=[];
        foreach ($data['contexts'] as $hash=>$c) {
            $out[$hash]=[];
            foreach ($db->fetchAll($db->select()->from($this->storage->table('override'))->where('scope_hash = ?',$hash)) as $r) { $out[$hash][$r['key_hash']]=$r; }
        }
        return $out;
    }
    public function sources(array $data, array $row): array
    {
        return array_map(static fn($r)=>$data['sources'][$r['id']]+['order'=>$r['order'],'effective'=>$r['effective']],$row['sources']);
    }
    public function value(array $data, string $key, string $locale, string $policy, int $reference, array $overrides): array
    {
        $contexts=array_filter($data['contexts'],static fn($c)=>$c['scope']['locale']===$locale);
        $variants=[]; $rows=[];
        foreach ($contexts as $hash=>$c) {
            $r=$c['rows'][$key]??null; $o=$overrides[$hash][$key]??null;
            $active=$o&&!(int)$o['is_deleted'];
            $value=$active?$o['value']:($r?($r['kind']==='js'?(($r['js_deployed']??0)?$r['native_js_value']:$r['native_value']):$r['native_value']):null);
            // Identity mappings are real definitions even though Magento removes them from _data.
            if ($value===null && $r && $r['has_definition']) { $value=$r['phrase']; }
            $variants[]=['store_id'=>$c['scope']['store_id'],'store_code'=>$c['store_code'],'theme_id'=>$c['scope']['theme_id'],
                'value'=>$value,'native_php'=>$r['native_value']??null,'native_js'=>$r['native_js_value']??null,'js_available'=>(bool)($r['js_deployed']??false),'scope_hash'=>$hash,'revision'=>(int)($o['revision']??0),'overridden'=>(bool)$active];
            if ($r) { $rows[$hash]=$r; }
        }
        $unique=array_unique(array_map(static fn($v)=>json_encode($v['value']),$variants));
        $divergent=count($unique)>1; $chosen=null; $target=null;
        if ($reference || $data['meta']['store_id'] || $data['meta']['area']==='adminhtml') {
            $ref=$reference?:($data['meta']['area']==='adminhtml'?0:$data['meta']['store_id']);
            foreach ($variants as $v) { if ($v['store_id']===$ref) { $chosen=$v['value']; $target=$v; break; } }
            if (!$target) { throw new \InvalidArgumentException('Reference Store View is outside the prepared locale context.'); }
        } elseif ($policy==='common') {
            // Replay only native module/pack/theme records whose path is present in EVERY locale context.
            // DB, deployed JS and module overrides remain context-specific and are never pooled.
            $pathSets=[];
            foreach ($contexts as $hash=>$c) {
                $paths=[];
                foreach ($rows[$hash]['sources']??[] as $ref) { $s=$data['sources'][$ref['id']]; if (in_array($s['stage']??'',['module','package','theme'],true)) { $paths[$s['path']]=true; } }
                $pathSets[]=$paths;
            }
            $common=$pathSets?array_shift($pathSets):[];
            foreach ($pathSets as $paths) { $common=array_intersect_key($common,$paths); }
            $first=$rows?reset($rows):null;
            if ($first) { foreach ($this->sources($data,$first) as $s) {
                if (isset($common[$s['path']])&&in_array($s['stage']??'',['module','package','theme'],true)&&$s['value']!==null) { $chosen=$s['value']; }
            } }
        } elseif (!$divergent) { $chosen=$variants[0]['value']??null; }
        return ['value'=>$chosen,'missing'=>$chosen===null,'divergent'=>$divergent,'variants'=>$variants,'target'=>$target,
            'decision_required'=>$divergent&&$policy!=='common'&&!$target];
    }
    public function entries(array $data, array $p, array $overrides): array
    {
        $locale=(string)($p['locale']??$data['meta']['locales'][0]); $policy=(string)($p['policy']??''); $reference=(int)($p['reference']??0);
        $filters=$p['filters']??[]; $out=[];
        foreach ($filters as $v) { if (!is_string($v)||strlen($v)>4000) { throw new \InvalidArgumentException('Invalid filters.'); } }
        // A forced export locale must not add false missing entries to the displayed locale.
        // Only an explicit all/selected export may request the multilingual union.
        $keys=[];
        foreach ($data['contexts'] as $hash=>$context) {
            if (empty($p['include_other_locales']) && ($context['scope']['locale']!==$locale || ($reference && $context['scope']['store_id']!==$reference))) { continue; }
            foreach ($context['rows'] as $key=>$row) { $keys[$key]=$row['phrase']; }
            foreach ($overrides[$hash]??[] as $key=>$item) {
                if (!(int)$item['is_deleted'] && (empty($data['request']['index_module']) || isset($context['rows'][$key]))) { $keys[$key]=$item['phrase']; }
            }
        }
        foreach ($keys as $key=>$phrase) {
            $value=$this->value($data,$key,$locale,$policy,$reference,$overrides); $sources=[]; $kinds=[]; $conflict=false;
            foreach ($data['contexts'] as $hash=>$context) {
                if ($context['scope']['locale']!==$locale || ($reference&&$context['scope']['store_id']!==$reference)) { continue; }
                if (isset($context['rows'][$key])) {
                    $r=$context['rows'][$key]; $kinds[$r['kind']]=true; $conflict=$conflict||(bool)$r['conflict'];
                    foreach ($this->sources($data,$r) as $s) { $sources[hash('sha256',json_encode($s))]=$s; }
                }
            }
            $target=$value['target']; $active=$target?$target['overridden']:false;
            $kind=count($kinds)===1?array_key_first($kinds):'mixed';
            $status=$active?'overridden':($value['missing']?'missing':($value['value']===$phrase?'identical':($value['value']===''?'empty':'available')));
            if (!empty($filters['q']) && !str_contains(mb_strtolower($phrase.' '.($value['value']??'')),mb_strtolower($filters['q']))) { continue; }
            if (!empty($filters['status']) && ($filters['status']==='conflict'?!$conflict:($filters['status']==='divergent'?!$value['divergent']:$status!==$filters['status']))) { continue; }
            if (!empty($filters['kind']) && $kind!==$filters['kind'] && $kind!=='mixed') { continue; }
            $viewContext=reset($data['contexts']);
            $activeTheme=$viewContext['chain'][0]['code']??'';
            $parentCodes=array_column(array_slice($viewContext['chain']??[],1),'code');
            $parentRoots=array_filter(array_column(array_slice($viewContext['chain']??[],1),'source_root'));
            $activeRoot=$viewContext['chain'][0]['source_root']??'';
            $fileSources=array_values(array_filter($sources,static function($source) use($filters,$activeTheme,$parentCodes,$parentRoots,$activeRoot) {
                $path=(string)$source['path'];$origin=$filters['origin']??'';
                if (!empty($filters['path'])&&!str_contains(mb_strtolower($path),mb_strtolower($filters['path']))) { return false; }
                if (!empty($filters['theme'])&&!str_contains(mb_strtolower($path),mb_strtolower($filters['theme']))) { return false; }
                if ($origin==='parent') { return $source['category']==='theme'&&((bool)array_filter($parentCodes,static fn($code)=>str_contains($path,$code))||(bool)array_filter($parentRoots,static fn($root)=>str_starts_with($path,$root.'/'))); }
                if ($origin==='child') { return $source['category']==='theme'&&(str_contains($path,$activeTheme)||($activeRoot!==''&&str_starts_with($path,$activeRoot.'/'))); }
                return !$origin||$origin==='manager'||$source['category']===$origin;
            }));
            if ((!empty($filters['path'])||!empty($filters['theme'])||!empty($filters['origin']))&&!$fileSources&&($filters['origin']??'')!=='manager') { continue; }
            if (($filters['origin']??'')==='manager'&&!$active) { continue; }
            $provenance=array_filter($filters,static fn($v,$k)=>in_array($k,['category','module','package'],true)&&$v!=='',ARRAY_FILTER_USE_BOTH);
            if ($provenance && !array_filter($fileSources,static function($s) use($provenance) {foreach($provenance as $k=>$v){if(($s[$k]??'')!==$v)return false;}return true;})) { continue; }
            $out[]=['key_hash'=>$key,'phrase'=>$phrase,'effective'=>$value['value'],'kind'=>$kind,'status'=>$status,'sources'=>array_values($sources),
                'primary_source'=>$active?'Surcharge de la Store View':$this->primarySource(array_values($sources),$viewContext['chain']??[]),'conflict'=>$conflict,'resolution'=>$value,'revision'=>$target['revision']??null,'scope_hash'=>$target['scope_hash']??null];
        }
        return $out;
    }
    private function primarySource(array $sources,array $chain): string
    {
        $definitions=array_values(array_filter($sources,static fn($s)=>($s['stage']??'')!=='usage'&&($s['value']??null)!==null));
        $winners=array_values(array_filter($definitions,static fn($s)=>!empty($s['effective'])));$s=$winners?end($winners):($definitions?end($definitions):null);
        if (!$s) { return 'Usage sans définition'; }
        if ($s['category']==='database') { return 'DB'; }
        if ($s['category']==='theme') { foreach($chain as $t) { if (!empty($t['source_root'])&&str_starts_with($s['path'],$t['source_root'].'/')) { return $t['code']; } } }
        if ($s['category']==='theme'&&preg_match('~(?:frontend|adminhtml)/([^/]+/[^/]+)/~',$s['path'],$m)) { return $m[1]; }
        return $s['module']?:($s['package']?:($s['category']==='theme'?'Thème (voir chemin)':$s['category']));
    }
    /** One ordering contract for the visible grid and filtered exports. */
    public function sortEntries(array $rows,array $p): array
    {
        $sort=in_array($p['sort']??'',['phrase','effective','kind'],true)?$p['sort']:'phrase';
        $direction=($p['direction']??'ASC')==='DESC'?-1:1;
        usort($rows,static fn($a,$b)=>$direction*(strcmp((string)$a[$sort],(string)$b[$sort])?:strcmp($a['key_hash'],$b['key_hash'])));
        return $rows;
    }
    public function page(string $token, int $user, array $p): array
    {
        $data=$this->read($token,$user); $this->validate($data); $rows=$this->entries($data,$p,$this->overrides($data));
        $rows=$this->sortEntries($rows,$p);
        $size=max(1,min(200,(int)($p['size']??50))); $page=max(1,(int)($p['page']??1));
        return ['items'=>array_slice($rows,($page-1)*$size,$size),'total'=>count($rows),'unfiltered_total'=>count($this->entries($data,array_replace($p,['filters'=>[]]),$this->overrides($data))),'read_mode'=>$data['read_mode']??$data['mode'],'context'=>$data['meta'],'page'=>$page,'size'=>$size];
    }
    public function cleanup(): array
    {
        return $this->snapshots->cleanup($this->directory());
    }
}
