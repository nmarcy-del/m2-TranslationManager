import test from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import path from 'node:path';
import {fileURLToPath} from 'node:url';
const root=path.resolve(path.dirname(fileURLToPath(import.meta.url)),'../..');
const read=p=>readFileSync(path.join(root,p),'utf8');
const compare=read('ui/src/compare.tsx'),main=read('ui/src/main.tsx'),css=read('ui/src/compare.css'),php=read('Model/Workspace/Comparison.php'),api=read('Controller/Adminhtml/Api/Request.php');

test('entrée Comparer dans les onglets et Explorer, sans perdre les onglets historiques',()=>{
 assert.match(main,/\['Explorer','Comparer','Importer','Exporter','Opérations'\]/);
 assert.match(main,/Comparer deux Store Views/);
 assert.match(main,/tab==='Comparer'&&permissions.view/);
 assert.match(main,/tab!=='Comparer'/);
});
test('compare A/B : Websites, Store Views et mode indépendants',()=>{
 for(const fragment of ["'Website '+label","'Store View '+label","'Lecture '+label"])assert.ok(compare.includes(fragment));
 assert.match(compare,/const \[a,setA\]=useState/);assert.match(compare,/const \[b,setB\]=useState/);
 assert.match(compare,/changedWebsite\(websites,Number\(e.target.value\),selection\)/);
 assert.match(compare,/mode:'direct'/);assert.match(compare,/value="indexed"/);
});
test('prepare est déclenché explicitement, sans fallback ni indexation implicite',()=>{
 assert.match(compare,/async function prepare\(\)/);assert.match(compare,/api<Prepared>\('comparePrepare',\{request:\{a,b\}\}/);
 assert.match(compare,/onClick=\{prepare\}>Préparer la comparaison/);
 assert.doesNotMatch(compare,/useEffect\(\(\)=>\{\s*prepare\(\)/);
 assert.match(compare,/async function indexSide/);assert.match(compare,/onClick=\{\(\)=>indexSide\(label/);
 assert.match(compare,/api<\{job_id:number\}>\('prepareWorkspace'/);
});
test('sessions A/B périmées et erreurs reclassifiées puis invalidées',()=>{
 assert.match(compare,/sequence\.current\+\+/);assert.match(compare,/prepareAbort\.current\?\.abort\(\)/);
 assert.match(compare,/detailAbort\.current\?\.abort\(\)/);
 assert.match(compare,/setPrepared\(null\)/);assert.match(compare,/setPhase\('stale'\)/);
 for(const phase of ['index-unavailable','capacity-reached','permission-denied','failed'])assert.ok(compare.includes(phase));
});
test('page, filtres, tri et pagination correspondent au contrat PHP',()=>{
 assert.match(compare,/api<ComparisonPage>\('comparePage',\{token:prepared\.token,request:\{page,size,sort,direction,filters\}\}/);
 for(const axis of ['value','definition','presence','provenance']){assert.ok(compare.includes(axis));assert.ok(php.includes(axis));}
 for(const f of ['status_a','status_b','source_a','source_b']){assert.ok(compare.includes(f)||compare.includes("'status_'+side")||compare.includes("'source_'+side"));assert.ok(php.includes(f));}
 assert.match(compare,/\[25,50,100,200\]/);assert.match(compare,/setPage\(1\)/);
 assert.match(compare,/\['a','b'\] as const/);
});
test('détail diffère de la page et respecte le token/phrase/hash',()=>{
 assert.match(compare,/api<CompareDetail>\('compareDetail',\{token:prepared\.token,key_hash:row\.key_hash,phrase:row\.phrase\}/);
 assert.match(compare,/aria-modal="true"/);assert.match(compare,/Escape/);assert.match(compare,/detailOrigin\.current\?\.focus\(\)/);
 assert.match(compare,/e\.key==='Tab'/);
 assert.match(compare,/source_explanation/);assert.match(compare,/Sources observées|sources sont observées/);
 assert.match(php,/\$row\[\$side\]\['sources'\]/);
});
test('différencier absent, null et vide explicite dans la grille',()=>{
 assert.match(compare,/if\(!present\)/);assert.match(compare,/if\(value===null\)/);assert.match(compare,/if\(value===''\)/);
 assert.match(compare,/if\(value===''\)/);
 assert.match(compare,/inventory_present/);assert.match(compare,/has_definition/);
});
test('lecture seule : aucun appel d’écriture de traduction dans le comparateur',()=>{
 assert.doesNotMatch(compare,/workspaceSave|workspaceRestore|workspaceImport|workspaceExport|overrideWriter/);
 assert.match(compare,/LECTURE SEULE/);
});
test('les endpoints A/B existent et sont soumis à ACL view',()=>{
 for(const op of ['comparePrepare','comparePage','compareDetail'])assert.match(api,new RegExp("case '"+op+"'"));
 assert.match(api,/case 'comparePrepare':\s*\$this->allow\('view'\)/);
});
test('avertissement de locales différentes et même Store View',()=>{
 assert.match(compare,/av\.locale!==bv\.locale/);
 assert.match(compare,/même Store View avec elle-même/);
});
test('mise en page responsive et preuves de provenance sans HTML brut',()=>{
 assert.match(css,/grid-template-columns:repeat\(2,minmax\(0,1fr\)\)/);
 assert.match(css,/@media\(max-width:980px\)/);
 assert.doesNotMatch(compare,/dangerouslySetInnerHTML|innerHTML/);
});
test('sources alignées en V0.4.0 et provenance historique V0.3.4 conservée',()=>{
 assert.match(main,/data-version="0\.4\.0"/);
 assert.match(api,/'version'=>'0\.4\.0'/);
 assert.match(read('ui/package.json'),/"version": "0\.4\.0"/);
 assert.ok(read('docs/v034/BUILD_PROVENANCE.json').includes('0.3.4'));
});
