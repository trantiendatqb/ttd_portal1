import { useEffect, useState } from 'react';
import { IonApp,IonContent,IonHeader,IonPage,IonToolbar,IonTitle,IonButtons,IonButton,IonMenu,IonMenuButton,IonList,IonItem,IonLabel,IonIcon,IonTabBar,IonTabButton,IonTabs,IonRouterOutlet,IonToast,IonSpinner } from '@ionic/react';
import { IonReactRouter } from '@ionic/react-router';
import { Route, Redirect, useHistory } from 'react-router-dom';
import { homeOutline, appsOutline, personCircleOutline, refreshOutline, mailOutline, calendarOutline, peopleOutline, briefcaseOutline, cashOutline, imagesOutline, searchOutline, shieldCheckmarkOutline } from 'ionicons/icons';
import { api } from './api';
import { Screen } from './Screen';

type Mod={id:string,label:string,icon:any,view:string};
const modules:Mod[]=[
 {id:'home',label:'Tổng quan',icon:homeOutline,view:'home'},
 {id:'exec',label:'Ban điều hành',icon:briefcaseOutline,view:'home'},
 {id:'hr',label:'Nhân sự',icon:peopleOutline,view:'home'},
 {id:'acct',label:'Kế toán',icon:cashOutline,view:'home'},
 {id:'media',label:'Media',icon:imagesOutline,view:'library'},
 {id:'cal',label:'Lịch',icon:calendarOutline,view:'home'},
 {id:'lookup',label:'Tra cứu',icon:searchOutline,view:'home'},
 {id:'dangbo',label:'Đảng bộ',icon:shieldCheckmarkOutline,view:'home'},
 {id:'admin',label:'Quản trị',icon:appsOutline,view:'users'},
 {id:'profile',label:'Hồ sơ',icon:personCircleOutline,view:'home'}
];
function Login({onLogin}:{onLogin:()=>void}){
 const [user,setUser]=useState(''); const [pass,setPass]=useState(''); const [busy,setBusy]=useState(false); const [err,setErr]=useState('');
 async function submit(){
   setBusy(true);setErr('');
   try {
     // Cần endpoint JSON app-auth trên Portal để tạo phiên PHP dùng chung.
     await api.post('m/app_auth.php',{username:user,password:pass});
     onLogin();
   } catch(e:any){setErr(e.message || 'Không đăng nhập được');}
   finally{setBusy(false);}
 }
 return <IonPage><IonContent className="login ion-padding"><div className="brand">TTD</div><h1>TTD Portal</h1><p>Đăng nhập tài khoản Portal của bạn</p><label>Tài khoản</label><input value={user} onChange={e=>setUser(e.target.value)} placeholder="Tên đăng nhập hoặc email"/><label>Mật khẩu</label><input type="password" value={pass} onChange={e=>setPass(e.target.value)} placeholder="Mật khẩu"/><button className="primary" disabled={busy||!user||!pass} onClick={submit}>{busy?'Đang đăng nhập…':'Đăng nhập'}</button>{err&&<p className="error">{err}</p>}<small>Đăng nhập dùng chung tài khoản Portal. Không lưu mật khẩu trên ứng dụng.</small></IonContent></IonPage>
}
function Shell({onLogout}:{onLogout:()=>void}){
 const [active,setActive]=useState('home'); const [toast,setToast]=useState(''); const history=useHistory();
 return <>
 <IonMenu contentId="main"><IonHeader><IonToolbar color="primary"><IonTitle>Ứng dụng Portal</IonTitle></IonToolbar></IonHeader><IonContent><IonList>{modules.map(m=><IonItem button key={m.id} onClick={()=>{setActive(m.id);history.replace('/'+m.id)}}><IonIcon icon={m.icon} slot="start"/><IonLabel>{m.label}</IonLabel></IonItem>)}<IonItem button onClick={onLogout}><IonLabel>Đăng xuất</IonLabel></IonItem></IonList></IonContent></IonMenu>
 <IonPage id="main"><IonHeader><IonToolbar color="primary"><IonButtons slot="start"><IonMenuButton/></IonButtons><IonTitle>TTD Portal</IonTitle><IonButtons slot="end"><IonButton onClick={()=>history.go(0)}><IonIcon icon={refreshOutline}/></IonButton></IonButtons></IonToolbar></IonHeader>
 <IonContent><Screen moduleId={active} onError={setToast}/></IonContent>
 <IonTabBar slot="bottom">{modules.slice(0,5).map(m=><IonTabButton key={m.id} tab={m.id} selected={active===m.id} onClick={()=>{setActive(m.id);history.replace('/'+m.id)}}><IonIcon icon={m.icon}/><IonLabel>{m.label}</IonLabel></IonTabButton>)}</IonTabBar>
 <IonToast isOpen={!!toast} message={toast} duration={2600} onDidDismiss={()=>setToast('')}/>
 </IonPage></>;
}
export default function App(){
 const [logged,setLogged]=useState<boolean|null>(null);
 useEffect(()=>{api.get('m/api.php?a=sync').then(()=>setLogged(true)).catch(()=>setLogged(false));},[]);
 if(logged===null)return <IonApp><IonPage><IonContent className="center"><IonSpinner/></IonContent></IonPage></IonApp>;
 return <IonApp><IonReactRouter>{logged?<><Route path="/:module?" render={()=><Shell onLogout={()=>setLogged(false)}/>}/><Redirect to="/home"/></>:<Login onLogin={()=>setLogged(true)}/>}</IonReactRouter></IonApp>;
}
