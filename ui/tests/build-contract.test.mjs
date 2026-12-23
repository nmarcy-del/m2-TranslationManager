import test from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync,readdirSync} from 'node:fs';
import {createHash} from 'node:crypto';
import path from 'node:path';
import {fileURLToPath} from 'node:url';
const root=path.resolve(path.dirname(fileURLToPath(import.meta.url)),'../..');
const hash=p=>createHash('sha256').update(readFileSync(path.join(root,p))).digest('hex');
const proof=JSON.parse(readFileSync(path.join(root,'docs/v050/BUILD_PROVENANCE.json'),'utf8'));
test('chaque source UI livrée correspond à la provenance de compilation',()=>{
 const found=[];function walk(rel){for(const e of readdirSync(path.join(root,rel),{withFileTypes:true})){if(e.name==='node_modules')continue;const p=rel+'/'+e.name;if(e.isDirectory())walk(p);else found.push(p);}}walk('ui');
 assert.deepEqual(found.sort(),Object.keys(proof.source_sha256).sort());
 for(const p of found)assert.equal(hash(p),proof.source_sha256[p],p+' a changé après compilation');
});
test('les deux builds propres et les assets livrés ont les mêmes octets',()=>{
 assert.equal(proof.independent_builds.length,2);assert.deepEqual(proof.independent_builds[0],proof.independent_builds[1]);
 for(const [file,expected]of Object.entries(proof.independent_builds[1]))assert.equal(hash('view/adminhtml/web/app/'+file),expected,file);
});
test('la version exposée au navigateur et par PHP concorde avec le package',()=>{
 const version=JSON.parse(readFileSync(path.join(root,'ui/package.json'),'utf8')).version;
 assert.equal(version,proof.version);
 assert.ok(readFileSync(path.join(root,'ui/src/main.tsx'),'utf8').includes(`data-version="${version}"`));
 assert.ok(readFileSync(path.join(root,'Controller/Adminhtml/Api/Request.php'),'utf8').includes(`'version'=>'${version}'`));
});
