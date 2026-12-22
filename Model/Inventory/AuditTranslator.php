<?php
declare(strict_types=1);
namespace Del001\TranslationManager\Model\Inventory;
/** Uses the installed Magento engine for final values. Never registered as a preference. */
class AuditTranslator extends \Magento\Framework\Translate
{
    private array $records=[];
    private array $roots=[];
    private string $source='';
    private string $stage='module';
    private array $packRecords=[];
    private array $winners=[];
    private array $databaseRecords=[];
    private array $packWinners=[];
    private array $databaseWinners=[];
    private array $fileLines=[];
    public function prepare(array $roots, array $packs, array $database=[]): void { $this->roots=$roots; $this->packRecords=$packs; $this->databaseRecords=$database; foreach ($packs as $r) { $this->packWinners[(string)$r['phrase']]=$r; } foreach ($database as $r) { $this->databaseWinners[(string)$r['phrase']]=$r; } }
    public function records(): array { return $this->records; }
    public function nativeData(): array { return $this->_data; }
    protected function _getFileData($file)
    {
        $this->source=(string)$file; $this->fileLines=[];
        $cached=SharedFiles::remember('csv:'.$this->source,function() use ($file) {
            $definitions=[]; $lines=[];
            if (is_file($this->source)) {
                $contents=file_get_contents($this->source); $h=fopen($this->source,'rb'); $line=1; $offset=0;
                try { while (($row=fgetcsv($h,0,',','"',"\0"))!==false) {
                    if (count($row)>1) { $lines[(string)$row[0]]=$line; $definitions[]=['phrase'=>(string)$row[0],'value'=>(string)$row[1],'line'=>$line]; }
                    $end=ftell($h); $line+=substr_count(substr($contents,$offset,$end-$offset),"\n"); $offset=$end;
                } } finally { fclose($h); }
            }
            return ['data'=>parent::_getFileData($file),'definitions'=>$definitions,'lines'=>$lines];
        });
        $this->fileLines=$cached['lines'];
        $module=''; foreach ($this->roots as $name=>$path) { if (str_starts_with($this->source,$path.'/')) { $module=$name; break; } }
        $category=$this->stage==='theme'?'theme':(str_starts_with($module,'Magento_')?'core':'third_party');
        foreach ($cached['definitions'] as $r) { $this->records[]=$r+['path'=>$this->source,'category'=>$category,'module'=>$module,'package'=>'','kind'=>'mixed','stage'=>$this->stage.'-definition','order'=>count($this->records),'effective'=>false]; }
        return $cached['data'];
    }

    /**
     * Magento normally gives the current controller module a last-pass priority.
     * With no controller, load all enabled modules once in their native order,
     * avoiding _getModuleTranslationFile("") which would not resolve.
     */
    protected function _loadModuleTranslation()
    {
        if ((string)$this->getControllerModuleName() === '') {
            $this->loadModuleTranslationByModulesList($this->_moduleList->getNames());
            return $this;
        }
        return parent::_loadModuleTranslation();
    }
    protected function _loadThemeTranslation()
    {
        $this->stage='theme'; return parent::_loadThemeTranslation();
    }
    protected function _loadPackTranslation()
    {
        // Core merges all packs before _addData: intermediate identity mappings do not reset earlier module values.
        foreach ($this->packRecords as $r) { $r['stage']='pack-definition'; $r['order']=count($this->records); $this->records[]=$r; }
        $this->fileLines=[]; $this->stage='package'; $this->source='Magento language package resolver';
        $reconstructed=[]; foreach ($this->packRecords as $r) { $reconstructed[$r['phrase']]=$r['value']; }
        $actual=SharedFiles::remember('native-packs:'.$this->getLocale(),fn()=>$this->packDictionary->getDictionary($this->getLocale()));
        if ($reconstructed!=$actual) { throw new \RuntimeException('Language pack provenance differs from installed Magento. Index refused.'); }
        $this->_addData($actual);
    }
    protected function _loadDbTranslation()
    {
        foreach ($this->databaseRecords as $r) { $r['stage']='database-definition'; $r['order']=count($this->records); $this->records[]=$r; }
        $this->fileLines=[]; $this->stage='database'; $this->source='Magento native DB + deployed translation config';
        return parent::_loadDbTranslation();
    }
    protected function _addData($data)
    {
        $module=''; $category=$this->stage;
        if ($this->stage==='module') {
            foreach ($this->roots as $name=>$path) {
                if (str_starts_with($this->source,$path.'/')) { $module=$name; break; }
            }
            $category=str_starts_with($module,'Magento_')?'core':'third_party';
        }
        foreach ($data as $key=>$value) {
            $normalized=str_replace('""','"',(string)$key);
            if (isset($this->winners[$normalized])) { $this->records[$this->winners[$normalized]]['effective']=false; }
            $this->winners[$normalized]=count($this->records);
            $record=['phrase'=>(string)$key,'value'=>(string)$value,'path'=>$this->source,'line'=>$this->fileLines[(string)$key]??null,
                'category'=>$category,'module'=>$module,'package'=>'','kind'=>'mixed','stage'=>$this->stage,'order'=>count($this->records),'effective'=>true];
            if ($this->stage==='package' && isset($this->packWinners[(string)$key])) { $r=$this->packWinners[(string)$key]; $record['path']=$r['path'];$record['line']=$r['line'];$record['package']=$r['package']; }
            if ($this->stage==='database' && isset($this->databaseWinners[(string)$key])) { $record['path']=$this->databaseWinners[(string)$key]['path']; }
            $this->records[]=$record;
        }
        return parent::_addData($data);
    }
}
