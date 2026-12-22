<?php
declare(strict_types=1);
namespace Del001\TranslationManager\Model\Workspace;
use Del001\TranslationManager\Model\{Scope,OverrideWriter,CsvCodec};
use Del001\TranslationManager\Model\ResourceModel\Storage;
class Transfers
{
    public function __construct(private Catalog $catalog, private Storage $storage, private CsvMatrix $csv,
        private OverrideWriter $writer, private CsvCodec $codec, private ExportColumns $columns) {}
    private function digest(array $overrides): string { ksort($overrides); foreach ($overrides as &$rows) { ksort($rows); } unset($rows); return hash('sha256',json_encode($overrides,JSON_THROW_ON_ERROR)); }
    public function exportSources(array $p=[]): array {return $this->columns->sources($p);}
    public function exportPreview(array $p, int $user): array
    {
        if(array_key_exists('columns',$p)){return $this->columns->preview($p,$user);}
        $data=$this->catalog->read((string)$p['token'],$user); $this->catalog->validate($data);
        $locales=array_values(array_unique($p['locales']??[]));
        if (!$locales||count($locales)>12) { throw new \InvalidArgumentException('Choose 1–12 distinct locales.'); }
        $available=array_unique(array_column(array_column($data['contexts'],'scope'),'locale'));
        if (array_diff($locales,$available)) { throw new \InvalidArgumentException('Locale not prepared. Add the forced locale, then refresh the catalogue (direct preparation is supported).'); }
        $format=$p['format']??'matrix'; $mode=$p['mode']??'all';
        if (!in_array($format,['matrix','standard','enriched'],true)||!in_array($mode,['all','filtered','selected'],true)) { throw new \InvalidArgumentException('Invalid export format or scope.'); }
        if ($format!=='matrix'&&count($locales)!==1) { throw new \InvalidArgumentException('Magento standard / enriched CSV requires exactly one locale.'); }
        $ids=$p['ids']??[];
        if ($mode==='selected'&&(!$ids||count($ids)>10000||array_filter($ids,static fn($x)=>!is_string($x)||!preg_match('/^[a-f0-9]{64}$/D',$x)))) { throw new \InvalidArgumentException('Select 1–10000 valid keys.'); }
        $overrides=$this->catalog->overrides($data);
        $query=$p; $query['include_other_locales']=$mode!=='filtered'; if ($mode!=='filtered') { $query['filters']=[]; }
        // Filter scope is evaluated once, in the Explorer locale; changing export columns cannot change its keys.
        $base=$this->catalog->sortEntries($this->catalog->entries($data,$query,$overrides),$query); $keys=[];
        foreach ($base as $r) { if ($mode!=='selected'||in_array($r['key_hash'],$ids,true)) { $keys[$r['key_hash']]=$r['phrase']; } }
        if ($mode==='selected'&&count($keys)!==count(array_unique($ids))) { throw new \DomainException('Selection is no longer valid in this catalogue.'); }
        $rows=[]; $missing=0; $divergences=0; $resolutionContexts=[];
        foreach ($keys as $key=>$phrase) {
            $r=[$phrase]; $resolution=null;
            foreach ($locales as $locale) {
                $resolution=$this->catalog->value($data,$key,$locale,(string)($p['policy']??''),(int)($p['references'][$locale]??$p['reference']??0),$overrides);
                $resolutionContexts[$locale]=$resolution['target']?['store_code'=>$resolution['target']['store_code'],'theme_id'=>$resolution['target']['theme_id']]:['store_code'=>'Sources communes','theme_id'=>null];
                if ($resolution['decision_required']) { throw new \DomainException('Divergent Store Views: choose Sources communes or a reference Store View before exporting.'); }
                if ($resolution['missing']) { $missing++; } if ($resolution['divergent']) { $divergences++; }
                $r[]=$resolution['value']??'';
            }
            if ($format==='enriched') {
                $target=$resolution['target']; $scope=$target?$data['contexts'][$target['scope_hash']]['scope']:null;
                if (!$scope) { throw new \InvalidArgumentException('Enriched metadata requires a reference Store View.'); }
                $r=array_merge($r,[$locales[0],$scope['store_id'],$scope['theme_id'],$scope['area'],'mixed',$resolution['missing']?'missing':'available','workspace',$target['revision']]);
            }
            $rows[]=$r;
        }
        $header=$format==='matrix'?array_merge(['key'],$locales):($format==='enriched'?CsvCodec::HEADER:null);
        $safe=$format==='matrix'&&($p['spreadsheet_safe']??true);
        $output=['type'=>'export-preview','catalog_token'=>$p['token'],'override_digest'=>$this->digest($overrides),'rows'=>$rows,'header'=>$header,'safe'=>$safe,'format'=>$format,'locales'=>$locales];
        $token=$this->catalog->put($output,$user);
        return ['preview_token'=>$token,'count'=>count($keys),'locales'=>$locales,'columns'=>$header??['key','translation'],
            'sample'=>array_slice($rows,0,8),'missing'=>$missing,'divergences'=>$divergences,'estimated_bytes'=>strlen(json_encode($rows)),
            'scope'=>$data['meta'],'resolution_contexts'=>$resolutionContexts,'safe'=>$safe,'warnings'=>['Sources communes exclut les surcharges DB et module propres aux Store Views.','CSV Magento exact : importer les colonnes comme texte dans un tableur. Le mode matriciel sécurisé préfixe les cellules à risque par une apostrophe.']];
    }
    public function export(array $p,int $user,string $path,callable $progress): array
    {
        $preview=$this->catalog->read((string)$p['preview_token'],$user);
        if (($preview['type']??'')!=='export-preview') { throw new \InvalidArgumentException('Invalid export preview.'); }
        $check=function()use($preview,$user){
            if(($preview['contract_version']??'')==='0.3.4'){$this->columns->validate($preview,$user);return;}
            $data=$this->catalog->read($preview['catalog_token'],$user);$this->catalog->validate($data);
            if($this->digest($this->catalog->overrides($data))!==$preview['override_digest']){throw new \DomainException('Translations changed since preview. Preview the export again.');}
        };
        $check();
        $h=fopen($path,'xb'); if (!$h) { throw new \RuntimeException('Cannot create export.'); } chmod($path,0600);
        try {
            if ($preview['header']) { $this->codec->put($h,$preview['header']); }
            $count=count($preview['rows']);
            foreach (array_chunk($preview['rows'],500) as $batch=>$rows) {
                $progress($batch*500,$count,'Génération CSV');
                foreach ($rows as $r) {
                    if ($preview['safe']) { $r=array_map(static fn($s)=>CsvCodec::protect((string)$s),$r); }
                    $this->codec->put($h,$r);
                }
            }
            $check();
        } catch (\Throwable $e) { fclose($h); unlink($path); throw $e; }
        fclose($h); return ['count'=>$count,'filename'=>basename($path),'sha256'=>hash_file('sha256',$path),'spreadsheet_safe'=>$preview['safe']];
    }
    public function upload(string $bytes,int $user): array
    {
        $file=$this->csv->decode($bytes); $token=$this->catalog->put(['type'=>'import-file','file'=>$file],$user);
        return ['file_token'=>$token,'columns'=>$file['columns'],'header'=>$file['header'],'delimiter'=>$file['delimiter'],
            'sample'=>array_slice($file['rows'],0,5),'total'=>count($file['rows']),'sha256'=>$file['sha256']];
    }
    public function importPreview(array $p,int $user): array
    {
        $data=$this->catalog->read((string)$p['token'],$user); $this->catalog->validate($data);
        $upload=$this->catalog->read((string)$p['file_token'],$user);
        if (($upload['type']??'')!=='import-file') { throw new \InvalidArgumentException('Invalid uploaded file.'); }
        $file=$upload['file']; $mapping=$this->csv->mapping($file,$p['mapping']??[],$data['meta']['locales'][0]);
        $reference=(int)($p['reference']??0); $store=$reference?:($data['meta']['area']==='adminhtml'?0:(int)$data['meta']['store_id']);
        if (!$store && $data['meta']['area']!=='adminhtml') { throw new \InvalidArgumentException('Choose a reference Store View: imports create Store View-specific overrides.'); }
        $empty=$p['empty_policy']??'skip'; if (!in_array($empty,['skip','write','delete'],true)) { throw new \InvalidArgumentException('Invalid empty-cell policy.'); }
        $excluded=$p['excluded']??[]; if (!is_array($excluded)||count($excluded)>10000) { throw new \InvalidArgumentException('Invalid excluded rows.'); }
        $overrides=$this->catalog->overrides($data); $seen=[]; $lines=[]; $groups=[]; $counts=[]; $errors=0;
        foreach ($file['rows'] as $row) {
            $key=(string)($row['cells'][$mapping['key']]??''); $hash=hash('sha256',$key);
            foreach ($mapping['locales'] as $column=>$locale) {
                $value=(string)($row['cells'][$column]??''); $decision=''; $message=$row['error']??''; $scopeHash=null;
                if (!$message&&!$this->storage->storable($key.$value)) { $message='Emoji non pris en charge par la connexion MySQL de Magento : retirez-le.'; }
                foreach ($data['contexts'] as $sh=>$context) { if ($context['scope']['store_id']===$store && $context['scope']['locale']===$locale) { $scopeHash=$sh; break; } }
                $o=$scopeHash?($overrides[$scopeHash][$hash]??null):null; $current=null;
                if ($file['columns']===CsvCodec::HEADER && $scopeHash) {
                    $scope=$data['contexts'][$scopeHash]['scope'];
                    if (($row['cells'][2]??'')!==$locale || (int)($row['cells'][3]??-1)!==$scope['store_id'] || (int)($row['cells'][4]??-1)!==$scope['theme_id'] || ($row['cells'][5]??'')!==$scope['area']) { $message='Les métadonnées du CSV enrichi ne correspondent pas à la Store View/locale/thème/zone cible.'; }
                }
                if ($scopeHash) { $current=$this->catalog->value($data,$hash,$locale,'',$store,$overrides)['value']; }
                if (in_array($row['line'],$excluded,true)) { $decision='excluded'; }
                elseif ($message||$key==='') { $decision='invalid'; $message=$message?:'Clé vide'; }
                elseif (!$scopeHash) { $decision='invalid'; $message='Contexte de locale absent : préparer cette locale pour la Store View de référence.'; }
                elseif (isset($seen[$locale][$hash])) { $decision='duplicate'; $message='Doublon de clé et locale'; }
                elseif ($value===''&&$empty==='skip') { $decision='empty_skipped'; }
                else {
                    $proposal=$value===''&&$empty==='delete'?null:$value;
                    $active=$o&&!(int)$o['is_deleted'];
                    if (($proposal===null&&!$active)||($active&&$o['value']===$proposal)||(!$active&&$proposal!==null&&$current===$proposal)) { $decision='unchanged'; }
                    else {
                        $decision=$proposal===null?'delete':($active?'update':'add');
                        $groups[$scopeHash]['scope']=$data['contexts'][$scopeHash]['scope'];
                        $groups[$scopeHash]['changes'][]=['phrase'=>$key,'value'=>$proposal,'revision'=>(int)($o['revision']??0)];
                    }
                }
                if ($decision!=='excluded') { $seen[$locale][$hash]=true; }
                if (in_array($decision,['invalid','duplicate','conflict'],true)) { $errors++; }
                $counts[$decision]=($counts[$decision]??0)+1;
                $lines[]=['line'=>$row['line'],'phrase'=>$key,'locale'=>$locale,'current'=>$current,'proposed'=>$value,'decision'=>$decision,'message'=>$message];
            }
        }
        if (array_sum(array_map(static fn($g)=>count($g['changes']),$groups))>10000) { throw new \InvalidArgumentException('Import exceeds 10000 changed cells across locales. Split the file.'); }
        $preview=['type'=>'import-preview','catalog_token'=>$p['token'],'file_token'=>$p['file_token'],'mapping'=>$mapping,'file_hash'=>$file['sha256'],
            'override_digest'=>$this->digest($overrides),'counts'=>$counts,'lines'=>$lines,'groups'=>$groups,'errors'=>$errors,'excluded'=>$excluded,'empty_policy'=>$empty];
        $token=$this->catalog->put($preview,$user);
        return ['preview_token'=>$token,'counts'=>$counts,'total'=>count($lines),'errors'=>$errors,'items'=>array_slice($lines,0,50),
            'change_count'=>array_sum(array_map(static fn($g)=>count($g['changes']),$groups)),'binding_hash'=>hash('sha256',json_encode([$file['sha256'],$mapping,$excluded,$empty],JSON_THROW_ON_ERROR))];
    }
    public function importPage(array $p,int $user): array
    {
        $preview=$this->catalog->read((string)$p['preview_token'],$user);
        if (($preview['type']??'')!=='import-preview') { throw new \InvalidArgumentException('Invalid import preview.'); }
        $q=mb_strtolower((string)($p['q']??'')); $lines=array_values(array_filter($preview['lines'],static fn($r)=>$q===''||str_contains(mb_strtolower($r['phrase'].' '.$r['locale'].' '.$r['decision']),$q)));
        $page=max(1,(int)($p['page']??1)); return ['items'=>array_slice($lines,($page-1)*50,50),'total'=>count($lines)];
    }
    public function applyImport(array $p,int $user): array
    {
        $preview=$this->catalog->read((string)$p['preview_token'],$user);
        if (($preview['type']??'')!=='import-preview'||$preview['errors']||!$preview['groups']) { throw new \InvalidArgumentException('Preview has errors or no changes.'); }
        $data=$this->catalog->read($preview['catalog_token'],$user); $this->catalog->validate($data);
        if ($this->digest($this->catalog->overrides($data))!==$preview['override_digest']) { throw new \DomainException('Data changed since dry-run. Recalculate the import.'); }
        $result=$this->writer->applyBatch(array_values($preview['groups']),$user,'import-v03');
        return ['applied'=>count($result),'counts'=>$preview['counts'],'file_hash'=>$preview['file_hash']];
    }
    public function report(array $p,int $user,string $path): array
    {
        $preview=$this->catalog->read((string)$p['preview_token'],$user);
        $h=fopen($path,'xb'); if (!$h) { throw new \RuntimeException('Import applied; report file could not be created. History is authoritative.'); } chmod($path,0600);
        try { $this->codec->put($h,['line','key','locale','previous','proposed','decision','message']);
            foreach ($preview['lines'] as $r) { $this->codec->put($h,array_map(static fn($s)=>CsvCodec::protect((string)$s),[$r['line'],$r['phrase'],$r['locale'],$r['current']??'',$r['proposed'],$r['decision'],$r['message']])); }
        } finally { fclose($h); }
        return ['filename'=>basename($path),'sha256'=>hash_file('sha256',$path),'count'=>count($preview['lines'])];
    }
}
