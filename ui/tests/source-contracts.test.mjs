import assert from 'node:assert/strict';
import {readFileSync, existsSync} from 'node:fs';
import path from 'node:path';
import {fileURLToPath} from 'node:url';
import test from 'node:test';

// Contrats source simples, sans dépendance npm ni navigateur.
// Ils ne remplacent ni tsc/Vite, ni une recette Magento.
const ui = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const moduleRoot = path.resolve(ui, '..');
const read = rel => readFileSync(path.join(moduleRoot, rel), 'utf8');
const main = read('ui/src/main.tsx');
const maintenance = read('ui/src/maintenance.tsx');
const dormant = read('ui/src/dormant.tsx');
const style = read('ui/src/style.css');
const api = read('Controller/Adminhtml/Api/Request.php');
const reading = read('Model/Workspace/Reading.php');
const schema = read('etc/db_schema.xml');
const vite = read('ui/vite.config.mjs');
const manifest = JSON.parse(read('ui/package.json'));
const lock = JSON.parse(read('ui/package-lock.json'));
const pinnedVersion=()=>lock.packages?.['']?.version;
const opNames = [...new Set([main,maintenance,dormant].flatMap(src=>
  [...src.matchAll(/\bapi(?:<[\s\S]{0,400}?>)?\(\s*['"]([a-zA-Z]+)['"]/g)].map(m=>m[1])
))];
const apiNames = [...api.matchAll(/\bcase\s+'([^']+)'\s*:/g)].map(m=>m[1]);

test('les entrées React et leur CSS sont présents',()=>{
  for(const f of ['ui/src/main.tsx','ui/src/maintenance.tsx','ui/src/style.css','ui/vite.config.mjs','ui/tsconfig.json','ui/package-lock.json'])
    assert.ok(existsSync(path.join(moduleRoot, f)), f);
  assert.match(main,/from\s+['"]\.\/maintenance['"]/);
  assert.match(main,/import\s+['"]\.\/style\.css['"]/);
});

test('tous les appels API explicites du frontend ont une opération côté PHP',()=>{
  assert.ok(opNames.length>=16,`seulement ${opNames.length} opérations trouvées`);
  for(const name of opNames)assert.ok(apiNames.includes(name),`opération API absente : ${name}`);
});

test('consultation directe et lecture indexée restent deux endpoints distincts',()=>{
  assert.match(main, /which==='direct'\?'directRead':'openIndex'/);
  assert.match(api, /case 'directRead':\s*case 'openIndex':/);
  const directCase = api.split("case 'directRead':")[1].split("case 'indexState':")[0];
  assert.match(directCase,/\$this->reading->open\(/);
  assert.doesNotMatch(directCase,/\$this->jobs->create\(/);
  assert.match(reading,/function\s+open\s*\(/);
});

test('l’indexation est une action explicite, et non un effet de la lecture directe',()=>{
  assert.match(main,/prepare\('index'\)/);
  const prepare = api.split("case 'prepareWorkspace':")[1].split("case 'maintenanceList':")[0];
  assert.match(prepare,/\$mode!=='index'/);
  assert.match(prepare,/\$this->jobs->create\('index'/);
});

test('la source est choisie seule : index vérifié, sinon fichiers',()=>{
  const body=read('ui/src/common.tsx').match(/readFrom=\(index:IndexInfo\)=>(.+);/)[1];
  const readFrom=new Function('index','return '+body);
  assert.equal(readFrom({state:'available',source_check:'metadata'}),'indexed');
  for(const index of [{state:'absent'},{state:'obsolete',source_check:'metadata'},{state:'available',source_check:'legacy-unverified'},{state:'available',source_check:'unverified'}])
    assert.equal(readFrom(index),'direct');
  assert.match(main,/from==='auto'&&store\?readFrom\(await api<IndexInfo>\('indexState'/);
  assert.doesNotMatch(main,/Data source/);
  assert.match(reading,/this->expected\(\$c\)/);
  assert.match(read('Console/IndexCommand.php'),/this->reading->stampContext\(/);
});

test('une limite à un module reste visible et peut être retirée',()=>{
  assert.match(main,/\(indexModule\|\|controller\)&&<Message kind="warning">/);
  assert.match(main,/setIndexModule\(''\);setController\(''\)/);
});

test('la vue de toutes les Store Views annonce que les surcharges sont absentes',()=>{
  assert.match(main,/!store&&!reference&&policy==='common'&&area==='frontend'&&<Message/);
  assert.match(main,/permissions\.index&&!!store&&<button/);
});

test('les surcharges dormantes sont signalées et listées, sans action d’écriture',()=>{
  assert.match(main,/tab==='translations'&&boot&&<DormantNotice/);
  assert.ok(opNames.includes('dormantOverrides'));
  assert.doesNotMatch(read('Model/Workspace/Dormant.php'),/->(?:insert\w*|update|delete)\(/);
});

test('l’interface conserve l’état de lecture fourni par le serveur',()=>{
  assert.match(main,/setReadMode\(r\.read_mode\)/);
  assert.match(api,/\['read_mode'\]/);
  assert.match(main,/setIndexInfo\(r\.index\)/);
});

test('la lecture directe annule les requêtes périmées côté navigateur',()=>{
  assert.match(main,/new AbortController\(\)/);
  assert.match(main,/readSequence\.current/);
  assert.match(main,/readAbort\.current\?\.abort\(\)/);
});

test('la maintenance exige prévisualisation et confirmation explicite',()=>{
  assert.match(maintenance,/maintenancePreview/);
  assert.match(maintenance,/maintenanceApply/);
  assert.match(maintenance,/confirmation!==preview\.confirmation/);
  assert.match(api,/\$this->allow\('maintenance'\)/);
});

test('la maintenance expose index ciblés, purge globale et cache direct séparément',()=>{
  for(const action of ['delete_index','clear_direct','purge_expired','delete_all_indexes'])
    assert.ok(maintenance.includes(`value="${action}"`),action);
  assert.match(maintenance,/index_module/);
});

test('la colonne d’index ciblé est prévue par la migration déclarative',()=>{
  assert.match(schema,/index_module/);
});

test('le frontend utilise les vrais parcours export et import avec aperçu',()=>{
  for(const op of ['workspaceExportPreview','workspaceExport','workspaceUpload','workspaceImportPreview','workspaceImportPage','workspaceImport'])
    assert.ok(opNames.includes(op),op);
  assert.match(main,/preview_token/);
  assert.match(main,/<option value="ignore">\{t\('Ignore this column'\)\}<\/option>/);
});

test('les états en cours et prêt utilisent les classes de sévérité Magento',()=>{
  const common=read('ui/src/common.tsx');
  assert.match(main,/t\('Running'\)/);
  assert.match(common,/grid-severity-/);
  assert.match(common,/running:'minor'/);
  assert.match(common,/ready:'notice'/);
});

test('couleurs : classes Magento, sinon jeton du module couleur avec repli natif',()=>{
  // Seule exception : le badge minor, dont le contraste natif est insuffisant.
  const css=(style+read('ui/src/compare.css')).replace('.grid-severity-minor{color:#a82a10}','');
  assert.doesNotMatch(css.replace(/var\(--del001-[a-z-]+,#[0-9a-f]{3,6}\)/g,''),/#[0-9a-f]{3,8}\b|rgba?\(/i);
  assert.ok(main.includes('select:!!permissions.export'),'no selection column without the export right');
  for(const name of ['action-primary','action-default','admin__control-select','data-grid','tabs-horiz','modal-slide'])assert.ok(main.includes(name),name);
});

test('la sélection Store View et la locale sont explicites dans les sources',()=>{
  assert.match(main,/setStore\(/);
  assert.match(main,/setLocale\(/);
  assert.match(main,/same_sources_views/);
  assert.match(main,/theme_chain/);
});

test('les dépendances déclarées concordent avec le lockfile',()=>{
  assert.equal(manifest.version,'0.4.0');
  assert.equal(lock.version,manifest.version);
  assert.equal(pinnedVersion(),manifest.version);
  const pinned=lock.packages?.[''];
  assert.ok(pinned,'package-lock racine absent');
  for(const group of ['dependencies','devDependencies']){
    for(const [name,version] of Object.entries(manifest[group]??{}))
      assert.equal(pinned[group]?.[name],version,`version ${name}`);
  }
});

test('Vite cible le bundle Magento attendu, sans source map ni copie de tests PHP',()=>{
  assert.match(vite,/outDir:\s*'\.\.\/view\/adminhtml\/web\/app'/);
  assert.match(vite,/fileName:\s*\(\)=>\s*'app\.js'/);
  assert.match(vite,/sourcemap:\s*false/);
  assert.ok(!existsSync(path.join(moduleRoot,'tests')),'tests PHP autonomes dans le module');
});

test('le bundle compilé est bien fourni indépendamment des sources',()=>{
  for(const p of ['view/adminhtml/web/app/app.js','view/adminhtml/web/app/app.css'])
    assert.ok(existsSync(path.join(moduleRoot,p)),p);
});


test('la maintenance expose un bilan de nettoyage sans nouvelle interface',()=>{
  for(const key of ['valid','retained','invalid','last_cleanup']){
    assert.ok(maintenance.includes(key));
    assert.ok(read('Model/Workspace/Maintenance.php').includes("'"+key+"'"));
  }
});
test('la saturation prévue possède un contrat HTTP explicite',()=>{
  assert.match(api,/TEMPORARY_STORAGE_FULL/);assert.match(api,/retryable/);
  assert.match(read('Model/Jobs.php'),/catalog->cleanup\(\)/);
});


test('export : colonnes explicites, origine et cache de préparation liés à la grille',()=>{
 assert.match(main,/columns:exColumns/);assert.match(main,/origin:\{website_id:website,store_id:store/);
 assert.match(main,/prepared_contexts:preparedContexts/);assert.doesNotMatch(main,/initialLocales/);
 assert.match(main,/exportRevision/);assert.match(main,/setExColumns\(\[\]\)/);
});
test('export : API sources et rétention multistore sont présentes',()=>{
 assert.match(api,/case 'workspaceExportSources'/);
 assert.match(read('Model/Workspace/SnapshotLifecycle.php'),/catalog_tokens/);
 const picker=read('ui/src/export-sources.tsx');assert.match(picker,/force_confirmed/);assert.match(picker,/store_view_id/);
});
test('export : un choix fait pendant le chargement ne perd pas la liste des Store Views',()=>{
 const load=main.slice(main.indexOf("'workspaceExportSources'"),main.indexOf('async function calculateExport'));
 assert.match(load,/if\(c\.signal\.aborted\)return;\s*setSourceOptions/);
});
test('la liste est relue quand un import se termine',()=>{
 assert.match(main,/lastImport=[^\n]*kind==='import'&&j\.state==='done'/);
 assert.match(main,/sorting,refresh,lastImport\]\)/);
});
