import test from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync,readdirSync} from 'node:fs';
import path from 'node:path';
import {fileURLToPath} from 'node:url';
const root=path.resolve(path.dirname(fileURLToPath(import.meta.url)),'../..');
const read=p=>readFileSync(path.join(root,p),'utf8');
const files=(dir,ext)=>readdirSync(path.join(root,dir),{recursive:true}).filter(f=>f.endsWith(ext)).map(f=>path.join(dir,f));
const dictionary=locale=>new Map(read(`i18n/${locale}.csv`).trim().split('\n').map(line=>{
 const m=line.match(/^"((?:[^"]|"")*)","((?:[^"]|"")*)"$/);assert.ok(m,line);return [m[1],m[2]].map(s=>s.replaceAll('""','"'));
}));
const en=dictionary('en_US'),fr=dictionary('fr_FR');
const ui=files('ui/src','.tsx').map(read).join('\n');
const php=['Model','Controller','Block','Console','Plugin'].flatMap(d=>files(d,'.php')).map(read).join('\n');
const placeholders=s=>[...new Set(s.match(/%\d/g)||[])].sort().join();

test('les deux dictionnaires ont les mêmes clés et les mêmes arguments',()=>{
 assert.deepEqual([...fr.keys()],[...en.keys()]);
 for(const [key,value] of fr){assert.ok(value,key);assert.equal(placeholders(value),placeholders(key),key);}
});
test('chaque texte de l’interface est dans les dictionnaires',()=>{
 const used=[...ui.matchAll(/\bt\('([^']+)'/g),...ui.matchAll(/\bcount\([^']+?,'([^']+)','/g),...ui.matchAll(/\bcount\([^']+?,'[^']+','([^']+)'\)/g)].map(m=>m[1]);
 assert.ok(used.length>300,String(used.length));
 for(const text of used)assert.ok(en.has(text),text);
});
test('chaque message du serveur est dans les dictionnaires',()=>{
 const used=[...php.matchAll(/Exception\('([^']+)'(\.)?/g),...php.matchAll(/\$progress\([^']*?'([^']+)'(\.)?/g),...php.matchAll(/'(?:error|warning|label|source_explanation|provenance_note)'\s*=>\s*'([^']+)'(\.)?/g),...php.matchAll(/'primary_source'=>\$active\?'([^']+)'()/g),...php.matchAll(/__\('([^']+)'()/g)];
 assert.ok(used.length>200,String(used.length));
 for(const [,text,dynamic] of used)assert.ok(en.has(text+(dynamic?'%1':'')),text);
});
test('aucun texte français ne reste dans le code',()=>{
 for(const [name,source] of [['ui',ui],['php',php],['xml',files('etc','.xml').map(read).join('\n')]])assert.doesNotMatch(source,/[éèêàçùôîÉÀ]|'[^'\n]*\b(de la|du|des|les|une|pour|dans|avec|sur) [^'\n]*'/,name);
});
test('la traduction gère arguments, détails du serveur et pluriels',()=>{
 const source=read('ui/src/i18n.ts').replace(/^type .*$/m,'').replace(/^export const (host|config).*$/gm,'').replaceAll('export ','').replace(/:\(string\|number\)\[\]|:(string|number)(?=[,)=])/g,'');
 const load=(locale,i18n)=>new Function('config',source+';return {t,server,count};')({locale,i18n});
 const f=load('fr_FR',Object.fromEntries(fr)),e=load('en_US',{});
 assert.equal(f.t('Page %1 / %2',2,10),'Page 2 / 10');
 assert.equal(f.server('Comparison expired, prepare it again. Side: A'),'Comparaison périmée, préparez-la à nouveau. Côté : A');
 assert.equal(f.server('Choose a reference Store View: imports create Store View-specific overrides.'),fr.get('Choose a reference Store View: imports create Store View-specific overrides.'));
 assert.equal(e.server('Resolving: fr / fr_FR'),'Resolving: fr / fr_FR');
 assert.equal(f.server('Message inconnu : x'),'Message inconnu : x');
 assert.deepEqual([0,1,2].map(n=>f.count(n,'%1 text','%1 texts')),['0 texte','1 texte','2 textes']);
 assert.deepEqual([0,1,1200].map(n=>e.count(n,'%1 text','%1 texts')),['0 texts','1 text','1,200 texts']);
});
