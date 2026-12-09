import {useEffect,useState} from 'react';
import {IonCard,IonCardHeader,IonCardTitle,IonCardContent,IonButton,IonInput,IonTextarea,IonSelect,IonSelectOption,IonCheckbox,IonBadge,IonSpinner,IonList,IonItem,IonLabel} from '@ionic/react';
import {api} from './api';
type Props={moduleId:string,onError:(s:string)=>void};
export function Screen({moduleId,onError}:Props){
 const [screen,setScreen]=useState<any>(null); const [busy,setBusy]=useState(false); const [view,setView]=useState('home'); const [form,setForm]=useState<Record<string,any>>({});
 async function load(m=moduleId,v=view,p:Record<string,any>={}){setBusy(true);try{const d= m==='home'?await api.get('m/api.php?a=home'):await api.module(m,v,p);setScreen(d);if(d.csrf)setForm(x=>({...x,csrf:d.csrf}));}catch(e:any){setScreen(null);onError(e.message);}finally{setBusy(false);}}
 useEffect(()=>{setView(moduleId==='media'?'library':moduleId==='admin'?'users':'home');},[moduleId]);
 useEffect(()=>{load(moduleId,moduleId==='media'?'library':moduleId==='admin'?'users':'home');},[moduleId]);
 async function act(action:any){try{if(action.kind==='view'){setView(action.v);await load(action.m||moduleId,action.v,action.p||{});}else if(action.kind==='post'){await api.action(moduleId,action.a,action.p||{});await load();}else if(action.kind==='file'){onError('Chức năng tải tệp cần được nối với DownloadManager native.');}}catch(e:any){onError(e.message);}}
 if(busy&&!screen)return <div className="center"><IonSpinner/></div>;
 if(!screen)return <div className="empty">Module này chưa có API native trên máy chủ hoặc chưa được cấu hình.</div>;
 return <div className="screen"><div className="screen-title">{screen.title||'Tổng quan'}</div>{screen.tabs&&<div className="tabs">{screen.tabs.map((t:any)=><button className={screen.active===t.v?'selected':''} key={t.v} onClick={()=>{setView(t.v);load(moduleId,t.v)}}>{t.label}</button>)}</div>}
 {(screen.blocks||[]).map((b:any,i:number)=><IonCard key={i}><IonCardHeader>{b.title&&<IonCardTitle>{b.title}</IonCardTitle>}</IonCardHeader><IonCardContent>
 {b.t==='text'&&<p>{b.text}</p>}
 {b.t==='stats'&&<div className="stats">{b.items?.map((x:any,j:number)=><div className="stat" key={j}><small>{x.l}</small><strong>{x.v}</strong></div>)}</div>}
 {b.t==='kv'&&b.items?.map((x:any,j:number)=><div className="kv" key={j}><span>{x.k}</span><b>{x.v}</b></div>)}
 {b.t==='list'&&<IonList>{(b.items||[]).map((x:any,j:number)=><IonItem key={j} button={!!x.open} onClick={()=>x.open&&act({kind:'view',v:x.open.v,m:x.open.m,p:x.open.p})}><IonLabel><h2>{x.title}</h2><p>{x.sub}</p>{x.meta&&<p>{x.meta}</p>}</IonLabel>{x.badge&&<IonBadge>{x.badge}</IonBadge>}</IonItem>)}</IonList>}
 {b.t==='table'&&<div className="table-wrap"><table><thead><tr>{b.cols?.map((c:string,j:number)=><th key={j}>{c}</th>)}</tr></thead><tbody>{b.rows?.map((r:any[],j:number)=><tr key={j}>{r.map((v:any,k:number)=><td key={k}>{String(v??'')}</td>)}</tr>)}</tbody></table></div>}
 {b.t==='actions'&&b.items?.map((a:any,j:number)=><IonButton key={j} expand="block" fill="outline" onClick={()=>act(a)}>{a.label}</IonButton>)}
 {b.t==='form'&&<div>{b.fields?.map((f:any)=><div className="field" key={f.k}><label>{f.label}</label>{f.type==='textarea'?<IonTextarea value={form[f.k]??f.value??''} onIonInput={e=>setForm(x=>({...x,[f.k]:e.detail.value}))}/>:f.type==='select'?<IonSelect value={form[f.k]??f.value} onIonChange={e=>setForm(x=>({...x,[f.k]:e.detail.value}))}>{f.options?.map((o:any)=><IonSelectOption key={o.v} value={o.v}>{o.l}</IonSelectOption>)}</IonSelect>:f.type==='bool'?<IonCheckbox checked={!!(form[f.k]??f.value)} onIonChange={e=>setForm(x=>({...x,[f.k]:e.detail.checked?1:0}))}/>:<IonInput type={f.type==='password'?'password':f.type==='number'?'number':f.type==='date'?'date':'text'} value={form[f.k]??f.value??''} onIonInput={e=>setForm(x=>({...x,[f.k]:e.detail.value}))}/>}</div>)}<IonButton expand="block" onClick={()=>act(b.submit)}>{b.submit?.label||'Gửi'}</IonButton></div>}
 {b.t==='images'&&<p>Danh sách hình ảnh được cung cấp qua API media.</p>}
 </IonCardContent></IonCard>)}</div>;
}
