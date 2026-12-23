<?php
declare(strict_types=1);
namespace Del001\TranslationManager\Model;
class CsvCodec
{
    public const HEADER=['key','translation','locale','store_id','theme_id','area','kind','status','provenance','revision'];
    public function parse($handle, Scope $scope): array
    {
        $rows=[]; $seen=[]; $line=0; $enriched=false;
        $prefix=fread($handle,3); if ($prefix!=="\xEF\xBB\xBF") { rewind($handle); }
        while (($r=fgetcsv($handle,0,',','"',''))!==false) {
            $line++; if ($line>10000+($enriched?1:0)) { throw new \InvalidArgumentException('Import exceeds 10000 rows. Split the file.'); }
            if ($r===[null]) { continue; }
            if ($line===1) {
                $r[0]=preg_replace('/^\xEF\xBB\xBF/','',(string)$r[0]);
                if ($r===self::HEADER) { $enriched=true; continue; }
            }
            if (count($r)!==($enriched?count(self::HEADER):2)) { throw new \InvalidArgumentException('Invalid column count at CSV record: '.$line); }
            [$key,$value]=$r;
            if ($key==='' || strlen($key)>65535 || strlen($value)>65535 || !mb_check_encoding(implode('',$r),'UTF-8') || str_contains(implode('',$r),"\0")) { throw new \InvalidArgumentException('Invalid UTF-8, key or value at CSV record: '.$line); }
            $hash=hash('sha256',$key);
            if (isset($seen[$hash])) { throw new \InvalidArgumentException('Duplicate key, use one resolved context. CSV record: '.$line); }
            $seen[$hash]=true;
            if ($enriched && ($r[2]!==$scope->locale || (int)$r[3]!==$scope->storeId || (int)$r[4]!==$scope->themeId || $r[5]!==$scope->area)) { throw new \InvalidArgumentException('CSV scope differs from the selected context at record: '.$line); }
            $rows[]=['phrase'=>$key,'value'=>$value];
        }
        if (!$rows) { throw new \InvalidArgumentException('Empty CSV.'); }
        return $rows;
    }
    /** Spreadsheet formula guard. Already quoted cells get one more quote, so unprotect() restores the exact text. */
    public static function protect(string $s): string { return preg_match('/^\'*[\x00-\x20]*[=+@-]/',$s)?"'".$s:$s; }
    public static function unprotect(string $s): string { return preg_match('/^\'+[\x00-\x20]*[=+@-]/',$s)?substr($s,1):$s; }
    public function put($handle, array $row): void
    {
        if (fputcsv($handle,$row,',','"','',"\n")===false) { throw new \RuntimeException('CSV write failed.'); }
    }
}
