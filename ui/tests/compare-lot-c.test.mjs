import {readFileSync} from 'node:fs';
import {fileURLToPath} from 'node:url';
import {dirname,resolve,join} from 'node:path';
import assert from 'node:assert/strict';
import test from 'node:test';
const root=resolve(dirname(fileURLToPath(import.meta.url)),'../..');
const read=p=>readFileSync(join(root,p),'utf8');
const ui=read('ui/src/compare.tsx');
const php=read('Model/Workspace/DisplayPreferences.php');
const api=read('Controller/Adminhtml/Api/Request.php');
const schema=read('etc/db_schema.xml');
const css=read('ui/src/compare.css');
test('three preferences endpoints are authenticated, private and ACL checked',()=>{
 for(const op of ['displayPreferencesGet','displayPreferencesSave','displayPreferencesReset']){
  assert.ok(api.includes(`case '${op}':`));
  assert.match(api,new RegExp(`case '${op}':\\s*\\$this->allow\\('view'\\)`));
  assert.ok(ui.includes(`'${op}'`));
 }
 assert.match(api,/\$this->auth->getUser\(\)->getId\(\)/);
 assert.doesNotMatch(ui,/admin_user_id|adminId|form_key.*preferences/i);
});
test('schema is additive, FK cascades on admin deletion, one row per user',()=>{
 assert.match(schema,/table name="del001_tm_admin_preference"/);
 assert.match(schema,/name="admin_user_id"/);
 assert.match(schema,/referenceTable="admin_user" referenceColumn="user_id" onDelete="CASCADE"/);
 assert.match(schema,/name="revision"/);
 assert.match(schema,/name="schema_version"/);
 assert.match(schema,/xsi:type="primary" referenceId="PRIMARY"/);
});
test('strict whitelisted persisted keys only, no tokens, translations, cookies',()=>{
 for(const key of ['density','page_size','sort','direction','axes','columns'])assert.ok(php.includes(`'${key}'`));
 assert.doesNotMatch(php,/store_id|catalog_token|key_hash|last_pair|user_email|session_id/);
 assert.match(php,/strlen\(\$json\) > 8192/);
 assert.match(php,/Invalid display preference fields/);
});
test('CAS persistence rejects conflicts rather than silently overwriting',()=>{
 assert.match(php,/\$count = \$db->update/);
 assert.match(php,/revision = \?'/);
 assert.match(php,/changed in another tab/);
 assert.match(php,/schema_version/);
});
test('UI fetches and saves manually, supports reset and conflict reload',()=>{
 assert.match(ui,/api<PreferencesResponse>\('displayPreferencesGet'\)/);
 assert.match(ui,/api<PreferencesResponse>\(reset\?'displayPreferencesReset':'displayPreferencesSave'/);
 assert.match(ui,/Enregistrer mon affichage/);
 assert.match(ui,/Réinitialiser mes préférences enregistrées/);
 assert.match(ui,/Recharger les préférences/);
 assert.match(ui,/preferencesConflict/);
 assert.doesNotMatch(ui,/localStorage|sessionStorage/);
});
test('essential A B values always visible even when optional columns are hidden',()=>{
 assert.match(ui,/<th>Valeur A/);
 assert.match(ui,/<th>Valeur B/);
 assert.match(ui,/displayColumns.differences&&<th>/);
 assert.match(ui,/displayColumns.explanation&&<th>/);
 assert.match(ui,/colSpan=\{3\+Number\(displayColumns.differences\)\+Number\(displayColumns.explanation\)\}/);
});
test('density is a presentation option and neither mode nor tokens persisted',()=>{
 assert.match(css,/tm-density-compact/);
 assert.match(ui,/className=\{"tm-panel tm-compare tm-density-"\+density\}/);
 assert.match(ui,/const currentPreferences=\(\):DisplayPreferences=>\(\{density,page_size:size,sort,direction,axes:filters.axes,columns:displayColumns\}\)/);
});
test('comparison stays read only and no implicit index jobs',()=>{
 assert.doesNotMatch(ui,/workspaceSave|workspaceRestore|workspaceImport|workspaceExport/);
 assert.match(ui,/onClick=\{prepare\}/);
 assert.match(ui,/Indexer \{label\} explicitement/);
});
