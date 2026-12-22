<?php
declare(strict_types=1);
namespace Del001\TranslationManager\Model\Workspace;
use Del001\TranslationManager\Model\{WebsiteScope,Scope};
use Del001\TranslationManager\Model\ResourceModel\Storage;
class Reading
{
    public function __construct(private Catalog $catalog, private WebsiteScope $websites, private Storage $storage) {}
    public function metadataDirectory(): string
    {
        $p=dirname($this->catalog->directory()).'/index_metadata';
        if (!is_dir($p)&&!mkdir($p,0700,true)&&!is_dir($p)) { throw new \RuntimeException('Cannot create index metadata directory.'); } return $p;
    }
    public static function stampKey(string $scope,string $controller,string $module=''): string {return hash('sha256',$scope.'|'.$controller.'|'.$module);}
    public static function filesUnchanged(array $files): bool
    {
        foreach($files as $path=>$signature){clearstatcache(true,$path);$current=is_file($path)?[filemtime($path),filesize($path)]:null;if($current!==$signature)return false;}return true;
    }
    public function forgetMetadata(array $context): void
    {
        $path=$this->stampPath($context);if(is_file($path)&&!unlink($path)){throw new \RuntimeException('Index supprimé ; métadonnées de fichiers non supprimées. Consulter les logs.');}
    }
    private function stampPath(array $c): string { return $this->metadataDirectory().'/'.self::stampKey($c['scope_hash'],$c['controller_module'],(string)($c['index_module']??'')).'.json'; }
    public function selected(array $p): array
    {
        return $this->websites->selection($p);
    }
    public function indexState(array $p): array
    {
        $p=$this->selected($p);$meta=$this->websites->resolve($p);$scope=Scope::fromArray($meta['contexts'][0]['scope']);$db=$this->storage->db();
        $c=$db->fetchRow($db->select()->from($this->storage->table('context'))->where('scope_hash = ?',$scope->hash())->where('controller_module = ?',trim((string)($p['controller_module']??'')))->where('index_module = ?',(string)($p['index_module']??'')));
        if (!$c) { return ['state'=>'absent','label'=>'Index absent','context'=>$scope->toArray()]; }
        $out=['state'=>$c['state']==='ready'&&$c['generation']?'available':($c['state']==='indexing'?'indexing':'obsolete'),
            'context_id'=>(int)$c['id'],'context'=>$scope->toArray(),'generation'=>$c['generation'],'indexed_at'=>$c['indexed_at'],'source_check'=>'legacy-unverified'];
        $stamp=$this->stampPath($c);
        if (is_file($stamp)) {
            $s=json_decode(file_get_contents($stamp),true,512,JSON_THROW_ON_ERROR);
            if (($s['generation']??'')!==$c['generation']) { $out['source_check']='unverified'; }
            else {
                $out['source_check']='metadata';
                if(!self::filesUnchanged($s['files'])){$out['state']='obsolete';}
            }
        }
        $out['label']=['available'=>'Index disponible','obsolete'=>'Index obsolète','indexing'=>'Indexation en cours'][$out['state']];return $out;
    }
    public function stamp(array $result,int $user): void
    {
        $data=$this->catalog->read($result['token'],$user);$db=$this->storage->db();
        foreach ($data['contexts'] as $context) {
            if (!isset($context['index_id'])) { continue; }
            $c=$db->fetchRow($db->select()->from($this->storage->table('context'))->where('id = ?',$context['index_id']));$files=[];
            foreach ($context['rows'] as $row) { foreach ($this->catalog->sources($data,$row) as $s) {
                $path=(string)$s['path'];$path=str_starts_with($path,'/')?$path:(defined('BP')?BP.'/':'').$path;
                if (is_file($path)) { $files[$path]=[filemtime($path),filesize($path)]; }
            } }
            $path=$this->stampPath($c);$temp=$path.'.tmp-'.bin2hex(random_bytes(4));file_put_contents($temp,json_encode(['generation'=>$c['generation'],'files'=>$files],JSON_THROW_ON_ERROR));chmod($temp,0600);rename($temp,$path);
        }
    }
    public function open(array $p,int $user): array
    {
        $p=$this->selected($p);$mode=(string)($p['mode']??'direct');
        if (!in_array($mode,['direct','indexed'],true)) { throw new \InvalidArgumentException('Choisir Consultation directe ou Index.'); }
        $state=$this->indexState($p);
        if ($mode==='indexed'&&$state['state']!=='available') { return ['read_mode'=>'indexed','index'=>$state,'token'=>null,'meta'=>$this->websites->describeSelection($p)]; }
        if ($mode==='direct') {
            // Request budget, not a background job. A hard PHP timeout is handled by the controller shutdown guard.
            if (PHP_SAPI!=='cli') { @set_time_limit(45); }
            $started=microtime(true);
            $progress=static function() use($started) {
                if (microtime(true)-$started>35 || memory_get_usage(true)>384*1024*1024 || connection_aborted()) { throw new \DomainException('Lecture directe interrompue (temps, mémoire ou connexion). Réduisez le périmètre ou choisissez explicitement Indexer ce périmètre. Aucun job lancé.'); }
            };
        } else { $progress=static function(){}; }
        $result=$this->catalog->prepare($p+['mode'=>$mode],$user,$progress);
        $result['meta']=$this->websites->describeSelection($p);$result['read_mode']=$result['read_mode']??$mode;$result['index']=$state;
        return $result;
    }
}
