<?php
declare(strict_types=1);
namespace Del001\TranslationManager\Model\Workspace;
use Del001\TranslationManager\Model\ResourceModel\Storage;
use Psr\Log\LoggerInterface;
/** Private snapshot lifecycle only. All participants use the existing reentrant admission Gate. */
class SnapshotLifecycle
{
    public const MAX_BYTES=256*1024*1024;
    public const MAX_SNAPSHOT=64*1024*1024;
    public const MAX_FILES=500;
    public const TTL=3600;
    /** File = MAGIC, one JSON header line, gzipped JSON. The header lets scans skip decompression. */
    private const MAGIC="DEL001TM1\n";
    public function __construct(private Storage $storage,private Gate $gate,private LoggerInterface $logger) {}
    private function token(string $token): void
    {
        if(!preg_match('/^[a-f0-9]{32}$/D',$token)){throw new \InvalidArgumentException('Invalid workspace token.');}
    }
    private function signature(string $path): ?array
    {
        clearstatcache(true,$path);$s=@lstat($path);
        if(!$s||($s['mode']&0170000)!==0100000){return null;}
        return [$s['dev'],$s['ino'],$s['size'],$s['mtime'],$s['ctime']];
    }
    /** What cleanup needs to know about a snapshot; null when it cannot be trusted. */
    private function meta(array $data): ?array
    {
        if(!is_int($data['owner']??null)||!is_int($data['expires']??null)){return null;}
        $type=$data['type']??'';$direct=$type==='catalog'&&($data['read_mode']??$data['mode']??'')==='direct';
        return ['owner'=>$data['owner'],'expires'=>$data['expires'],'references'=>$this->references($data),'direct_scopes'=>$direct?array_keys($data['contexts']??[]):[]];
    }
    private function references(array $data): array
    {
        $out=[];if(!in_array($data['type']??'',['import-preview','export-preview','compare-session'],true)){return $out;}
        foreach(array_merge([$data['catalog_token']??null,$data['file_token']??null],is_array($data['catalog_tokens']??null)?$data['catalog_tokens']:[]) as $token){if(is_string($token)&&preg_match('/^[a-f0-9]{32}$/D',$token)){$out[]=$token.'.json';}}
        return $out;
    }
    private function encode(array $data,string $json): string
    {
        $body=gzencode($json,1);if($body===false){throw new \RuntimeException('Cannot compress private snapshot.');}
        return self::MAGIC.json_encode($this->meta($data)+['sha256'=>hash('sha256',$body)],JSON_THROW_ON_ERROR)."\n".$body;
    }
    /** Header and body of a compressed file; null for the plain JSON written before compression. */
    private function split(string $bytes): ?array
    {
        if(!str_starts_with($bytes,self::MAGIC)){return null;}
        $start=strlen(self::MAGIC);$end=strpos($bytes,"\n",$start);
        return $end===false?['','']:[substr($bytes,$start,$end-$start),substr($bytes,$end+1)];
    }
    private function decode(string $bytes): ?array
    {
        $parts=$this->split($bytes);$json=$parts?@gzdecode($parts[1],self::MAX_SNAPSHOT):$bytes;
        $data=$json===false?null:json_decode($json,true);
        return is_array($data)?$data:null;
    }
    private function describe(string $bytes): ?array
    {
        $parts=$this->split($bytes);
        if(!$parts){$data=$this->decode($bytes);return $data?$this->meta($data):null;}
        $meta=json_decode($parts[0],true);
        return is_array($meta)&&is_int($meta['owner']??null)&&is_int($meta['expires']??null)&&is_array($meta['references']??null)&&is_array($meta['direct_scopes']??null)
            &&($meta['sha256']??'')===hash('sha256',$parts[1])?$meta:null;
    }
    /** Read one file at a time; never infer expiration from mtime. Malformed/unstable files are retained. */
    private function scan(string $dir): array
    {
        $rows=[];
        foreach(glob($dir.'/*.json*')?:[] as $path){
            if(!preg_match('/\.json(?:\.tmp-[a-f0-9]{16})?$/D',basename($path))){continue;}
            $name=basename($path);$sig=$this->signature($path);
            if(!$sig){continue;}
            $row=['signature'=>$sig,'bytes'=>$sig[2],'valid'=>false,'references'=>[],'direct_scopes'=>[]];
            $bytes=@file_get_contents($path);
            if($bytes!==false&&$sig===$this->signature($path)){
                $row['signature'][]=hash('sha256',$bytes);
                $meta=preg_match('/^[a-f0-9]{32}\.json$/D',$name)?$this->describe($bytes):null;
                if($meta){$row=['valid'=>true,'owner'=>$meta['owner'],'expires'=>$meta['expires'],'references'=>$meta['references'],'direct_scopes'=>$meta['direct_scopes']]+$row;}
            }
            unset($bytes);$rows[$name]=$row;
        }
        ksort($rows);return $rows;
    }
    /** Dependencies of live previews and active jobs have a lease, even past their nominal expiration. */
    private function state(string $dir,array $pending=[]): array
    {
        $rows=$this->scan($dir);$now=time();$protected=[];$queue=$pending;$uncertain=false;
        foreach($rows as $name=>$r){if($r['valid']&&$r['expires']>$now){foreach($r['references'] as $ref){$queue[]=[$ref,$r['owner']];}}}
        $db=$this->storage->db();
        $jobs=$db->fetchAll($db->select()->from($this->storage->table('job'),['user_id','payload'])->where('state IN (?)',['queued','running','cancelling','preview']));
        foreach($jobs as $job){
            try{$payload=json_decode((string)$job['payload'],true,512,JSON_THROW_ON_ERROR);if(!is_array($payload)){throw new \JsonException('Job payload is not an object.');}}
            catch(\JsonException $e){$uncertain=true;continue;}
            foreach(['preview_token','catalog_token','file_token','token'] as $key){if(is_string($payload[$key]??null)&&preg_match('/^[a-f0-9]{32}$/D',$payload[$key])){$queue[]=[$payload[$key].'.json',(int)$job['user_id']];}}
        }
        while($queue){[$name,$owner]=array_pop($queue);if(isset($rows[$name])&&!$rows[$name]['valid']){$uncertain=true;continue;}if(isset($protected[$name])||!isset($rows[$name])||!$rows[$name]['valid']||$rows[$name]['owner']!==$owner){continue;}
            $protected[$name]=true;foreach($rows[$name]['references'] as $ref){$queue[]=[$ref,$owner];}
        }
        return ['rows'=>$rows,'protected'=>$protected,'uncertain_jobs'=>$uncertain,'now'=>$now];
    }
    private function summary(array $state): array
    {
        $out=['snapshots'=>count($state['rows']),'bytes'=>0,'valid'=>0,'expired'=>0,'retained'=>0,'invalid'=>0,'cleanup_blocked'=>$state['uncertain_jobs']];
        foreach($state['rows'] as $name=>$r){$out['bytes']+=$r['bytes'];if(!$r['valid']){$out['invalid']++;continue;}
            if($r['expires']>$state['now']){$out['valid']++;}else{$out['expired']++;if(isset($state['protected'][$name])||$state['uncertain_jobs']){$out['retained']++;}}
        }
        return $out;
    }
    private function statusPath(string $dir): string{return dirname($dir).'/snapshot-cleanup.json';}
    private function atomicWrite(string $path,string $bytes): void
    {
        $tmp=$path.'.tmp-'.bin2hex(random_bytes(8));$h=@fopen($tmp,'xb');
        if(!$h){throw new \RuntimeException('Cannot create private snapshot file.');}
        try{if(!@chmod($tmp,0600)||fwrite($h,$bytes)!==strlen($bytes)||!fflush($h)){throw new \RuntimeException('Private snapshot write incomplete.');}
            fclose($h);$h=null;if(!@rename($tmp,$path)){throw new \RuntimeException('Cannot publish private snapshot.');}
        }finally{if(is_resource($h)){fclose($h);}if(is_file($tmp)){@unlink($tmp);}}
    }
    /** Returns false on disappeared/changed files. No path is accepted outside this private directory. */
    private function remove(string $dir,string $name,array $expected): bool
    {
        if(!preg_match('/^[a-f0-9]{32}\.json$/D',$name)){return false;}
        $path=$dir.'/'.$name;$sig=$this->signature($path);
        if(!$sig||array_slice($expected,0,5)!==$sig||!isset($expected[5])){return false;}
        $hash=@hash_file('sha256',$path);
        if($hash!==$expected[5]||$sig!==$this->signature($path)){return false;}
        return @unlink($path);
    }
    private function cleanupUnlocked(string $dir,array $pending=[]): array
    {
        $state=$this->state($dir,$pending);$out=['at'=>gmdate('c'),'deleted'=>0,'freed_bytes'=>0,'failures'=>0,'invalid'=>0,'retained'=>0,'blocked'=>$state['uncertain_jobs']];
        foreach($state['rows'] as $name=>$r){
            if(!$r['valid']){$out['invalid']++;continue;}
            if($r['expires']>$state['now']){continue;}
            if($state['uncertain_jobs']||isset($state['protected'][$name])){$out['retained']++;continue;}
            if($this->remove($dir,$name,$r['signature'])){$out['deleted']++;$out['freed_bytes']+=$r['bytes'];}
            else{$out['failures']++;$this->logger->info('Translation Manager snapshot cleanup skipped missing, changed or inaccessible file',['snapshot'=>hash('sha256',$name)]);}
        }
        try{$this->atomicWrite($this->statusPath($dir),json_encode($out,JSON_THROW_ON_ERROR));}
        catch(\Throwable $e){$this->logger->error('Translation Manager cleanup status unavailable',['exception'=>$e]);}
        if($out['deleted']||$out['failures']||$out['invalid']||$out['blocked']){$this->logger->info('Translation Manager snapshot cleanup',$out);}
        return $out;
    }
    public function cleanup(string $dir): array{return $this->gate->run(fn()=>$this->cleanupUnlocked($dir));}
    public function inventory(string $dir): array
    {
        return $this->gate->run(function()use($dir){$out=$this->summary($this->state($dir));$last=@file_get_contents($this->statusPath($dir));$out['last_cleanup']=$last?json_decode($last,true):null;return $out;});
    }
    public function targets(string $dir,string $action,string $scope): array
    {
        return $this->gate->run(function()use($dir,$action,$scope){$state=$this->state($dir);$files=[];
            foreach($state['rows'] as $name=>$r){if(!$r['valid']||$state['uncertain_jobs']||isset($state['protected'][$name])){continue;}
                if(($action==='purge_expired'&&$r['expires']<=$state['now'])||($action==='clear_direct'&&in_array($scope,$r['direct_scopes'],true))){$files[$name]=$r['signature'];}}
            return $files;});
    }
    public function delete(string $dir,string $name,array $signature): bool
    {
        return $this->gate->run(fn()=>$this->remove($dir,$name,$signature));
    }
    public function put(string $dir,array $data,int $user): string
    {
        return $this->gate->run(function()use($dir,$data,$user){
            $pending=array_map(static fn($name)=>[$name,$user],$this->references($data));
            $this->cleanupUnlocked($dir,$pending);$data['owner']=$user;$data['expires']=time()+self::TTL;
            $json=json_encode($data,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);
            // The per-snapshot limit bounds decoding memory, so it applies to the JSON; the quota counts disk bytes.
            $large=strlen($json)>self::MAX_SNAPSHOT;$bytes=$large?$json:$this->encode($data,$json);unset($json);
            $stats=$this->summary($this->state($dir));$reason=$large?'snapshot_size':(($stats['snapshots']>=self::MAX_FILES||$stats['bytes']+strlen($bytes)>self::MAX_BYTES)?'quota':null);
            if($reason){$this->logger->info('Translation Manager temporary capacity reached',$stats+['requested_bytes'=>strlen($bytes),'reason'=>$reason]);throw new CapacityException($reason);}
            $token=bin2hex(random_bytes(16));$this->atomicWrite($dir.'/'.$token.'.json',$bytes);return $token;
        });
    }
    public function read(string $dir,string $token,int $user): array
    {
        $this->token($token);
        return $this->gate->run(function()use($dir,$token,$user){$path=$dir.'/'.$token.'.json';$sig=$this->signature($path);$bytes=$sig?@file_get_contents($path):false;
            $data=$bytes!==false?$this->decode($bytes):null;unset($bytes);
            if(!$sig||$sig!==$this->signature($path)||!$data||($data['owner']??null)!==$user||!is_int($data['expires']??null)){throw new \InvalidArgumentException('Workspace unavailable. Prepare a new preview.');}
            if($data['expires']<=time()){$state=$this->state($dir);if(!isset($state['protected'][$token.'.json'])){throw new \InvalidArgumentException('Workspace expired. Prepare a new preview.');}}
            return $data;
        });
    }
}
