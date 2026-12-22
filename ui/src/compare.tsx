import React, {useEffect, useRef, useState} from 'react';
import './compare.css';

type View = {id:number; code:string; name:string; group:string; locale:string; theme_chain?:{id:number;code:string}[]};
type Website = {id:number; name:string; default_store_id:number; views:View[]};
type Mode = 'direct'|'indexed';
type SideSelection = {website_id:number;store_id:number;mode:Mode};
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
 if(!site)return {website_id:0,store_id:0,mode:'direct'};
 return {website_id:site.id,store_id:site.views.find(v=>v.id===site.default_store_id)?.id||site.views[0].id,mode:'direct'};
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
 if(!present)return <em>Clé absente de l’inventaire</em>;
 if(value===null)return <em>Valeur absente · repli sur la clé source</em>;
 if(value==='')return <em>Valeur vide explicite</em>;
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
 return <fieldset className="tm-compare-side" disabled={disabled}>
  <legend>Source {label}</legend>
  <div className="tm-compare-fields">
   <label>Website {label}<select aria-label={'Website '+label} value={selection.website_id} onChange={e=>onChange(changedWebsite(websites,Number(e.target.value),selection))}>{websites.map(w=><option key={w.id} value={w.id}>{w.name}</option>)}</select></label>
   <label>Store View {label}<select aria-label={'Store View '+label} value={selection.store_id} onChange={e=>onChange({...selection,store_id:Number(e.target.value)})}>{website?.views.map(v=><option key={v.id} value={v.id}>{v.code} · {v.name} ({v.locale})</option>)}</select></label>
   <label>Lecture {label}<select aria-label={'Lecture '+label} value={selection.mode} onChange={e=>onChange({...selection,mode:e.target.value as Mode})}><option value="direct">Direct · sources actuelles</option><option value="indexed">Index · existant uniquement</option></select></label>
  </div>
  <p className="tm-muted">Locale configurée : <strong>{view?.locale||'—'}</strong> · Thèmes : {view?.theme_chain?.map(t=>t.code).join(' → ')||'indisponibles'}</p>
  {info&&<p className="tm-compare-ready">Préparée · mode {info.read_mode} · génération {info.generation||'non indexée'} · locale {info.scope.locale||'—'}</p>}
 </fieldset>;
}
function ExplainSide({label,value}:{label:'A'|'B';value:DetailSide}) {
 return <section className="tm-compare-evidence" aria-label={'Preuves '+label}>
  <h4>Côté {label}</h4>
  <p><strong>Traduction effective :</strong> {shownValue(value.effective_value,value.inventory_present)}</p>
  <p><strong>Inventaire :</strong> {value.inventory_present?'clé détectée':'clé absente'} · <strong>Définition :</strong> {value.has_definition?'présente':'absente'} · <strong>Surcharge :</strong> {value.override_active?'active':'non active'}</p>
  <p><strong>PHP natif :</strong> {value.native_php??'—'} · <strong>JS natif :</strong> {value.native_js??'—'} · <strong>JS déployé :</strong> {value.js_available?'oui':'non'}</p>
  <p><strong>Révision override :</strong> {value.override_revision??'—'} · <strong>Source principale déclarée :</strong> {value.primary_source||'—'}</p>
  <p className="tm-muted">{value.source_explanation||value.provenance_note}</p>
  {value.sources.length?<ol className="tm-compare-sources">{value.sources.map((s,i)=><li key={i}><strong>{s.module||s.category||'Source'}</strong> · {s.stage||'étape inconnue'}{s.path&&<> · <code>{s.path}</code></>}{s.line!=null&&<>:{s.line}</>}{s.order!=null&&<> · ordre {s.order}</>}{s.effective===true&&<> · signalée effective</>}<div>Valeur observée : {s.value===null||s.value===undefined?'—':s.value===''?'(vide explicite)':s.value}</div></li>)}</ol>:<p>Aucune provenance détaillée disponible pour ce côté.</p>}
 </section>;
}

