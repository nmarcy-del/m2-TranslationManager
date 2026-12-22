import React, {useEffect, useRef, useState} from 'react';
import {Field,Message,Pager,count,kinds,labels,readFrom,type IndexInfo} from './common';
import './compare.css';

type View = {id:number; code:string; name:string; group:string; locale:string; theme_chain?:{id:number;code:string}[]};
type Website = {id:number; name:string; default_store_id:number; views:View[]};
type SideSelection = {website_id:number;store_id:number};
type SideInfo = {scope:{locale?:string;store_id?:number;theme_id?:number};read_mode:string;generation:string|null;website_id:number;store_id:number};
type Prepared = {token:string;a:SideInfo;b:SideInfo;expires_in:number;warnings:string[]};
type Axis = 'value'|'definition'|'presence'|'provenance';
type Diff = Record<Axis,boolean>;
type SideValue = {inventory_present:boolean;has_definition:boolean;effective_value:string|null;override_active:boolean;kind:string;status:string;primary_source:string|null;provenance_note?:string};
type CompareRow = {key_hash:string;phrase:string;a:SideValue;b:SideValue;differences:Diff;details_available:boolean};
type ComparisonPage = {items:CompareRow[];total:number;unfiltered_total:number;counts:Record<Axis,number>;page:number;size:number;a:SideInfo;b:SideInfo};
type Source = {path?:string;line?:number|null;stage?:string;value?:string|null;module?:string;category?:string;order?:number|null;effective?:boolean};
type DetailSide = SideValue & {native_php:string|null;native_js:string|null;js_available:boolean;override_revision:number|null;sources:Source[];source_explanation:string};
type CompareDetail = Omit<CompareRow,'a'|'b'> & {a:DetailSide;b:DetailSide};
type CompareFilters = {axes:Axis[];q:string;kind:string;status_a:string;status_b:string;source_a:string;source_b:string};
type Api = <T>(op:string,args?:Record<string,unknown>,file?:File,signal?:AbortSignal)=>Promise<T>;
type Phase = 'unprepared'|'preparing'|'ready'|'stale'|'index-unavailable'|'capacity-reached'|'permission-denied'|'failed';
type Density = 'comfortable'|'compact';
type DisplayPreferences = {density:Density;page_size:number;sort:string;direction:'ASC'|'DESC';axes:Axis[];columns:{differences:boolean;explanation:boolean}};
type PreferencesResponse = {schema_version:number;revision:number;preferences:DisplayPreferences;reset_required?:boolean};

const axisLabels:Record<Axis,string>={value:'Valeur',definition:'Définition',presence:'Présence',provenance:'Provenance'};
const axes:Axis[]=['value','definition','presence','provenance'];
// Keep dynamic A/B field selection as literal keys accepted by CompareFilters.
const sideFilterKeys = {
 a: {status: 'status_a', source: 'source_a'},
 b: {status: 'status_b', source: 'source_b'},
} as const;
const freshFilters=():CompareFilters=>({axes:['value'],q:'',kind:'',status_a:'',status_b:'',source_a:'',source_b:''});

