// Fixed Portal host. HTTPS is required; the server must present a valid TLS certificate.
export const portalBase = 'https://ttdn.unaux.com';
let bearerToken = '';
export function setToken(token: string) { bearerToken = token; }
export function getToken() { return bearerToken; }

async function request(path: string, init: RequestInit = {}) {
  const headers: Record<string,string> = {
    Accept: 'application/json',
    ...(init.body ? {'Content-Type':'application/json'} : {}),
    ...(bearerToken ? {Authorization:`Bearer ${bearerToken}`} : {}),
    ...(init.headers as Record<string,string> || {})
  };
  const res = await fetch(`${portalBase}/${path.replace(/^\//,'')}`, {
    ...init, headers, credentials:'omit'
  });
  const data = await res.json().catch(()=>({ok:false,error:'Máy chủ trả dữ liệu không hợp lệ'}));
  if (!res.ok || data.ok === false) {
    const err:any = new Error(data.error || data.message || `HTTP ${res.status}`);
    err.status = res.status; err.code = data.code; throw err;
  }
  return data;
}
export const api = {
  get: (path:string) => request(path),
  post: (path:string, body:unknown) => request(path,{method:'POST',body:JSON.stringify(body)}),
  login: async (email:string,password:string) => {
    const d=await request('m/app_auth.php',{method:'POST',body:JSON.stringify({email,password})});
    if (!d.token) throw new Error('Máy chủ không trả token ứng dụng.');
    setToken(d.token); return d;
  },
  logout: async () => {
    try { await request('m/app_auth.php',{method:'POST',body:JSON.stringify({action:'logout'})}); }
    finally { setToken(''); }
  },
  module: (m:string,v='home',params:Record<string,any>={}) => {
    const q=new URLSearchParams({m,v});
    Object.entries(params).forEach(([k,val])=>{ if(val!==undefined&&val!==null&&val!=='') q.set(k,String(val)); });
    return request(`m/mod.php?${q.toString()}`);
  },
  action: (m:string,a:string,body:unknown) =>
    request(`m/mod.php?m=${encodeURIComponent(m)}&a=${encodeURIComponent(a)}`,{method:'POST',body:JSON.stringify(body)})
};
