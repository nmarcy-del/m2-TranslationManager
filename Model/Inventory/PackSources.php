<?php
declare(strict_types=1);
namespace Del001\TranslationManager\Model\Inventory;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\App\Language\ConfigFactory;
class PackSources
{
    public function __construct(private ComponentRegistrar $registrar, private ConfigFactory $factory) {}
    public function records(string $locale): array
    {
        return SharedFiles::remember('packs:'.$locale,fn()=>$this->read($locale));
    }
    private function read(string $locale): array
    {
        $configs=[]; $paths=[];
        foreach ($this->registrar->getPaths(ComponentRegistrar::LANGUAGE) as $path) {
            if (!is_file($path.'/language.xml')) { continue; }
            $c=$this->factory->create(['source'=>file_get_contents($path.'/language.xml')]);
            $key=$c->getVendor().'|'.$c->getPackage(); $configs[$key]=$c; $paths[$key]=$path;
        }
        $packs=[]; $visited=[];
        $collect=function($key,$level) use (&$collect,&$packs,&$visited,$configs) {
            if (isset($visited[$key]) || !isset($configs[$key])) { return; }
            $visited[$key]=true; $c=$configs[$key];
            if (!isset($packs[$key]) || $packs[$key]['level']<$level) {
                $packs[$key]=['level'=>$level,'sort'=>$c->getSortOrder(),'key'=>$key,'config'=>$c];
                foreach ($c->getUses() as $p) { $collect($p['vendor'].'|'.$p['package'],$level+1); }
            }
        };
        foreach ($configs as $key=>$c) { if ($c->getCode()===$locale) { $visited=[]; $collect($key,0); } }
        $first=array_filter($packs,static fn($p)=>$p['level']===0);
        uasort($first,static fn($a,$b)=>($b['sort']<=>$a['sort'])?:strcmp($b['key'],$a['key']));
        $sorted=[];
        $add=function($p) use (&$add,&$sorted,$packs) {
            if (isset($sorted[$p['key']])) { return; } $sorted[$p['key']]=$p;
            foreach ($p['config']->getUses() as $r) { $k=$r['vendor'].'|'.$r['package']; if (isset($packs[$k])) { $add($packs[$k]); } }
        };
        foreach ($first as $p) { $add($p); }
        $result=[];
        foreach (array_reverse($sorted,true) as $key=>$p) {
            $files=glob($paths[$key].'/*.csv')?:[]; sort($files,SORT_STRING);
            foreach ($files as $file) {
                $h=fopen($file,'rb'); $line=1; $offset=0; $contents=file_get_contents($file);
                try { while (($r=fgetcsv($h,0,',','"','\\'))!==false) { if (count($r)>1) { $result[]=['phrase'=>$r[0],'value'=>$r[1],'path'=>$file,'line'=>$line,'category'=>'package','package'=>$key,'module'=>'','kind'=>'mixed']; } $end=ftell($h); $line+=substr_count(substr($contents,$offset,$end-$offset),"\n"); $offset=$end; } }
                finally { fclose($h); }
            }
        }
        return $result;
    }
}
