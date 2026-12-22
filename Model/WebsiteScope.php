<?php
declare(strict_types=1);
namespace Del001\TranslationManager\Model;
/** Website membership, inherited locales and configured default themes; never browser UA rules. */
class WebsiteScope
{
    public function __construct(private \Magento\Store\Model\StoreManagerInterface $stores,
        private \Magento\Framework\App\Config\ScopeConfigInterface $config,
        private \Magento\Framework\View\DesignInterface $design,
        private \Magento\Framework\View\Design\Theme\ThemeProviderInterface $themes,
        private \Magento\Framework\Component\ComponentRegistrar $registrar) {}
    public function websites(): array
    {
        $out=[];
        foreach ($this->stores->getWebsites() as $w) {
            $views=[];
            foreach ($w->getStores() as $s) {
                if (!(int)$s->getId()) { continue; }
                $views[]=['id'=>(int)$s->getId(),'code'=>(string)$s->getCode(),'name'=>(string)$s->getName(),
                    'group'=>(string)$s->getGroup()->getName(),'website_id'=>(int)$w->getId(),
                    'locale'=>(string)$this->config->getValue('general/locale/code','store',(int)$s->getId())];
            }
            if ($views) { $out[]=['id'=>(int)$w->getId(),'code'=>$w->getCode(),'name'=>$w->getName(),'default_store_id'=>($w->getDefaultStore()?(int)$w->getDefaultStore()->getId():$views[0]['id']),'views'=>$views]; }
        }
        return $out;
    }
    /** The theme, then its parents. */
    public function chain(int $themeId,string $area): array
    {
        $chain=[]; $seen=[];
        for ($t=$this->themes->getThemeById($themeId);$t&&$t->getId();$t=$t->getParentTheme()) {
            $id=(int)$t->getId();
            if (isset($seen[$id]) || count($chain)>50) { throw new \RuntimeException('Theme inheritance cycle or excessive depth.'); }
            $seen[$id]=true; $root=$this->registrar->getPaths(\Magento\Framework\Component\ComponentRegistrar::THEME)[$area.'/'.$t->getCode()]??'';
            if (defined('BP')&&str_starts_with($root,BP.'/')) { $root=substr($root,strlen(BP)+1); }
            $chain[]=['id'=>$id,'code'=>(string)$t->getCode(),'source_root'=>$root];
        }
        return $chain;
    }
    /** websites() plus each view's frontend theme chain; left out when Magento cannot resolve a theme. */
    public function websitesWithThemes(): array
    {
        $out=$this->websites();
        foreach ($out as &$w) {
            try { $w['views']=$this->resolve(['website_id'=>$w['id']])['views']; } catch (\InvalidArgumentException $e) { continue; }
        } unset($w);
        return $out;
    }
    /** New normal route selects ONE frontend Store View. resolve() retains the advanced V0.3 union. */
    public function selection(array $p): array
    {
        $w=null; foreach ($this->websites() as $candidate) { if ($candidate['id']===(int)($p['website_id']??0)) { $w=$candidate;break; } }
        if (!$w) { throw new \InvalidArgumentException('Choisir un Website configuré.'); }
        if (empty($p['store_id'])&&empty($p['advanced_compare'])) { $p['store_id']=$w['default_store_id']; }
        $this->resolve($p); return $p;
    }
    public function describeSelection(array $p): array
    {
        $p=$this->selection($p);$selected=$this->resolve($p);$all=$this->resolve(array_replace($p,['store_id'=>0]));$same=[];
        $scope=$selected['contexts'][0]['scope'];
        foreach ($all['contexts'] as $c) {
            if ($c['scope']['store_id']!==$scope['store_id']&&$c['scope']['locale']===$scope['locale']&&$c['scope']['theme_id']===$scope['theme_id']) { $same[]=$c['store_code']; }
        }
        $selected['same_sources_views']=$same;
        $selected['same_sources_warning']='Même locale et même thème ne garantissent pas des valeurs identiques : les surcharges DB peuvent différer.';
        return $selected;
    }
    public function resolve(array $p): array
    {
        $website=(int)($p['website_id']??0); $store=(int)($p['store_id']??0); $area=(string)($p['area']??'frontend');
        $w=null; foreach ($this->websites() as $candidate) { if ($candidate['id']===$website) { $w=$candidate; break; } }
        if (!$w || !in_array($area,['frontend','adminhtml'],true)) { throw new \InvalidArgumentException('Choose a configured Website and area.'); }
        $views=array_values(array_filter($w['views'],static fn($v)=>!$store||$v['id']===$store));
        if (!$views) { throw new \InvalidArgumentException('Store View does not belong to this Website.'); }
        $contexts=[]; $locales=[]; $active=[]; $parents=[];
        foreach ($views as &$v) {
            $locale=$area==='adminhtml'?(string)$this->config->getValue('general/locale/code','default'):$v['locale'];
            $themeValue=$this->design->getConfigurationDesignTheme($area,$area==='frontend'?['store'=>$v['id']]:[]);
            if (is_numeric($themeValue)) { $theme=$this->themes->getThemeById((int)$themeValue); }
            else { $full=(string)$themeValue; if (!str_starts_with($full,$area.'/')) { $full=$area.'/'.$full; } $theme=$this->themes->getThemeByFullPath($full); }
            if (!$theme || !$theme->getId() || $theme->getArea()!==$area) { throw new \InvalidArgumentException('Magento did not resolve a registered '.$area.' theme.'); }
            $chain=$this->chain((int)$theme->getId(),$area);
            $scope=new Scope($area==='adminhtml'?0:$v['id'],$locale,(int)$theme->getId(),$area);
            $v['theme_chain']=$chain; $v['locale']=$locale;
            $contexts[$scope->hash()]=['scope'=>$scope->toArray(),'store_code'=>$area==='adminhtml'?'admin':$v['code'],'chain'=>$chain];
            $locales[$locale]=true; $active[(int)$theme->getId()]=true;
            foreach (array_slice($chain,1) as $parent) { $parents[$parent['id']]=($parents[$parent['id']]??0)+1; }
        } unset($v);
        return ['website'=>$w['name'],'website_id'=>$website,'store_id'=>$store,'area'=>$area,'views'=>$views,
            'locales'=>array_keys($locales),'contexts'=>array_values($contexts),'active_themes'=>count($active),
            'common_parents'=>count(array_filter($parents,static fn($n)=>$n===count($views))),
            'warnings'=>[$area==='adminhtml'?'Admin: locale de configuration par défaut, indépendante de la langue de session admin.':'Thèmes de configuration par défaut. Les exceptions User Agent, designs planifiés et changements contextuels ne sont pas simulés.',
                'Sans contrôleur, les valeurs PHP sont globales ; une page réelle peut appliquer une autre priorité de module.']];
    }
}
