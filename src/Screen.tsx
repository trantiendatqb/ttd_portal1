import {useEffect,useState} from 'react';
import {
 IonCard,IonCardHeader,IonCardTitle,IonCardContent,IonButton,IonInput,IonTextarea,IonSelect,IonSelectOption,
 IonCheckbox,IonBadge,IonSpinner,IonList,IonItem,IonLabel,IonNote
} from '@ionic/react';
import {api,portalBase} from './api';

type Props={moduleId:string;kind:'home'|'api'|'module';endpoint?:string;refreshKey:number;onError:(s:string)=>void;onNavigate:(m:string)=>void};
type Action={label?:string;kind?:string;a?:string;v?:string;m?:string;p?:Record<string,any>;confirm?:string;danger?:boolean;path?:string;name?:string};
const titles:Record<string,string>={home:'Tổng quan',mail:'Thư',tasks:'Công việc',cal:'Lịch',chat:'Trò chuyện',notices:'Thông báo',attendance:'Chấm công',it:'Hỗ trợ CNTT',directory:'Danh bạ',exec:'Ban điều hành',hr:'Nhân sự',acct:'Kế toán',media:'Media',lookup:'Tra cứu',dangbo:'Đảng bộ',admin:'Quản trị',profile:'Hồ sơ'};
export function Screen({moduleId,kind,endpoint,refreshKey,onError,onNavigate}:Props){
 const [data,setData]=useState<any>(null);const [busy,setBusy]=useState(false);const [view,setView]=useState('home');
 const [params,setParams]=useState<Record<string,any>>({});const [form,setForm]=useState<Record<string,any>>({});
 async function load(m=moduleId,v=view,p=params){
  setBusy(true);
  try{
   let d:any;
   if(kind==='home'||m==='home') d=await api.get('m/api.php?a=home');
   else if(kind==='api'){
    if(m==='mail') d=await api.get('m/api.php?a=mail_list&box=inbox');
    else if(m==='tasks') d=await api.get('api/tasks.php');
    else if(m==='chat') d=await api.get('api/team_chat.php');
    else d=await api.get(endpoint||'m/api.php?a=notices');
   } else d=await api.module(m,v,p);
   setData(d);
  }catch(e:any){setData(null);onError(e.message||'Không tải được dữ liệu');}
  finally{setBusy(false);}
 }
 useEffect(()=>{setView('home');setParams({});setForm({});},[moduleId]);
 useEffect(()=>{load(moduleId,'home',{});},[moduleId,refreshKey]);
 async function runAction(a:Action,values:Record<string,any>={}){
  try{
   if(a.confirm&&!window.confirm(a.confirm))return;
   if(a.kind==='view'){
    const nextModule=a.m||moduleId;
    const nextView=a.v||'home';
    const nextParams={...(a.p||{}),...values};
    if(nextModule!==moduleId){onNavigate(nextModule);}
    setView(nextView);setParams(nextParams);await load(nextModule,nextView,nextParams);
   }else if(a.kind==='post'){
    const result=await api.action(moduleId,a.a||'',{...(a.p||{}),...values});
    if(result.msg||result.message)onError(result.msg||result.message);
    if(result.open){const o=result.open;const m=o.m||moduleId;onNavigate(m);setView(o.v||'home');setParams(o.p||{});await load(m,o.v||'home',o.p||{});}
    else if(result.reload!==false)await load(moduleId,view,params);
   }else if(a.kind==='file'){
    onError('Tải tệp native sẽ được nối ở bước tiếp theo; không mở đường dẫn trong trình duyệt.');
   }
  }catch(e:any){onError(e.message||'Thao tác không thành công');}
 }
 if(busy&&!data)return <div className="center"><IonSpinner/></div>;
 if(!data)return <div className="empty">Không tải được dữ liệu. Hãy kiểm tra kết nối và phiên đăng nhập.</div>;
 if(moduleId==='home')return <Home data={data} onNavigate={onNavigate}/>;
 if(kind==='api')return <ApiScreen moduleId={moduleId} data={data} onAction={runAction}/>;
 const blocks=data.blocks||[];
 return <div className="screen">
  <div className="screen-title">{data.title||titles[moduleId]||'Portal'}</div>
  {data.tabs?.length>0&&<div className="tabs">{data.tabs.map((t:any)=><button key={t.v} className={(data.active===t.v?'selected':'')} onClick={()=>{setView(t.v);setParams({});load(moduleId,t.v,{})}}>{t.label}</button>)}</div>}
  {blocks.map((b:any,i:number)=><IonCard key={i}>
   {b.title&&<IonCardHeader><IonCardTitle>{b.title}</IonCardTitle></IonCardHeader>}
   <IonCardContent>
    {b.t==='text'&&<p>{b.text}</p>}
    {b.t==='stats'&&<div className="stats">{(b.items||[]).map((x:any,j:number)=><div className="stat" key={j}><small>{x.l}</small><strong>{x.v}</strong></div>)}</div>}
    {b.t==='kv'&&(b.items||[]).map((x:any,j:number)=><div className="kv" key={j}><span>{x.k}</span><b>{x.v}</b></div>)}
    {b.t==='list'&&<IonList>{(b.items||[]).map((x:any,j:number)=><IonItem key={j} lines="full">
      <IonLabel><h2>{x.title}</h2><p>{x.sub}</p>{x.meta&&<p>{x.meta}</p>}</IonLabel>
      {x.right&&<IonNote slot="end">{x.right}</IonNote>}{x.badge&&<IonBadge slot="end" color={x.c==='bad'?'danger':x.c==='good'?'success':'primary'}>{x.badge}</IonBadge>}
      {x.open&&<IonButton fill="clear" slot="end" onClick={()=>runAction({kind:'view',...x.open})}>Mở</IonButton>}
      {(x.actions||[]).map((a:Action,k:number)=><IonButton key={k} size="small" fill="outline" slot="end" color={a.danger?'danger':'primary'} onClick={()=>runAction(a)}>{a.label}</IonButton>)}
    </IonItem>)}</IonList>}
    {b.t==='table'&&<div className="table-wrap"><table><thead><tr>{(b.cols||[]).map((c:string,j:number)=><th key={j}>{c}</th>)}</tr></thead><tbody>{(b.rows||[]).map((r:any[],j:number)=><tr key={j} onClick={()=>b.row_open?.[j]&&runAction({kind:'view',...b.row_open[j]})}>{r.map((v:any,k:number)=><td key={k}>{String(v??'')}</td>)}</tr>)}</tbody></table></div>}
    {b.t==='actions'&&(b.items||[]).map((a:Action,j:number)=><IonButton key={j} expand="block" fill="outline" color={a.danger?'danger':'primary'} onClick={()=>runAction(a)}>{a.label||'Thực hiện'}</IonButton>)}
    {b.t==='form'&&<div>{(b.fields||[]).map((f:any)=><div className="field" key={f.k}><label>{f.label}{f.required?' *':''}</label>
      {f.type==='textarea'?<IonTextarea value={form[f.k]??f.value??''} placeholder={f.hint||''} onIonInput={e=>setForm(x=>({...x,[f.k]:e.detail.value}))}/>
      :f.type==='select'?<IonSelect interface="action-sheet" value={form[f.k]??f.value??''} onIonChange={e=>setForm(x=>({...x,[f.k]:e.detail.value}))}>{(f.options||[]).map((o:any)=><IonSelectOption key={o.v} value={o.v}>{o.l}</IonSelectOption>)}</IonSelect>
      :f.type==='bool'?<IonCheckbox checked={!!(form[f.k]??f.value)} onIonChange={e=>setForm(x=>({...x,[f.k]:e.detail.checked?1:0}))}/>
      :<IonInput type={['password','number','date','datetime-local','time','email'].includes(f.type)?f.type:'text'} value={form[f.k]??f.value??''} placeholder={f.hint||''} onIonInput={e=>setForm(x=>({...x,[f.k]:e.detail.value}))}/>}
      {f.hint&&<small>{f.hint}</small>}</div>)}
      <IonButton expand="block" onClick={()=>runAction(b.submit||{},form)}>{b.submit?.label||'Gửi'}</IonButton></div>}
    {b.t==='images'&&(b.items||[]).map((x:any,j:number)=><div className="image-row" key={j}><div className="image-placeholder">Ảnh / tệp</div><div><b>{x.title||'Tư liệu'}</b>{x.open&&<IonButton size="small" fill="clear" onClick={()=>runAction({kind:'view',...x.open})}>Chi tiết</IonButton>}</div></div>)}
   </IonCardContent>
  </IonCard>)}
  {!blocks.length&&<p className="empty">Máy chủ chưa trả khối giao diện cho màn hình này.</p>}
 </div>;
}
function Home({data,onNavigate}:{data:any;onNavigate:(m:string)=>void}){
 const att=data.att||{};
 return <div className="screen"><div className="screen-title">Xin chào!</div>
  <IonCard><IonCardHeader><IonCardTitle>Chấm công hôm nay</IonCardTitle></IonCardHeader><IonCardContent><div className="kv"><span>Vào ca</span><b>{att.check_in||att.in||'Chưa chấm công'}</b></div><div className="kv"><span>Ra ca</span><b>{att.check_out||att.out||'Chưa chấm công'}</b></div></IonCardContent></IonCard>
  <IonCard><IonCardHeader><IonCardTitle>Công việc sắp tới</IonCardTitle></IonCardHeader><IonCardContent>{(data.tasks||[]).slice(0,8).map((t:any,i:number)=><div className="kv" key={i}><span>{t.title||t.name||'Công việc'}</span><b>{t.due||t.due_date||''}</b></div>)}{!data.tasks?.length&&<p>Không có công việc hiển thị.</p>}<IonButton fill="outline" onClick={()=>onNavigate('tasks')}>Xem công việc</IonButton></IonCardContent></IonCard>
  <IonCard><IonCardHeader><IonCardTitle>Thư mới</IonCardTitle></IonCardHeader><IonCardContent>{(data.mails||[]).map((m:any,i:number)=><div className="kv" key={i}><span>{m.subject}<small>{m.sender}</small></span><b>{m.read?'Đã đọc':'Chưa đọc'}</b></div>)}<IonButton fill="outline" onClick={()=>onNavigate('mail')}>Mở hộp thư</IonButton></IonCardContent></IonCard>
  <IonCard><IonCardHeader><IonCardTitle>Thông báo</IonCardTitle></IonCardHeader><IonCardContent>{(data.notices||[]).map((n:any,i:number)=><p key={i}>{n.title||n.subject||n.message||'Thông báo'}</p>)}<IonButton fill="outline" onClick={()=>onNavigate('notices')}>Xem tất cả</IonButton></IonCardContent></IonCard>
 </div>;
}
function ApiScreen({moduleId,data,onAction}:{moduleId:string;data:any;onAction:(a:Action,v?:Record<string,any>)=>void}){
 if(moduleId==='mail')return <div className="screen"><div className="screen-title">Hộp thư đến</div><IonList>{(data.items||[]).map((m:any)=><IonItem key={m.id}><IonLabel><h2>{m.subject||'(Không tiêu đề)'}</h2><p>{m.sender} · {m.preview}</p><small>{m.at}</small></IonLabel>{m.unread&&<IonBadge>Mới</IonBadge>}</IonItem>)}</IonList></div>;
 if(moduleId==='notices')return <div className="screen"><div className="screen-title">Thông báo</div><IonList>{(data.items||[]).map((n:any)=><IonItem key={n.id}><IonLabel><h2>{n.title||n.subject||'Thông báo'}</h2><p>{n.body||n.content||n.message||''}</p></IonLabel></IonItem>)}</IonList></div>;
 if(moduleId==='attendance')return <div className="screen"><div className="screen-title">Chấm công</div><IonCard><IonCardContent><p>Kỳ: {data.period}</p><div className="stats"><div className="stat"><small>Tổng giờ</small><strong>{data.sum?.work??0}</strong></div><div className="stat"><small>Đi muộn</small><strong>{data.sum?.late??0}</strong></div></div></IonCardContent></IonCard><IonList>{(data.days||[]).map((d:any,i:number)=><IonItem key={i}><IonLabel><h2>{d.date}</h2><p>Vào {d.in||'—'} · Ra {d.out||'—'}</p></IonLabel><IonBadge>{d.label||d.status}</IonBadge></IonItem>)}</IonList></div>;
 if(moduleId==='directory')return <div className="screen"><div className="screen-title">Danh bạ</div><IonList>{(data.items||[]).map((u:any)=><IonItem key={u.id}><IonLabel><h2>{u.name}</h2><p>{u.department} · {u.title||''}</p><p>{u.email||''} {u.phone||''}</p></IonLabel></IonItem>)}</IonList></div>;
 if(moduleId==='it')return <div className="screen"><div className="screen-title">Yêu cầu hỗ trợ CNTT</div><IonList>{(data.items||[]).map((x:any)=><IonItem key={x.id}><IonLabel><h2>{x.code} · {x.title}</h2><p>{x.desc}</p><p>{x.status} · {x.assignee}</p></IonLabel><IonBadge>{x.pri}</IonBadge></IonItem>)}</IonList></div>;
 return <div className="screen"><div className="screen-title">{titles[moduleId]||moduleId}</div><IonCard><IonCardContent><p>API đã kết nối nhưng màn hình native cho chức năng này cần được hoàn thiện theo cấu trúc phản hồi thực tế của Portal.</p><pre className="json">{JSON.stringify(data,null,2)}</pre></IonCardContent></IonCard></div>;
}
