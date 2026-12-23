type Config={endpoint:string;download:string;locale:string;i18n:Record<string,string>};
export const host=document.getElementById('del001-translation-manager')!;
export const config:Config=JSON.parse(host.dataset.config!);
const tag=config.locale.replace(/_/g,'-'),plural=new Intl.PluralRules(tag);
/** Source texts are English and listed in i18n/en_US.csv. %1, %2… stand for the arguments. */
export const t=(text:string,...args:(string|number)[])=>(config.i18n[text]??text).replace(/%(\d)/g,(all,n)=>String(args[Number(n)-1]??all));
/** Server messages arrive in English, either fixed or as "Fixed text: detail". */
export const server=(message:string)=>{const at=message.indexOf(': ');return at<0||message in config.i18n?t(message):t(message.slice(0,at)+': %1',message.slice(at+2));};
export const num=(n:number)=>n.toLocaleString(tag);
export const count=(n:number,one:string,many:string)=>t(plural.select(n)==='one'?one:many,num(n));
