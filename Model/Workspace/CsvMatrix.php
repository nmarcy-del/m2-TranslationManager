<?php
declare(strict_types=1);
namespace Del001\TranslationManager\Model\Workspace;
use Del001\TranslationManager\Model\CsvCodec;
class CsvMatrix
{
    public function decode(string $bytes): array
    {
        if (strlen($bytes)>10*1024*1024||!mb_check_encoding($bytes,'UTF-8')||str_contains($bytes,"\0")) { throw new \InvalidArgumentException('CSV must be UTF-8, without NUL, up to 10 MiB.'); }
        $bytes=preg_replace('/^\xEF\xBB\xBF/','',$bytes);
        $best=[]; $delimiter=',';
        foreach ([',',';',"\t"] as $d) {
            $h=fopen('php://temp','w+'); fwrite($h,$bytes); rewind($h); $first=fgetcsv($h,0,$d,'"',''); fclose($h);
            if (count($first?:[])>count($best)) { $best=$first; $delimiter=$d; }
        }
        if (count($best)<2||count($best)>32) { throw new \InvalidArgumentException('Expected 2–32 CSV columns.'); }
        $header=in_array(strtolower(trim((string)$best[0])),['key','phrase'],true) &&
            (in_array($best[1],['translation','value'],true)||preg_match('/^[a-z]{2,3}_[A-Z]/D',(string)$best[1]));
        // Our matrix export quotes formula-like cells; a locale header is what identifies that format.
        $matrix=$header&&!in_array($best[1],['translation','value'],true);
        $h=fopen('php://temp','w+'); fwrite($h,$bytes); rewind($h); $rows=[]; $line=0;
        try { while (($r=fgetcsv($h,0,$delimiter,'"',''))!==false) {
            $line++; if ($line===1&&$header) { continue; } if ($r===[null]) { continue; }
            if (count($rows)>=10000) { throw new \InvalidArgumentException('CSV exceeds 10000 rows.'); }
            $error=count($r)!==count($best)?'Nombre de colonnes incorrect':null;
            foreach ($r as $cell) { if (strlen((string)$cell)>65535) { $error='Cellule supérieure à 65535 octets'; } }
            if ($matrix) { $r=array_map(static fn($s)=>CsvCodec::unprotect((string)$s),$r); }
            $rows[]=['line'=>$line,'cells'=>$r,'error'=>$error];
        } } finally { fclose($h); }
        if (!$rows) { throw new \InvalidArgumentException('Empty CSV.'); }
        return ['columns'=>$header?$best:array_map(static fn($n)=>'Colonne '.$n,range(1,count($best))),
            'header'=>$header,'delimiter'=>$delimiter,'rows'=>$rows,'sha256'=>hash('sha256',$bytes)];
    }
    public function mapping(array $file, array $mapping, string $defaultLocale): array
    {
        $key=$mapping['key']??0;
        if (!is_int($key)||!isset($file['columns'][$key])) { throw new \InvalidArgumentException('Choose a valid key column.'); }
        $columns=$mapping['locales']??[]; $out=[];
        foreach ($columns as $col=>$locale) {
            if ($locale===''||$locale==='ignore') { continue; }
            if (!ctype_digit((string)$col)||!isset($file['columns'][(int)$col])||(int)$col===$key || !is_string($locale)
                || !preg_match('/^[a-z]{2,3}(?:_[A-Z][a-z]{3})?_(?:[A-Z]{2}|[0-9]{3})(?:_[A-Za-z0-9]+)?$/D',$locale)) { throw new \InvalidArgumentException('Invalid locale column mapping.'); }
            if (in_array($locale,$out,true)) { throw new \InvalidArgumentException('One column per locale.'); }
            $out[(int)$col]=$locale;
        }
        if (!$out) { throw new \InvalidArgumentException('Choose at least one translation column.'); }
        return ['key'=>$key,'locales'=>$out];
    }
}
