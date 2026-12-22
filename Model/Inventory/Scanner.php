<?php
declare(strict_types=1);
namespace Del001\TranslationManager\Model\Inventory;
class Scanner
{
    /** Literal-only extraction. Dynamic expressions are deliberately not evaluated. */
    public function scan(string $code, string $extension): array
    {
        $out=[];
        if (in_array($extension,['php','phtml'],true)) {
            $tokens=token_get_all($code); $n=count($tokens);
            for ($i=0;$i<$n;$i++) {
                $t=$tokens[$i]; if (!is_array($t)) { continue; }
                if (!in_array($t[0],[T_STRING,T_NAME_QUALIFIED,T_NAME_FULLY_QUALIFIED],true) || !in_array(ltrim($t[1],'\\'),['__','Phrase','Magento\\Framework\\Phrase'],true)) { continue; }
                $j=$i+1;
                while ($j<$n && is_array($tokens[$j]) && in_array($tokens[$j][0],[T_WHITESPACE,T_COMMENT,T_DOC_COMMENT],true)) { $j++; }
                if (($tokens[$j]??null)!=='(') { continue; } $j++;
                while ($j<$n && is_array($tokens[$j]) && $tokens[$j][0]===T_WHITESPACE) { $j++; }
                $s=$tokens[$j]??null;
                if (!is_array($s) || $s[0]!==T_CONSTANT_ENCAPSED_STRING) { continue; }
                $k=$j+1; while ($k<$n && is_array($tokens[$k]) && $tokens[$k][0]===T_WHITESPACE) { $k++; }
                if (!in_array($tokens[$k]??null,[',',')'],true)) { continue; }
                $out[]=['phrase'=>$this->decode($s[1],false),'line'=>$s[2],'kind'=>'php'];
            }
        }
        if (in_array($extension,['js','html','phtml'],true)) {
            if ($extension==='phtml') {
                $html=''; foreach (token_get_all($code) as $token) {
                    if (is_array($token) && $token[0]===T_INLINE_HTML) { $html.=$token[1]; }
                    else { $text=is_array($token)?$token[1]:$token; $html.=preg_replace('/[^\n]/',' ',$text); }
                } $code=$html;
            }
            if (in_array($extension,['html','phtml'],true)) {
                preg_match_all('~(?:<translate\b[^>]*\bargs|\btranslate)\s*=\s*([\'"])(.*?)\1~si', $code, $directives, PREG_OFFSET_CAPTURE);
                foreach ($directives[2] as [$fragment,$offset]) {
                    $fragment=html_entity_decode($fragment,ENT_QUOTES|ENT_HTML5,'UTF-8');
                    if (preg_match('~^([\'"])(?:\\\\[\s\S]|(?!\1)[^\\\\])*\1$~u',$fragment)) {
                        $out[]=['phrase'=>$this->decode($fragment,true),'line'=>substr_count(substr($code,0,$offset),"\n")+1,'kind'=>'js'];
                    }
                }
                preg_match_all('~data-bind\s*=\s*([\'"])(.*?)\1~si', $code, $attrs, PREG_OFFSET_CAPTURE);
                foreach ($attrs[2] as [$fragment,$offset]) {
                    foreach ($this->scan(html_entity_decode($fragment,ENT_QUOTES|ENT_HTML5,'UTF-8'),'js') as $r) {
                        $r['line']+=substr_count(substr($code,0,$offset),"\n"); $out[]=$r;
                    }
                }
            }
            // HTML entities inside Knockout attributes are decoded before lexical scanning.
            $code=html_entity_decode($code,ENT_QUOTES|ENT_HTML5,'UTF-8');
            $pattern='~//[^\r\n]*|/\*[\s\S]*?\*/|<!--[^>]*-->|([\'"`])(?:\\\\[\s\S]|(?!\1)[^\\\\])*?\1|[\w$]+|[^\s]~u';
            preg_match_all($pattern,$code,$m,PREG_OFFSET_CAPTURE); $tokens=$m[0];
            $tokens=array_values(array_filter($tokens,static fn($t)=>!str_starts_with($t[0],'//')&&!str_starts_with($t[0],'/*')&&!str_starts_with($t[0],'<!--')));
            for ($i=0,$n=count($tokens);$i<$n;$i++) {
                [$word,$pos]=$tokens[$i]; $next=$tokens[$i+1][0]??'';
                $call=in_array($word,['__','$t','translate'],true)&&$next==='(';
                $binding=$word==='i18n'&&in_array($next,[':', '='],true);
                if (!$call&&!$binding) { continue; }
                $s=$tokens[$i+2][0]??'';
                if (strlen($s)<2 || !in_array($s[0],["'",'"'],true)) { continue; }
                if ($call && !in_array($tokens[$i+3][0]??'',[')',','],true)) { continue; }
                if ($binding && !in_array($tokens[$i+3][0]??'',['',',','}',')','>','/'],true)) { continue; }
                $out[]=['phrase'=>$this->decode($s,true),'line'=>substr_count(substr($code,0,$pos),"\n")+1,'kind'=>'js'];
            }
        }
        return array_values(array_filter($out,static fn($r)=>$r['phrase']!==''));
    }
    private function decode(string $quoted, bool $js): string
    {
        $s=substr($quoted,1,-1);
        if (!$js && $quoted[0]==="'") { return str_replace(["\\'",'\\\\'],["'",'\\'],$s); }
        if (!$js) { return stripcslashes($s); }
        return preg_replace_callback('/\\\\(u[0-9a-fA-F]{4}|x[0-9a-fA-F]{2}|[\s\S])/u',static function($m) {
            $v=$m[1]; if ($v[0]==='u' && strlen($v)===5) { return mb_chr(hexdec(substr($v,1)),'UTF-8'); }
            if ($v[0]==='x' && strlen($v)===3) { return mb_chr(hexdec(substr($v,1)),'UTF-8'); }
            return ['n'=>"\n",'r'=>"\r",'t'=>"\t",'b'=>"\x08",'f'=>"\x0C","\n"=>''][$v]??$v;
        },$s);
    }
    public function files(array $roots): \Generator
    {
        $seen=[]; $started=microtime(true);
        foreach ($roots as $meta) {
            if (!is_dir($meta['root'])) { continue; }
            $it=new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(new \RecursiveDirectoryIterator($meta['root'],\FilesystemIterator::SKIP_DOTS),static fn($f)=>!$f->isLink() && !in_array($f->getFilename(),['node_modules','.git','Test','tests','dev'],true)));
            foreach ($it as $file) {
                $path=$file->getPathname(); if (isset($seen[$path])) { continue; } $seen[$path]=true;
                if (microtime(true)-$started>120) { throw new \RuntimeException('Source scan exceeded 120 seconds. Narrow the scope.'); }
                $ext=strtolower($file->getExtension());
                if (!$file->isFile() || !in_array($ext,['php','phtml','js','html'],true)) { continue; }
                if ($file->getSize()>4*1024*1024) { throw new \RuntimeException('Source exceeds 4 MiB scan limit: '.$file->getPathname()); }
                foreach (SharedFiles::remember('usage:'.$file->getPathname(),fn()=>$this->scan(file_get_contents($file->getPathname()),$ext)) as $r) {
                    yield $r+['path'=>$file->getPathname(),'category'=>$meta['category'],'module'=>$meta['module']??'','package'=>'','value'=>null,'stage'=>'usage'];
                }
            }
        }
    }
}
