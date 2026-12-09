// Portal URL is intentionally fixed in the app source.
// This is a public endpoint, not a secret. Never put DB credentials here.
export const portalBase = 'http://ttdn.unaux.com';

let csrf = '';
export function setCsrf(v: string) { csrf = v; }

async function request(path: string, init: RequestInit = {}) {
  const url = `${portalBase}/${path.replace(/^\\//, '')}`;
  const res = await fetch(url, {
    ...init,
    credentials: 'include',
    headers: {
      Accept: 'application/json',
      ...(init.body ? { 'Content-Type': 'application/json' } : {}),
      ...(csrf ? { 'X-CSRF-Token': csrf } : {}),
      ...init.headers
    }
  });
  const data = await res.json().catch(() => ({ ok: false, error: 'Máy chủ trả dữ liệu không hợp lệ' }));
  if (!res.ok || data.ok === false) throw new Error(data.error || data.message || `HTTP ${res.status}`);
  return data;
}

export const api = {
  get: (path: string) => request(path),
  post: (path: string, body: unknown) => request(path, { method: 'POST', body: JSON.stringify(body) }),
  module: (m: string, v = 'home', params: Record<string, string | number> = {}) => {
    const q = new URLSearchParams({ m, v, ...Object.fromEntries(Object.entries(params).map(([k, x]) => [k, String(x)])) });
    return request(`m/mod.php?${q.toString()}`);
  },
  action: (m: string, a: string, body: unknown) =>
    request(`m/mod.php?m=${encodeURIComponent(m)}&a=${encodeURIComponent(a)}`, { method: 'POST', body: JSON.stringify(body) })
};
