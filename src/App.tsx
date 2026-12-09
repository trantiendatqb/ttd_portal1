
import { useState } from 'react';

import {
  IonApp,
  IonContent,
  IonHeader,
  IonPage,
  IonToolbar,
  IonTitle,
  IonButtons,
  IonButton,
  IonMenu,
  IonMenuButton,
  IonList,
  IonItem,
  IonLabel,
  IonIcon,
  IonFooter,
  IonToast
} from '@ionic/react';

import {
  homeOutline,
  mailOutline,
  calendarOutline,
  peopleOutline,
  briefcaseOutline,
  cashOutline,
  imagesOutline,
  searchOutline,
  shieldCheckmarkOutline,
  notificationsOutline,
  timeOutline,
  laptopOutline,
  chatbubblesOutline,
  personCircleOutline,
  appsOutline,
  logOutOutline,
  refreshOutline
} from 'ionicons/icons';

import { api, setToken } from './api';
import { Screen } from './Screen';

type Mod = {
  id: string;
  label: string;
  icon: any;
  kind: 'home' | 'api' | 'module';
  endpoint?: string;
};

const modules: Mod[] = [
  { id: 'home', label: 'Trang chủ', icon: homeOutline, kind: 'home' },
  { id: 'mail', label: 'Thư', icon: mailOutline, kind: 'api', endpoint: 'm/api.php?a=mail_list' },
  { id: 'tasks', label: 'Công việc', icon: briefcaseOutline, kind: 'api', endpoint: 'api/tasks.php' },
  { id: 'cal', label: 'Lịch', icon: calendarOutline, kind: 'module' },
  { id: 'chat', label: 'Chat', icon: chatbubblesOutline, kind: 'api', endpoint: 'api/team_chat.php' },
  { id: 'notices', label: 'Thông báo', icon: notificationsOutline, kind: 'api', endpoint: 'm/api.php?a=notices' },
  { id: 'attendance', label: 'Chấm công', icon: timeOutline, kind: 'api', endpoint: 'm/api.php?a=att' },
  { id: 'it', label: 'Hỗ trợ CNTT', icon: laptopOutline, kind: 'api', endpoint: 'm/api.php?a=it_list' },
  { id: 'directory', label: 'Danh bạ', icon: peopleOutline, kind: 'api', endpoint: 'm/api.php?a=directory' },
  { id: 'exec', label: 'Ban điều hành', icon: briefcaseOutline, kind: 'module' },
  { id: 'hr', label: 'Nhân sự', icon: peopleOutline, kind: 'module' },
  { id: 'acct', label: 'Kế toán', icon: cashOutline, kind: 'module' },
  { id: 'media', label: 'Media', icon: imagesOutline, kind: 'module' },
  { id: 'lookup', label: 'Tra cứu', icon: searchOutline, kind: 'module' },
  { id: 'dangbo', label: 'Đảng bộ', icon: shieldCheckmarkOutline, kind: 'module' },
  { id: 'admin', label: 'Quản trị', icon: appsOutline, kind: 'module' },
  { id: 'profile', label: 'Hồ sơ', icon: personCircleOutline, kind: 'module' }
];

function Login({ onLogin }: { onLogin: () => void }) {
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState('');

  async function submit() {
    setBusy(true);
    setErr('');

    try {
      await api.login(email, password);
      await api.get('m/api.php?a=sync');
      onLogin();
    } catch (e: any) {
      setToken('');
      setErr(e.message || 'Đăng nhập thất bại');
    } finally {
      setBusy(false);
    }
  }

  return (
    <IonPage>
      <IonContent className="login ion-padding">
        <div className="brand">TTD</div>

        <h1>TTD Portal</h1>
        <p>Đăng nhập bằng tài khoản Portal</p>

        <label>Email nội bộ hoặc tên tài khoản</label>

        <input
          autoComplete="username"
          value={email}
          onChange={e => setEmail(e.target.value)}
          placeholder="ten.nhanvien hoặc email"
        />

        <label>Mật khẩu</label>

        <input
          autoComplete="current-password"
          type="password"
          value={password}
          onChange={e => setPassword(e.target.value)}
          placeholder="Mật khẩu"
        />

        <button
          className="primary"
          disabled={busy || !email || !password}
          onClick={submit}
        >
          {busy ? 'Đang xác thực…' : 'Đăng nhập'}
        </button>

        {err && <p className="error">{err}</p>}

        <small>
          Phiên ứng dụng dùng token riêng, không lưu mật khẩu.
          Khi đóng ứng dụng bạn có thể cần đăng nhập lại.
        </small>
      </IonContent>
    </IonPage>
  );
}

function Shell({ onLogout }: { onLogout: () => void }) {
  const [active, setActive] = useState('home');
  const [toast, setToast] = useState('');
  const [refresh, setRefresh] = useState(0);

  const current = modules.find(m => m.id === active) || modules[0];

  async function logout() {
    try {
      await api.logout();
    } catch (e) {
      console.error('Logout error:', e);
    }

    onLogout();
  }

  return (
    <>
      <IonMenu contentId="main">
        <IonHeader>
          <IonToolbar color="primary">
            <IonTitle>TTD Portal</IonTitle>
          </IonToolbar>
        </IonHeader>

        <IonContent>
          <IonList>
            {modules.map(m => (
              <IonItem
                button
                key={m.id}
                onClick={() => setActive(m.id)}
              >
                <IonIcon icon={m.icon} slot="start" />
                <IonLabel>{m.label}</IonLabel>
              </IonItem>
            ))}

            <IonItem button onClick={logout}>
              <IonIcon icon={logOutOutline} slot="start" />
              <IonLabel>Đăng xuất</IonLabel>
            </IonItem>
          </IonList>
        </IonContent>
      </IonMenu>

      <IonPage id="main">
        <IonHeader>
          <IonToolbar color="primary">
            <IonButtons slot="start">
              <IonMenuButton />
            </IonButtons>

            <IonTitle>TTD · {current.label}</IonTitle>

            <IonButtons slot="end">
              <IonButton onClick={() => setRefresh(x => x + 1)}>
                <IonIcon icon={refreshOutline} />
              </IonButton>
            </IonButtons>
          </IonToolbar>
        </IonHeader>

        <IonContent>
          <Screen
            key={active}
            moduleId={active}
            kind={current.kind}
            endpoint={current.endpoint}
            refreshKey={refresh}
            onError={setToast}
            onNavigate={setActive}
          />
        </IonContent>

        <IonFooter>
          <div className="bottom-tabs">
            {modules.slice(0, 5).map(m => (
              <button
                key={m.id}
                className={active === m.id ? 'active' : ''}
                onClick={() => setActive(m.id)}
              >
                <IonIcon icon={m.icon} />
                <span>{m.label}</span>
              </button>
            ))}
          </div>
        </IonFooter>

        <IonToast
          isOpen={!!toast}
          message={toast}
          duration={3000}
          onDidDismiss={() => setToast('')}
        />
      </IonPage>
    </>
  );
}

export default function App() {
  const [logged, setLogged] = useState(false);

  return (
    <IonApp>
      {logged ? (
        <Shell onLogout={() => setLogged(false)} />
      ) : (
        <Login onLogin={() => setLogged(true)} />
      )}
    </IonApp>
  );
}