export function firstSide(websites:Website[], preferred=0):SideSelection {
 const site=websites.find(w=>w.id===preferred&&w.views.length>0)||websites.find(w=>w.views.length>0);
 if(!site)return {website_id:0,store_id:0};
 return {website_id:site.id,store_id:site.views.find(v=>v.id===site.default_store_id)?.id||site.views[0].id};
}
export function changedWebsite(websites:Website[], websiteId:number, current:SideSelection):SideSelection {
 const site=websites.find(w=>w.id===websiteId);
 return {...current,website_id:websiteId,store_id:site?.views[0]?.id||0};
}
function sideView(websites:Website[], side:SideSelection) {
 const website=websites.find(w=>w.id===side.website_id);
 return {website,view:website?.views.find(v=>v.id===side.store_id)};
}
function shownValue(value:string|null, present:boolean):React.ReactNode {
 if(!present)return <em>Texte absent de cette Store View</em>;
 if(value===null)return <em>Sans traduction : texte original affiché</em>;
 if(value==='')return <em>Vide (volontaire)</em>;
 return value;
}
function classifyError(message:string):Phase {
 if(/index.*(absent|indisponible|obsolete|unavailable)|no.*index/i.test(message))return 'index-unavailable';
 if(/quota|temporary storage|snapshot.*(size|limit)|capacity|256 MiB|64 MiB/i.test(message))return 'capacity-reached';
 if(/permission|unauthori[sz]ed|access denied|ACL|forbidden/i.test(message))return 'permission-denied';
 return /périmée|expired|context changed|stale|invalid comparison|invalid token|not found|generation/i.test(message)?'stale':'failed';
}
function SidePicker({label,websites,selection,onChange,disabled,info}:{label:'A'|'B';websites:Website[];selection:SideSelection;onChange:(v:SideSelection)=>void;disabled:boolean;info:SideInfo|null}) {
 const {website,view}=sideView(websites,selection);
 return <fieldset className="tm-box tm-compare-side" disabled={disabled}>
  <legend className="admin__field-label">Store View {label}</legend>
  <div className="tm-compare-fields">
   <Field label="Website"><select className="admin__control-select" aria-label={'Website '+label} value={selection.website_id} onChange={e=>onChange(changedWebsite(websites,Number(e.target.value),selection))}>{websites.map(w=><option key={w.id} value={w.id}>{w.name}</option>)}</select></Field>
   <Field label="Store View"><select className="admin__control-select" aria-label={'Store View '+label} value={selection.store_id} onChange={e=>onChange({...selection,store_id:Number(e.target.value)})}>{website?.views.map(v=><option key={v.id} value={v.id}>{v.name} · {v.locale}</option>)}</select></Field>
  </div>
  <p className="admin__field-note">Langue : {view?.locale||'—'} · Thème : {view?.theme_chain?.map(t=>t.code).join(' → ')||'indisponible'}{info&&` · lu ${info.read_mode==='indexed'?'depuis l’index':'depuis les fichiers'}`}</p>
 </fieldset>;
}
function ExplainSide({label,value}:{label:'A'|'B';value:DetailSide}) {
 return <section className="tm-box tm-compare-evidence" aria-label={'Preuves '+label}>
  <h3>Store View {label}</h3>
  <p><strong>Texte affiché :</strong> {shownValue(value.effective_value,value.inventory_present)}</p>
  <p><strong>État :</strong> {labels[value.status]||value.status} · <strong>Surcharge :</strong> {value.override_active?`active (révision ${value.override_revision??'—'})`:'aucune'}</p>
  <p><strong>Sans surcharge, PHP :</strong> {value.native_php??'—'}<br/><strong>JavaScript :</strong> {value.native_js??'—'}{!value.js_available&&' (fichier non déployé)'}</p>
  <p><strong>Source principale :</strong> {value.primary_source||'—'}</p>
  <p className="admin__field-note">{value.source_explanation||value.provenance_note}</p>
  {value.sources.length?<details className="tm-details"><summary>Toutes les sources ({value.sources.length})</summary><ol>{value.sources.map((s,i)=><li key={i}><strong>{s.module||s.category||'Source'}</strong> · {s.stage||'étape inconnue'}{s.order!=null&&<> · ordre {s.order}</>}{s.effective===true&&<> · retenue</>}{s.path&&<code>{s.path}{s.line!=null&&':'+s.line}</code>}<div>{s.value==null?'—':s.value===''?<em>Vide</em>:s.value}</div></li>)}</ol></details>:<p>Aucune source détaillée pour cette Store View.</p>}
 </section>;
}