/** Read-only UI: all comparisons are bound to an explicit A/B snapshot token. */
export function ComparePanel({websites,api,canIndex,onClose,onOperations}:{websites:Website[];api:Api;canIndex:boolean;onClose:()=>void;onOperations:()=>void}) {
 const [a,setA]=useState<SideSelection>(()=>firstSide(websites));
 const [b,setB]=useState<SideSelection>(()=>{
  const first=firstSide(websites);
  const all=websites.flatMap(w=>w.views.map(v=>({website_id:w.id,store_id:v.id,mode:'direct' as Mode})));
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

 const [detail,setDetail]=useState<CompareDetail|null>(null),[detailBusy,setDetailBusy]=useState(false),[indexNotice,setIndexNotice]=useState('');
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
  try{const data=await api<PreferencesResponse>('displayPreferencesGet');applyPreferences(data);setPreferencesNotice(data.reset_required?'Préférences incompatibles : réinitialisation explicite nécessaire.':'Préférences actualisées.');}
  catch(e){setPreferencesNotice('Lecture des préférences impossible : '+(e as Error).message);}
  finally{setPreferencesBusy(false);}
 };
 useEffect(()=>{
  let active=true;
  api<PreferencesResponse>('displayPreferencesGet').then(r=>{if(active){applyPreferences(r);setPreferencesNotice(r.reset_required?'Préférences incompatibles : réinitialisation explicite nécessaire.':'');}})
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
  setPrepared(null);setPageData(null);setDetail(null);setError('');setIndexNotice('');setPhase('unprepared');setPage(1);
  (side==='a'?setA:setB)(value);
 };
 useEffect(()=>()=>{sequence.current++;prepareAbort.current?.abort();detailAbort.current?.abort();},[]);
 async function prepare() {
  if(!a.store_id||!b.store_id)return;
  prepareAbort.current?.abort();detailAbort.current?.abort();const abort=new AbortController();prepareAbort.current=abort;
  const rev=++sequence.current;setPrepared(null);setPageData(null);setDetail(null);setError('');setIndexNotice('');setPhase('preparing');
  try{
   const result=await api<Prepared>('comparePrepare',{request:{a,b}},undefined,abort.signal);
   if(rev!==sequence.current||abort.signal.aborted)return;
   setPrepared(result);setPhase('ready');setPage(1);
  }catch(e){if(rev===sequence.current&&!abort.signal.aborted){const message=(e as Error).message;setError(message);setPhase(classifyError(message));}}
 }
 async function indexSide(label:'A'|'B', selection:SideSelection){
  if(!canIndex)return;setError('');setIndexNotice('');
  try{const result=await api<{job_id:number}>('prepareWorkspace',{request:{website_id:selection.website_id,store_id:selection.store_id,area:'frontend',controller_module:'',index_module:'',forced_locales:[],mode:'index'}});
   sequence.current++;detailAbort.current?.abort();setPrepared(null);setPageData(null);setDetail(null);setPhase('unprepared');
   setIndexNotice(`Indexation du côté ${label} planifiée : tâche #${result.job_id}. Attendez sa fin dans Opérations, puis repréparez la comparaison.`);
  }catch(e){setError((e as Error).message);}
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
 return <section className={"tm-panel tm-compare tm-density-"+density} aria-label="Comparateur multistore">
  <div className="tm-compare-heading"><div><p className="tm-eyebrow">COMPARAISON / LECTURE SEULE</p><h2>Comparer deux Store Views</h2><p>Deux périmètres explicites, sans indexation automatique ni modification des traductions.</p></div><button onClick={onClose}>Retour à Explorer</button></div>
  <div className="tm-compare-pair"><SidePicker label="A" websites={websites} selection={a} onChange={v=>change('a',v)} disabled={phase==='preparing'} info={prepared?.a||null}/><SidePicker label="B" websites={websites} selection={b} onChange={v=>change('b',v)} disabled={phase==='preparing'} info={prepared?.b||null}/></div>
  {a.store_id===b.store_id&&a.website_id===b.website_id&&<p className="tm-muted">Diagnostic : vous comparez la même Store View avec elle-même.</p>}
  {av&&bv&&av.locale!==bv.locale&&<p className="tm-compare-warning">Locales différentes ({av.locale} / {bv.locale}) : une différence textuelle ne signifie pas qu'une traduction est incorrecte.</p>}
  <div className="tm-actions"><button className="primary" disabled={!a.store_id||!b.store_id||phase==='preparing'} onClick={prepare}>Préparer la comparaison</button><button disabled={phase==='preparing'} onClick={()=>{const oldA=a;change('a',b);setB(oldA);}}>Inverser A/B</button><button onClick={resetDisplay}>Affichage par défaut (local)</button>{canIndex&&<>{(['A','B'] as const).map((label)=><button key={label} disabled={phase==='preparing'} onClick={()=>indexSide(label,label==='A'?a:b)}>Indexer {label} explicitement</button>)}</>}{phase==='preparing'&&<><progress aria-label="Préparation A puis B"/><span role="status">Lecture séquentielle A puis B ; les deux étapes serveur ne publient pas de progression intermédiaire.</span><button onClick={()=>{prepareAbort.current?.abort();sequence.current++;setPhase('unprepared');setError('Préparation interrompue côté navigateur.');}}>Annuler l’attente</button></>}</div>
  <div className="tm-compare-preferences" aria-label="Préférences du comparateur">
   <label>Densité<select aria-label="Densité de la comparaison" value={density} onChange={e=>setDensity(e.target.value as Density)}><option value="comfortable">Confortable</option><option value="compact">Compacte</option></select></label>
   <label><input type="checkbox" checked={displayColumns.differences} onChange={e=>setDisplayColumns(x=>({...x,differences:e.target.checked}))}/>Colonne différences</label>
   <label><input type="checkbox" checked={displayColumns.explanation} onChange={e=>setDisplayColumns(x=>({...x,explanation:e.target.checked}))}/>Colonne explications</label>
   <button disabled={!preferencesReady||preferencesBusy||preferencesResetRequired} onClick={()=>persistPreferences()}>Enregistrer mon affichage</button>
   <button disabled={!preferencesReady||preferencesBusy} onClick={()=>persistPreferences(true)}>Réinitialiser mes préférences enregistrées</button>
   <button disabled={preferencesBusy} onClick={readPreferences}>Recharger les préférences</button>
   {preferencesNotice&&<p className="tm-muted" role="status">{preferencesNotice}{preferencesConflict?' Les choix de cet onglet ne sont pas écrasés : rechargez avant toute nouvelle sauvegarde.':''}</p>}
  </div>
  {indexNotice&&<div className="tm-alert" role="status"><span>{indexNotice}</span><button onClick={onOperations}>Voir les opérations</button></div>}
  {error&&<div className="tm-alert error" role="alert"><span>{error}{phase==='stale'?' Les deux catalogues doivent être préparés à nouveau.':''}</span><button onClick={()=>setError('')}>Fermer</button></div>}
  {!prepared&&phase!=='preparing'&&<div className="tm-empty" role="status">{phase==='stale'?'Comparaison périmée. Préparez les deux côtés à nouveau.':phase==='failed'?'La préparation a échoué. Vérifiez les modes et les indices demandés.':phase==='index-unavailable'?'Index absent ou obsolète : lancez explicitement une indexation pour le côté concerné, ou choisissez le mode Direct.':phase==='capacity-reached'?'Stockage temporaire saturé : libérez les anciens instantanés ou réduisez le périmètre.':phase==='permission-denied'?'Accès refusé : vérifiez les autorisations administrateur.':'Choisissez les deux Store Views et leurs modes de lecture, puis préparez la comparaison.'}</div>}
  {prepared&&<>
   <div className="tm-compare-meta"><span>Comparaison privée préparée · expiration serveur annoncée : {Math.round(prepared.expires_in/60)} min</span>{prepared.warnings.map(w=><span key={w} className="tm-compare-warning">{w}</span>)}</div>
   <div className="tm-compare-toolbar"><form onSubmit={e=>{e.preventDefault();setFilter('q',search);}}><label>Clé ou valeur traduite<input aria-label="Rechercher dans la comparaison" maxLength={256} value={search} onChange={e=>setSearch(e.target.value)}/></label><button>Rechercher</button></form><fieldset><legend>Afficher les différences</legend>{axes.map(axis=><label key={axis}><input type="checkbox" aria-label={'Différence '+axisLabels[axis]} checked={filters.axes.includes(axis)} onChange={e=>setFilter('axes',e.target.checked?[...filters.axes,axis]:filters.axes.filter(x=>x!==axis))}/>{axisLabels[axis]}</label>)}</fieldset></div>
   <details className="tm-advanced"><summary>Filtres avancés</summary><div className="tm-compare-fields"><label>Type<input maxLength={256} value={filters.kind} onChange={e=>setFilter('kind',e.target.value)} placeholder="php, js, mixed…"/></label>{(['a','b'] as const).map(side=><React.Fragment key={side}><label>Statut {side.toUpperCase()}<input maxLength={256} value={filters[sideFilterKeys[side].status]} onChange={e=>setFilter(sideFilterKeys[side].status,e.target.value)}/></label><label>Provenance {side.toUpperCase()}<input maxLength={256} value={filters[sideFilterKeys[side].source]} onChange={e=>setFilter(sideFilterKeys[side].source,e.target.value)}/></label></React.Fragment>)}</div></details>
   <div className="tm-compare-summary" role="status">{loading?'Chargement des différences…':<>{pageData?.total??0} résultat(s) filtré(s) sur {pageData?.unfiltered_total??0} clé(s) · {axes.map(axis=>`${axisLabels[axis]} : ${pageData?.counts[axis]??0}`).join(' · ')}</>}</div>
   <div className="tm-compare-sort"><label>Tri<select aria-label="Tri comparaison" value={sort} onChange={e=>{setSort(e.target.value);setPage(1);}}><option value="phrase">Clé originale</option><option value="value_a">Valeur A</option><option value="value_b">Valeur B</option><option value="difference">Différences</option></select></label><label>Ordre<select aria-label="Ordre comparaison" value={direction} onChange={e=>{setDirection(e.target.value as 'ASC'|'DESC');setPage(1);}}><option value="ASC">Croissant</option><option value="DESC">Décroissant</option></select></label><label>Lignes<select aria-label="Taille page comparaison" value={size} onChange={e=>{setSize(Number(e.target.value));setPage(1);}}>{[25,50,100,200].map(n=><option key={n} value={n}>{n}</option>)}</select></label></div>
   <div className="tm-table-wrap"><table className="tm-compare-table"><thead><tr><th>Clé originale</th><th>Valeur A · {av?.code||a.store_id}</th><th>Valeur B · {bv?.code||b.store_id}</th>{displayColumns.differences&&<th>Différences</th>}{displayColumns.explanation&&<th>Explication</th>}</tr></thead><tbody>{pageData?.items.map(row=><tr key={row.key_hash}><td><span className="tm-clamp">{row.phrase}</span></td>{(['a','b'] as const).map(side=><td key={side}><span className="tm-clamp">{shownValue(row[side].effective_value,row[side].inventory_present)}</span><small>{row[side].kind} · {row[side].status}</small></td>)}{displayColumns.differences&&<td>{axes.filter(axis=>row.differences[axis]).map(axis=><span key={axis} className="tm-badge">{axisLabels[axis]}</span>)}{!axes.some(axis=>row.differences[axis])&&'Aucune'}</td>}{displayColumns.explanation&&<td><button disabled={detailBusy} onClick={e=>openDetail(row,e)}>Pourquoi cette traduction ?</button></td>}</tr>)}{!loading&&pageData?.items.length===0&&<tr><td colSpan={3+Number(displayColumns.differences)+Number(displayColumns.explanation)}>Aucune clé ne correspond à ces filtres.</td></tr>}</tbody></table></div>
   <nav className="tm-pagination" aria-label="Pages du comparateur"><button disabled={loading||page<=1} onClick={()=>setPage(p=>Math.max(1,p-1))}>Précédent</button><span>Page {page} / {pages}</span><button disabled={loading||page>=pages} onClick={()=>setPage(p=>p+1)}>Suivant</button></nav>
  </>}
  {detail&&<div className="tm-compare-dialog-backdrop"><div ref={dialogRef} role="dialog" aria-modal="true" aria-label="Pourquoi cette traduction ?" className="tm-compare-dialog"><div className="tm-compare-heading"><div><h3>Pourquoi cette traduction ?</h3><p className="tm-compare-phrase">{detail.phrase}</p></div><button autoFocus onClick={closeDetail}>Fermer</button></div><p className="tm-muted">Les sources sont observées ; l’ordre ou la priorité effective ne sont affirmés que lorsque les données les indiquent.</p><div className="tm-compare-pair"><ExplainSide label="A" value={detail.a}/><ExplainSide label="B" value={detail.b}/></div></div></div>}
 </section>;
}
