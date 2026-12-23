<?php
declare(strict_types=1);
namespace Del001\TranslationManager\Model\Workspace;
use Del001\TranslationManager\Model\{WebsiteScope,Scope,CsvCodec};
/** Export orchestration only. Native values still come exclusively from Catalog::value(). */
class ExportColumns
{
    public function __construct(private Catalog $catalog,private Reading $reading,private WebsiteScope $websites) {}
    public function sources(array $p=[]): array
    {
        $out=[];$area=(string)($p['area']??'frontend');
        foreach($this->websites->websites() as $website){
            if($area==='adminhtml'&&(int)($p['website_id']??0)!==$website['id']){continue;}
            foreach($website['views'] as $view){
                $meta=$this->websites->resolve(['website_id'=>$website['id'],'store_id'=>$view['id'],'area'=>$area]);$c=$meta['contexts'][0];
                $out[]=['website_id'=>$website['id'],'website'=>$website['name'],'store_view_id'=>$c['scope']['store_id'],'store_code'=>$c['store_code'],
                    'store_name'=>$view['name']??$view['code'],'locale'=>$c['scope']['locale'],'theme_id'=>$c['scope']['theme_id'],'theme'=>$c['chain'][0]['code']??'', 'area'=>$area];
                if($area==='adminhtml'){break;}
            }
        }
        return ['sources'=>$out,'max_columns'=>12];
    }
    private function digest(array $data): string
    {
        return $this->digestMap($this->catalog->overrides($data));
    }
    private function digestMap(array $a): string
    {
        ksort($a);foreach($a as &$r){ksort($r);}unset($r);return hash('sha256',json_encode($a,JSON_THROW_ON_ERROR));
    }
    private function view(array $data,string $hash): array
    {
        if(!isset($data['contexts'][$hash])){throw new \DomainException('Source context missing from the catalogue. Prepare the columns again.');}
        $data['contexts']=[$hash=>$data['contexts'][$hash]];$scope=$data['contexts'][$hash]['scope'];
        $data['meta']['store_id']=$scope['store_id'];$data['meta']['locales']=[$scope['locale']];return $data;
    }
    private function origin(array $data,array $origin): void
    {
        foreach(['website_id','store_id','area'] as $key){if(!array_key_exists($key,$origin)||(string)$origin[$key]!== (string)$data['meta'][$key]){throw new \DomainException('The catalogue belongs to a previous Website and Store View selection. Read the current scope again.');}}
        foreach(['controller_module','index_module']as $key){if(trim((string)($origin[$key]??''))!==trim((string)($data['request'][$key]??''))){throw new \DomainException('The context options have changed. Read the current scope again.');}}
    }
    public function preview(array $p,int $user): array
    {
        $started=microtime(true);$anchorToken=(string)($p['token']??'');$anchor=$this->catalog->read($anchorToken,$user);$this->catalog->validate($anchor);if(!is_array($p['origin']??null)){throw new \InvalidArgumentException('An explicit grid context is required.');}$this->origin($anchor,$p['origin']);$anchorOverrides=$this->catalog->overrides($anchor);$anchorDigest=$this->digestMap($anchorOverrides);
        $columns=$p['columns']??null;
        if(!is_array($columns)||!array_is_list($columns)||!$columns||count($columns)>12){throw new \InvalidArgumentException('Choose 1 to 12 columns with their locale and source Store View.');}
        $format=(string)($p['format']??'matrix');$mode=(string)($p['mode']??'all');
        if(!in_array($format,['matrix','standard','enriched'],true)||!in_array($mode,['all','filtered','selected'],true)){throw new \InvalidArgumentException('Invalid export format or selection.');}
        if($format!=='matrix'&&count($columns)!==1){throw new \InvalidArgumentException('The standard and enriched Magento CSV need exactly one source column. Use the multilingual table for several columns.');}
        $available=$this->sources(['area'=>$anchor['meta']['area'],'website_id'=>$anchor['meta']['website_id']])['sources'];
        $cache=[$anchorToken=>$anchor];$cached=$p['prepared_contexts']??[];
        if(!is_array($cached)||count($cached)>24){throw new \InvalidArgumentException('Invalid list of prepared catalogues.');}
        foreach($cached as $token){
            if(!is_string($token)){throw new \InvalidArgumentException('Invalid prepared token.');}if(isset($cache[$token])){continue;}
            try{$candidate=$this->catalog->read($token,$user);$this->catalog->validate($candidate);$cache[$token]=$candidate;}
            catch(\InvalidArgumentException|\DomainException $e){/* Advisory reuse cache only. Never reuse an expired, foreign or obsolete context. */}
        }
        $bindings=[];$metadata=[];$seen=[];$union=[];$prepared=[];
        foreach($columns as $i=>$column){
            if(!is_array($column)||!is_int($column['store_view_id']??null)||!is_string($column['locale']??null)){throw new \InvalidArgumentException('Each column needs an explicit locale and store_view_id.');}
            $source=null;
            foreach($available as $candidate){if($candidate['store_view_id']===$column['store_view_id']&&(!isset($column['website_id'])||$candidate['website_id']===(int)$column['website_id'])){$source=$candidate;break;}}
            if(!$source){throw new \InvalidArgumentException('Source Store View not found in the selected area.');}
            $locale=$column['locale'];$forced=$locale!==$source['locale'];
            if($forced&&(($column['force_locale']??false)!==true||($column['force_confirmed']??false)!==true)){throw new \InvalidArgumentException('This locale is not the configured one. Confirm the forced language for this Store View.');}
            $scope=new Scope($source['store_view_id'],$locale,$source['theme_id'],$source['area']);$hash=$scope->hash();
            if(isset($seen[$hash])){throw new \InvalidArgumentException('The same locale and Store View are already present. Choose another source.');}$seen[$hash]=true;
            $request=['website_id'=>$source['website_id'],'store_id'=>$source['area']==='adminhtml'?($anchor['meta']['store_id']?:$anchor['meta']['views'][0]['id']):$source['store_view_id'],'area'=>$source['area'],'forced_locales'=>$forced?[$locale]:[],
                'controller_module'=>$anchor['request']['controller_module']??'','index_module'=>$anchor['request']['index_module']??''];
            $token=null;$data=null;$preparation='reused';
            foreach($cache as $candidateToken=>$candidate){
                if(isset($candidate['contexts'][$hash])&&(int)$candidate['meta']['website_id']===$source['website_id']&&
                    trim((string)($candidate['request']['controller_module']??''))===trim((string)$request['controller_module'])&&
                    (string)($candidate['request']['index_module']??'')===(string)$request['index_module']){$token=$candidateToken;$data=$candidate;break;}
            }
            if($token===null){
                if(microtime(true)-$started>35){throw new \DomainException('Preparing the columns takes too long. Use fewer columns or create an index, then try again. No background job was started.');}
                $preferIndex=!$forced&&($anchor['read_mode']??'direct')!=='direct';
                $result=$this->reading->open($request+['mode'=>$preferIndex?'indexed':'direct'],$user);
                if(empty($result['token'])){$result=$this->reading->open($request+['mode'=>'direct'],$user);}
                $token=$result['token'];$data=$this->catalog->read($token,$user);$this->catalog->validate($data);$cache[$token]=$data;$preparation='prepared';
            }
            $view=$this->view($data,$hash);$overrides=$this->catalog->overrides($view);
            $entries=$this->catalog->entries($view,['locale'=>$locale,'reference'=>$source['store_view_id']],$overrides);
            foreach($entries as $entry){$union[$entry['key_hash']]??=$entry;}
            $prepared[]=['view'=>$view,'overrides'=>$overrides];
            $binding=['token'=>$token,'scope_hash'=>$hash,'digest'=>$this->digestMap($overrides),'source'=>$source,'locale'=>$locale,'forced'=>$forced];$bindings[]=$binding;
            $metadata[]=$source+['export_locale'=>$locale,'forced'=>$forced,'preparation'=>$preparation,'read_mode'=>isset($view['contexts'][$hash]['index_id'])?'indexed':'direct','generation'=>$view['contexts'][$hash]['generation']??null];
        }
        $ids=$p['ids']??[];
        if($mode==='selected'&&(!is_array($ids)||!$ids||count($ids)>10000||array_filter($ids,static fn($v)=>!is_string($v)||!preg_match('/^[a-f0-9]{64}$/D',$v)))){throw new \InvalidArgumentException('Select 1 to 10,000 valid keys.');}
        if($mode==='all'){$base=$this->catalog->sortEntries(array_values($union),$p);}
        else{
            $query=$p;$query['locale']=$p['locale']??$anchor['meta']['locales'][0];
            if(!in_array($query['locale'],$anchor['meta']['locales'],true)){throw new \DomainException('The locale of the grid no longer matches the catalogue. Read the current Store View again.');}
            if($mode==='selected'){$query['filters']=[];}
            $base=$this->catalog->sortEntries($this->catalog->entries($anchor,$query,$anchorOverrides),$p);
            if($mode==='selected'){$base=array_values(array_filter($base,static fn($r)=>in_array($r['key_hash'],$ids,true)));if(count($base)!==count(array_unique($ids))){throw new \DomainException('The selected keys no longer match the grid.');}}
        }
        $multistore=count(array_unique(array_map(static fn($c)=>$c['area'].':'.$c['store_view_id'],$metadata)))>1;
        $headers=['key'];foreach($metadata as $c){$headers[]=$c['export_locale'].($multistore?'@'.$c['store_code']:'');}
        if(count(array_unique($headers))!==count($headers)){throw new \InvalidArgumentException('Ambiguous headers. Change the source columns.');}
        $rows=[];$missing=0;
        foreach($base as $entry){$row=[$entry['phrase']];$resolution=null;$scope=null;
            foreach($bindings as $j=>$binding){$view=$prepared[$j]['view'];$scope=$view['contexts'][$binding['scope_hash']]['scope'];
                $resolution=$this->catalog->value($view,$entry['key_hash'],$binding['locale'],'',$scope['store_id'],$prepared[$j]['overrides']);
                $row[]=$resolution['value']??'';$missing+=(int)$resolution['missing'];}
            if($format==='enriched'){$row=array_merge($row,[$scope['locale'],$scope['store_id'],$scope['theme_id'],$scope['area'],'mixed',$resolution['missing']?'missing':'available','workspace',$resolution['target']['revision']??0]);}
            $rows[]=$row;
        }
        if(microtime(true)-$started>35){throw new \DomainException('The preview takes too long to prepare. Narrow the scope or use fewer columns. No background job was started.');}
        $output=['type'=>'export-preview','contract_version'=>'0.3.4','catalog_token'=>$anchorToken,'catalog_tokens'=>array_values(array_unique(array_merge([$anchorToken],array_column($bindings,'token')))),
            'anchor_digest'=>$anchorDigest,'origin'=>$p['origin'],'bindings'=>$bindings,'source_columns'=>$metadata,'rows'=>$rows,'header'=>$format==='matrix'?$headers:($format==='enriched'?CsvCodec::HEADER:null),
            'safe'=>$format==='matrix'&&($p['spreadsheet_safe']??true),'format'=>$format];
        $token=$this->catalog->put($output,$user);
        return ['preview_token'=>$token,'count'=>count($rows),'columns'=>$output['header']??['key','translation'],'locales'=>array_column($metadata,'export_locale'),'source_columns'=>$metadata,
            'prepared_contexts'=>$output['catalog_tokens'],'sample'=>array_slice($rows,0,8),'missing'=>$missing,'divergences'=>0,'estimated_bytes'=>strlen(json_encode($rows)),
            'scope'=>$anchor['meta'],'safe'=>$output['safe'],'warnings'=>[$format==='matrix'?'Multilingual table for reading. Its sources are explicit, do not import it as a Magento dictionary.':'Single-source Magento CSV. Its locale and Store View are shown in this preview.',
            $mode==='all'?'All keys from all the exported sources. Sorting by value uses the first column that contains the key.':'Keys and order taken from the grid, without pagination.','A forced locale uses the same Store View and its theme, with the locale code you asked for.']];
    }
    public function validate(array $preview,int $user): void
    {
        $data=[];foreach($preview['catalog_tokens'] as $token){$data[$token]=$this->catalog->read($token,$user);$this->catalog->validate($data[$token]);}
        $anchor=$data[$preview['catalog_token']];$this->origin($anchor,$preview['origin']);
        if($this->digest($anchor)!==$preview['anchor_digest']){throw new \DomainException('The grid has changed since the preview. Compute the export again.');}
        foreach($preview['bindings'] as $binding){$view=$this->view($data[$binding['token']],$binding['scope_hash']);if($this->digest($view)!==$binding['digest']){throw new \DomainException('An exported source has changed since the preview. Compute the export again.');}}
    }
}