/** Read-only UI: all comparisons are bound to an explicit A/B snapshot token. */
export function ComparePanel({websites,api}:{websites:Website[];api:Api}) {
 const [a,setA]=useState<SideSelection>(()=>firstSide(websites));
 const [b,setB]=useState<SideSelection>(()=>{
  const first=firstSide(websites);
  const all=websites.flatMap(w=>w.views.map(v=>({website_id:w.id,store_id:v.id})));
  return all.find(v=>v.website_id===first.website_id&&v.store_id!==first.store_id)||all.find(v=>v.store_id!==first.store_id)||first;
 });
 const [prepared,setPrepared]=useState<Prepared|null>(null),[phase,setPhase]=useState<Phase>('unprepared');
 const [error,setError]=useState(''),[pageData,setPageData]=useState<ComparisonPage|null>(null),[loading,setLoading]=useState(false);
 const [filters,setFilters]=useState<CompareFilters>(freshFilters),[search,setSearch]=useState(''),[page,setPage]=useState(1),[size,setSize]=useState(50);
 const [sort,setSort]=useState('phrase'),[direction,setDirection]=useState<'ASC'|'DESC'>('ASC');
 const [density,setDensity]=useState<Density>('comfortable');
 const [displayColumns,setDisplayColumns]=useState({differences:true,explanation:true});
 const [preferencesRevision,setPreferencesRevision]=useState(0);
 const [preferencesReady,setPreferencesReady]=useState(false),[preferencesBusy,setPreferencesBusy]=useState(false);
 const [preferencesNotice,setPreferencesNotice]=useState(''),[preferencesConflict,setPreferencesConflict]=useState(false),[preferencesResetRequired,setPreferencesResetRequired]=useState(false);

 const [detail,setDetail]=useState<CompareDetail|null>(null),[detailBusy,setDetailBusy]=useState(false);
 const sequence=useRef(0),prepareAbort=useRef<AbortController|null>(null),detailAbort=useRef<AbortController|null>(null),detailOrigin=useRef<HTMLButtonElement|null>(null),dialogRef=useRef<HTMLDivElement|null>(null);
 const applyPreferences=(record:PreferencesResponse)=>{
  if(record.schema_version!==1)throw new Error('Version des préférences non prise en charge.');
  const p=record.preferences;
  setDensity(p.density);setSize(p.page_size);setSort(p.sort);setDirection(p.direction);
  setFilters({...freshFilters(),axes:p.axes});setSearch('');setDisplayColumns(p.columns);setPage(1);
  setPreferencesRevision(record.revision);setPreferencesConflict(false);setPreferencesReady(true);
  setPreferencesResetRequired(record.reset_required===true);
 };
 const readPreferences=async()=>{
  setPreferencesBusy(true);
  try{const data=await api<PreferencesResponse>('displayPreferencesGet');applyPreferences(data);setPreferencesNotice(data.reset_required?'Préférences incompatibles : réinitialisez-les pour pouvoir les enregistrer.':'Préférences actualisées.');}
  catch(e){setPreferencesNotice('Lecture des préférences impossible : '+(e as Error).message);}
  finally{setPreferencesBusy(false);}
 };
 useEffect(()=>{
  let active=true;
  api<PreferencesResponse>('displayPreferencesGet').then(r=>{if(active){applyPreferences(r);setPreferencesNotice(r.reset_required?'Préférences incompatibles : réinitialisez-les pour pouvoir les enregistrer.':'');}})
   .catch(e=>{if(active)setPreferencesNotice('Préférences non chargées : '+(e as Error).message);})
   .finally(()=>{if(active)setPreferencesReady(true);});
  return()=>{active=false;};
 },[]);
 const currentPreferences=():DisplayPreferences=>({density,page_size:size,sort,direction,axes:filters.axes,columns:displayColumns});
 async function persistPreferences(reset=false){
  if(preferencesBusy||!preferencesReady||(!reset&&preferencesResetRequired))return;
  setPreferencesBusy(true);setPreferencesNotice('');
  try{
   const result=await api<PreferencesResponse>(reset?'displayPreferencesReset':'displayPreferencesSave',
    {request:reset?{schema_version:1,revision:preferencesRevision}:{schema_version:1,revision:preferencesRevision,preferences:currentPreferences()}});
   applyPreferences(result);setPreferencesNotice(reset?'Préférences réinitialisées.':'Préférences enregistrées pour cet administrateur.');
  }catch(e){const message=(e as Error).message;setPreferencesConflict(/another tab|revision|conflit|changed/i.test(message));setPreferencesNotice('Enregistrement impossible : '+message);}
  finally{setPreferencesBusy(false);}
 }

 const change=(side:'a'|'b',value:SideSelection)=>{
  prepareAbort.current?.abort();detailAbort.current?.abort();sequence.current++;
  setPrepared(null);setPageData(null);setDetail(null);setError('');setPhase('unprepared');setPage(1);
  (side==='a'?setA:setB)(value);
 };
 useEffect(()=>()=>{sequence.current++;prepareAbort.current?.abort();detailAbort.current?.abort();},[]);
 async function prepare() {
  if(!a.store_id||!b.store_id)return;
  prepareAbort.current?.abort();detailAbort.current?.abort();const abort=new AbortController();prepareAbort.current=abort;
  const rev=++sequence.current;setPrepared(null);setPageData(null);setDetail(null);setError('');setPhase('preparing');
  try{
   // The server requires an explicit mode per side: take the index only where it is verified.
   const side=async(s:SideSelection)=>({...s,mode:readFrom(await api<IndexInfo>('indexState',{request:{...s,area:'frontend'}},undefined,abort.signal))});
   const request={a:await side(a),b:await side(b)};
   const result=await api<Prepared>('comparePrepare',{request},undefined,abort.signal);
   if(rev!==sequence.current||abort.signal.aborted)return;
   setPrepared(result);setPhase('ready');setPage(1);
  }catch(e){if(rev===sequence.current&&!abort.signal.aborted){const message=(e as Error).message;setError(message);setPhase(classifyError(message));}}
 }
 function resetDisplay(){setFilters(freshFilters());setSearch('');setSort('phrase');setDirection('ASC');setPage(1);setSize(50);setDensity('comfortable');setDisplayColumns({differences:true,explanation:true});setDetail(null);}
 function setFilter<K extends keyof CompareFilters>(key:K,value:CompareFilters[K]){setFilters(f=>({...f,[key]:value}));setPage(1);}
 useEffect(()=>{
  if(!prepared)return;
  const abort=new AbortController();const rev=sequence.current;setLoading(true);setPageData(null);
  api<ComparisonPage>('comparePage',{token:prepared.token,request:{page,size,sort,direction,filters}},undefined,abort.signal)
   .then(result=>{if(rev===sequence.current&&!abort.signal.aborted){setPageData(result);setError('');}})
   .catch(e=>{if(rev!==sequence.current||abort.signal.aborted)return;const message=(e as Error).message;setError(message);if(classifyError(message)==='stale'){setPrepared(null);setPhase('stale');setPageData(null);}})
   .finally(()=>{if(!abort.signal.aborted&&rev===sequence.current)setLoading(false);});
  return()=>abort.abort();
 },[prepared,page,size,sort,direction,filters]);
 async function openDetail(row:CompareRow,event:React.MouseEvent<HTMLButtonElement>){
  if(!prepared)return;
  detailOrigin.current=event.currentTarget;detailAbort.current?.abort();const abort=new AbortController();detailAbort.current=abort;
  const rev=sequence.current;setDetailBusy(true);setError('');
  try{const result=await api<CompareDetail>('compareDetail',{token:prepared.token,key_hash:row.key_hash,phrase:row.phrase},undefined,abort.signal);
   if(rev===sequence.current&&!abort.signal.aborted)setDetail(result);
  }catch(e){if(rev!==sequence.current||abort.signal.aborted)return;const message=(e as Error).message;setError(message);if(classifyError(message)==='stale'){setPrepared(null);setPhase('stale');setPageData(null);}}
  finally{if(rev===sequence.current&&!abort.signal.aborted)setDetailBusy(false);}
 }
 function closeDetail(){detailAbort.current?.abort();setDetail(null);detailOrigin.current?.focus();}
 useEffect(()=>{if(!detail)return;const onKey=(e:KeyboardEvent)=>{
  if(e.key==='Escape'){e.preventDefault();closeDetail();return;}
  if(e.key==='Tab'&&dialogRef.current){const elements=Array.from(dialogRef.current.querySelectorAll<HTMLElement>('button:not(:disabled),[href],input:not(:disabled),select:not(:disabled),[tabindex]:not([tabindex="-1"])'));
   const first=elements[0],last=elements[elements.length-1];if(!first||!last)return;
   if(e.shiftKey&&document.activeElement===first){e.preventDefault();last.focus();}
   else if(!e.shiftKey&&document.activeElement===last){e.preventDefault();first.focus();}
  }
 };window.addEventListener('keydown',onKey);return()=>window.removeEventListener('keydown',onKey);},[detail]);
 const av=sideView(websites,a).view,bv=sideView(websites,b).view;
 const pages=Math.max(1,Math.ceil((pageData?.total||0)/size));
 return <section className={"tm-panel tm-compare tm-density-"+density} aria-label="Comparateur de Store Views">
  <h2>Comparer deux Store Views</h2><p className="admin__field-note">Lecture seule : aucune traduction n’est modifiée ici.</p>
  <div className="tm-compare-pair"><SidePicker label="A" websites={websites} selection={a} onChange={v=>change('a',v)} disabled={phase==='preparing'} info={prepared?.a||null}/><SidePicker label="B" websites={websites} selection={b} onChange={v=>change('b',v)} disabled={phase==='preparing'} info={prepared?.b||null}/></div>
  {a.store_id===b.store_id&&a.website_id===b.website_id&&<Message kind="notice">Vous comparez la même Store View avec elle-même.</Message>}
  {!prepared&&av&&bv&&av.locale!==bv.locale&&<Message kind="notice">Langues différentes ({av.locale} et {bv.locale}) : il est normal que les textes diffèrent.</Message>}
  <div className="tm-actions"><button className="action-primary" disabled={!a.store_id||!b.store_id||phase==='preparing'} onClick={prepare}>Comparer</button><button className="action-default" disabled={phase==='preparing'} onClick={()=>{const oldA=a;change('a',b);setB(oldA);}}>Inverser A et B</button>{phase==='preparing'&&<><progress aria-label="Lecture de A puis de B"/><span role="status">Lecture de A, puis de B…</span><button className="action-default" onClick={()=>{prepareAbort.current?.abort();sequence.current++;setPhase('unprepared');setError('Préparation interrompue.');}}>Annuler l’attente</button></>}</div>
  {error&&<Message kind="error" onClose={()=>setError('')}>{error}</Message>}
  {preferencesNotice&&<Message kind={preferencesConflict||preferencesResetRequired?'warning':'notice'} onClose={()=>setPreferencesNotice('')}>{preferencesNotice}{preferencesConflict?' Rechargez les préférences avant de les enregistrer à nouveau.':''}</Message>}
  {!prepared&&phase!=='preparing'&&<div className="tm-empty" role="status">{phase==='stale'?'Cette comparaison a expiré. Relancez-la.':phase==='failed'?'La comparaison a échoué. Relancez-la.':phase==='index-unavailable'?'Un index vient de changer. Relancez la comparaison.':phase==='capacity-reached'?'Stockage temporaire plein : supprimez les fichiers expirés dans Maintenance.':phase==='permission-denied'?'Accès refusé : vérifiez vos autorisations administrateur.':'Choisissez deux Store Views, puis cliquez sur « Comparer ».'}</div>}
  {prepared&&<>
   {prepared.warnings.map(w=><Message key={w} kind="warning">{w}</Message>)}
   <div className="tm-toolbar"><form role="search" onSubmit={e=>{e.preventDefault();setFilter('q',search);}}><input className="admin__control-text" aria-label="Rechercher dans la comparaison" placeholder="Texte original ou traduction…" maxLength={256} value={search} onChange={e=>setSearch(e.target.value)}/><button className="action-default">Rechercher</button></form></div>
   <fieldset className="tm-axes"><legend className="admin__field-label">Montrer les textes qui diffèrent par :</legend>{axes.map(axis=><label key={axis}><input type="checkbox" aria-label={'Différence '+axisLabels[axis]} checked={filters.axes.includes(axis)} onChange={e=>setFilter('axes',e.target.checked?[...filters.axes,axis]:filters.axes.filter(x=>x!==axis))}/>{axisLabels[axis]} ({pageData?.counts[axis]??'…'})</label>)}{!filters.axes.length&&<span className="admin__field-note">Aucun critère : tous les textes sont affichés.</span>}</fieldset>
   <details className="tm-details"><summary>Filtres, tri et affichage</summary>
    <div className="tm-fields"><Field label="Type"><select className="admin__control-select" value={filters.kind} onChange={e=>setFilter('kind',e.target.value)}><option value="">Tous</option>{['php','js','mixed'].map(k=><option key={k} value={k}>{kinds[k]}</option>)}</select></Field>{(['a','b'] as const).map(side=><React.Fragment key={side}><Field label={'État '+side.toUpperCase()}><select className="admin__control-select" value={filters[sideFilterKeys[side].status]} onChange={e=>setFilter(sideFilterKeys[side].status,e.target.value)}><option value="">Tous</option>{['available','missing','identical','empty','overridden','absent'].map(k=><option key={k} value={k}>{labels[k]}</option>)}</select></Field><Field label={'Source '+side.toUpperCase()}><input className="admin__control-text" maxLength={256} placeholder="Module ou fichier" value={filters[sideFilterKeys[side].source]} onChange={e=>setFilter(sideFilterKeys[side].source,e.target.value)}/></Field></React.Fragment>)}</div>
    <div className="tm-fields"><Field label="Trier par"><select className="admin__control-select" aria-label="Tri comparaison" value={sort} onChange={e=>{setSort(e.target.value);setPage(1);}}><option value="phrase">Texte original</option><option value="value_a">Valeur A</option><option value="value_b">Valeur B</option><option value="difference">Différences</option></select></Field><Field label="Ordre"><select className="admin__control-select" aria-label="Ordre comparaison" value={direction} onChange={e=>{setDirection(e.target.value as 'ASC'|'DESC');setPage(1);}}><option value="ASC">Croissant</option><option value="DESC">Décroissant</option></select></Field><Field label="Densité"><select className="admin__control-select" aria-label="Densité de la comparaison" value={density} onChange={e=>setDensity(e.target.value as Density)}><option value="comfortable">Confortable</option><option value="compact">Compacte</option></select></Field>
     <label className="tm-check"><input type="checkbox" checked={displayColumns.differences} onChange={e=>setDisplayColumns(x=>({...x,differences:e.target.checked}))}/>Colonne Différences</label><label className="tm-check"><input type="checkbox" checked={displayColumns.explanation} onChange={e=>setDisplayColumns(x=>({...x,explanation:e.target.checked}))}/>Colonne Explication</label></div>
    <div className="tm-actions"><button className="action-default" disabled={!preferencesReady||preferencesBusy||preferencesResetRequired} onClick={()=>persistPreferences()}>Enregistrer mon affichage</button><button className="action-tertiary" onClick={resetDisplay}>Affichage par défaut</button><button className="action-tertiary" disabled={preferencesBusy} onClick={readPreferences}>Recharger les préférences</button><button className="action-tertiary" disabled={!preferencesReady||preferencesBusy} onClick={()=>persistPreferences(true)}>Réinitialiser mes préférences enregistrées</button></div>
   </details>
   <div className="tm-grid-top"><strong role="status">{loading||!pageData?'Chargement…':`${count(pageData.total,'texte')} sur ${pageData.unfiltered_total.toLocaleString('fr-CH')}`}</strong><Pager label="Pages du comparateur" page={page} pages={pages} busy={loading} onPage={setPage} size={size} onSize={n=>{setSize(n);setPage(1);}}/></div>
   <div className="tm-table-wrap" aria-busy={loading}><table className="data-grid tm-compare-table"><thead><tr><th>Texte original</th><th>Valeur A · {av?.code||a.store_id}</th><th>Valeur B · {bv?.code||b.store_id}</th>{displayColumns.differences&&<th>Différences</th>}{displayColumns.explanation&&<th>Explication</th>}</tr></thead><tbody>{pageData?.items.map(row=><tr key={row.key_hash}><td><span className="tm-clamp">{row.phrase}</span></td>{(['a','b'] as const).map(side=><td key={side}><span className="tm-clamp">{shownValue(row[side].effective_value,row[side].inventory_present)}</span>{row[side].inventory_present&&<small>{kinds[row[side].kind]||row[side].kind} · {labels[row[side].status]||row[side].status}</small>}</td>)}{displayColumns.differences&&<td>{axes.filter(axis=>row.differences[axis]).map(axis=>axisLabels[axis]).join(', ')||'Aucune'}</td>}{displayColumns.explanation&&<td><button className="action-tertiary" aria-label={'Expliquer '+row.phrase} disabled={detailBusy} onClick={e=>openDetail(row,e)}>Expliquer</button></td>}</tr>)}{!loading&&pageData?.items.length===0&&<tr><td colSpan={3+Number(displayColumns.differences)+Number(displayColumns.explanation)}>Aucun texte ne correspond à ces filtres.</td></tr>}</tbody></table></div>
  </>}
  {detail&&<><div className="modals-overlay" onClick={closeDetail}/><div ref={dialogRef} role="dialog" aria-modal="true" aria-label="Pourquoi cette traduction ?" className="modal-popup _show tm-popup"><div className="modal-inner-wrap"><header className="modal-header"><h1 className="modal-title">Pourquoi cette traduction ?</h1><button autoFocus className="action-close" aria-label="Fermer (Échap)" title="Fermer (Échap)" onClick={closeDetail}/></header><div className="modal-content"><div className="tm-box tm-phrase">{detail.phrase.trim()}</div><div className="tm-compare-pair"><ExplainSide label="A" value={detail.a}/><ExplainSide label="B" value={detail.b}/></div><p className="admin__field-note">Les sources sont observées ; la priorité n’est indiquée que lorsqu’elle est prouvée.</p></div></div></div></>}
 </section>;
}
