import React,{useEffect,useState} from 'react';
import {Message,Pager} from './common';
import {count,server,t} from './i18n';
type Dormant={total:number;page:number;size:number;items:{id:number;phrase:string;value:string;area:string|null;store:string|null;locale:string|null;theme:string|null}[]};
type Props={api:<T>(op:string,args?:Record<string,unknown>)=>Promise<T>;revision:string};
/** Overrides left behind by a Store View that changed theme or language. */
export function DormantNotice({api,revision}:Props){
 const [data,setData]=useState<Dormant|null>(null),[page,setPage]=useState(1),[open,setOpen]=useState(false),[error,setError]=useState('');
 useEffect(()=>{let on=true;api<Dormant>('dormantOverrides',{page}).then(d=>{if(on){setData(d);setError('');}}).catch(e=>{if(on)setError(e.message);});return()=>{on=false;};},[page,revision]);
 if(error)return <Message kind="error">{server(error)}</Message>;
 if(!data?.total)return null;
 return <><Message kind="warning">{count(data.total,'%1 override is not applied: it was saved for another theme or language than the current one.','%1 overrides are not applied: they were saved for another theme or language than the current one.')} <button type="button" className="action-default" aria-expanded={open} onClick={()=>setOpen(!open)}>{open?t('Hide the list'):t('Show the list')}</button></Message>
 {open&&<section className="tm-box" aria-label={t('Overrides not applied')}><p className="admin__field-note">{t('They stay stored. They apply again if the Store View returns to this theme and language.')}</p>
  <div className="tm-table-wrap"><table className="data-grid"><thead><tr>{[t('Store View'),t('Language'),t('Theme'),t('Original text'),t('Translation')].map(h=><th key={h}>{h}</th>)}</tr></thead><tbody>{data.items.map(i=><tr key={i.id}>{i.area===null?<td colSpan={3}><em>{t('Deleted Store View, theme or language')}</em></td>:<><td>{i.area==='adminhtml'?t('Admin panel'):i.store}</td><td>{i.locale}</td><td>{i.theme}</td></>}<td><span className="tm-clamp">{i.phrase}</span></td><td>{i.value===''?<em>{t('Intentionally empty')}</em>:<span className="tm-clamp">{i.value}</span>}</td></tr>)}</tbody></table></div>
  <Pager label={t('Pages of the overrides not applied')} page={data.page} pages={Math.max(1,Math.ceil(data.total/data.size))} onPage={setPage}/></section>}</>;
}
