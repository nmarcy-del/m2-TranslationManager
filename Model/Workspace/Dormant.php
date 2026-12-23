<?php
declare(strict_types=1);
namespace Del001\TranslationManager\Model\Workspace;
use Del001\TranslationManager\Model\{WebsiteScope,Scope};
use Del001\TranslationManager\Model\ResourceModel\Storage;
/** Stored overrides that no longer apply because their Store View changed theme or language. Read only. */
class Dormant
{
    public function __construct(private Storage $storage,private WebsiteScope $websites,private \Magento\Framework\Locale\ConfigInterface $locales,
        private \Magento\Theme\Model\ResourceModel\Theme\CollectionFactory $themes) {}
    public function page(int $page,int $size=25): array
    {
        $db=$this->storage->db();$table=$this->storage->table('override');
        $counts=$db->fetchPairs($db->select()->from($table,['scope_hash','n'=>new \Zend_Db_Expr('COUNT(*)')])->where('is_deleted = 0')->group('scope_hash'));
        $names=[];$locales=$this->locales->getAllowedLocales();$active=[];$skipped=[];$adminTheme=0;
        foreach ($counts?$this->websites->websites():[] as $w) {
            foreach ($w['views'] as $v) { $names[$v['id']]=$v['name'];$locales[]=$v['locale']; }
            try {
                foreach ($this->websites->resolve(['website_id'=>$w['id']])['contexts'] as $c) { $active[Scope::fromArray($c['scope'])->hash()]=true; }
            } catch (\InvalidArgumentException) { $skipped+=array_flip(array_column($w['views'],'id')); }
            try { $adminTheme=$adminTheme?:$this->websites->resolve(['website_id'=>$w['id'],'area'=>'adminhtml'])['contexts'][0]['scope']['theme_id']; }
            catch (\InvalidArgumentException) {}
        }
        $counts=array_diff_key($counts,$active);$codes=[];$themes=[];
        foreach ($counts?$this->themes->create():[] as $theme) { $id=(int)$theme->getId();$codes[$id]=(string)$theme->getCode();$themes[(string)$theme->getArea()][]=$id; }
        $scopes=self::identify(array_keys($counts),array_keys($names),array_unique($locales),$themes);
        $scopes=array_filter($scopes,static fn(?array $s)=>self::isDormant($s,$skipped,$adminTheme));
        $total=(int)array_sum(array_intersect_key($counts,$scopes));$page=max(1,min($page,(int)ceil($total/$size)));
        $rows=$total?$db->fetchAll($db->select()->from($table,['id','scope_hash','phrase','value'])->where('is_deleted = 0')
            ->where('scope_hash IN (?)',array_keys($scopes))->order(['scope_hash ASC','id ASC'])->limitPage($page,$size)):[];
        return ['total'=>$total,'page'=>$page,'size'=>$size,'items'=>array_map(static function(array $r) use($scopes,$names,$codes) {
            $s=$scopes[$r['scope_hash']];
            return ['id'=>(int)$r['id'],'phrase'=>$r['phrase'],'value'=>$r['value'],'area'=>$s['area']??null,
                'store'=>$s?($names[$s['store_id']]??''):null,'locale'=>$s['locale']??null,'theme'=>$s?$codes[$s['theme_id']]:null];
        },$rows)];
    }
    /** Only the hash of a scope is stored: find it again among the existing Store Views, locales and themes. Null: one of them is gone. */
    public static function identify(array $hashes,array $stores,array $locales,array $themes): array
    {
        $found=array_fill_keys($hashes,null);$left=count($found);
        foreach (['adminhtml'=>[0],'frontend'=>$stores] as $area=>$ids) {
            foreach ($ids as $store) { foreach ($themes[$area]??[] as $theme) { foreach ($locales as $locale) {
                if (!$left) { return $found; }
                try { $scope=new Scope($store,$locale,$theme,$area); } catch (\InvalidArgumentException) { continue; }
                $hash=$scope->hash();
                if (array_key_exists($hash,$found)&&$found[$hash]===null) { $found[$hash]=$scope->toArray();$left--; }
            } } }
        }
        return $found;
    }
    /** For a scope that is not the configured one of a Store View. A website or area whose theme cannot be resolved is not judged. */
    public static function isDormant(?array $scope,array $skippedStores,int $adminTheme): bool
    {
        if (!$scope) { return true; }
        // The admin panel follows the language of each account: only its theme can put an override to sleep.
        if ($scope['area']==='adminhtml') { return $adminTheme&&$scope['theme_id']!==$adminTheme; }
        return !isset($skippedStores[$scope['store_id']]);
    }
}
