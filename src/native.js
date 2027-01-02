import { Capacitor, registerPlugin } from '@capacitor/core';
import { App } from '@capacitor/app';
import { CapacitorUpdater } from '@capgo/capacitor-updater';
import { NativeBiometric } from '@capgo/capacitor-native-biometric';
import { Filesystem, Directory } from '@capacitor/filesystem';
import { Share } from '@capacitor/share';
import { LocalNotifications } from '@capacitor/local-notifications';
import { SocialLogin } from '@capgo/capacitor-social-login';

const WEB_CLIENT_ID = '760450168678-pbco0nqc07d9q19ivp1kvqk2n3vcjno4.apps.googleusercontent.com';
const SCOPES = ['https://www.googleapis.com/auth/drive.appdata'];
const FILE = 'hisab-khata.json';
let ready, token = '';

const init = () => ready || (ready = SocialLogin.initialize({ google: { webClientId: WEB_CLIENT_ID } }));

async function signIn() {
  await init();
  const { result } = await SocialLogin.login({ provider: 'google', options: { scopes: SCOPES } });
  token = result.accessToken?.token || '';
  if (!token) throw new Error('Drive অনুমতি পাওয়া যায়নি');
  account = result.profile?.email || '';
  return account;
}

const DriveAuth = registerPlugin('DriveAuth');
let account = '', lastRefresh = 0;

// টোকেনের মেয়াদ শেষ হলে নিজে থেকে নতুন টোকেন আনা
async function silentToken(email) {
  if (email) account = email;
  if (token) return token;
  // নতুন APK: কোনো স্ক্রিন ছাড়াই
  if (Capacitor.isPluginAvailable('DriveAuth')) {
    try { token = (await DriveAuth.token({ email: account })).accessToken || ''; } catch (e) { token = ''; }
    if (token) return token;
  }
  // পুরনো APK: আগে refresh, নইলে প্লাগইন মেয়াদোত্তীর্ণ সাইন ইন মুছে দেয়
  if (navigator.onLine === false || Date.now() - lastRefresh < 600000) return '';
  lastRefresh = Date.now();
  try {
    await init();
    await SocialLogin.refresh({ provider: 'google', options: { scopes: SCOPES } });
    token = (await SocialLogin.getAuthorizationCode({ provider: 'google' })).accessToken || '';
  } catch (e) { token = ''; }
  return token;
}

async function api(url, opt = {}, retried) {
  const r = await fetch(url, { ...opt, headers: { ...opt.headers, Authorization: 'Bearer ' + token } });
  if (r.status === 401 || (r.status === 403 && /insufficient|scope/i.test(await r.clone().text()))) {
    const old = token;
    token = '';
    if (!retried && Capacitor.isNativePlatform()) {
      lastRefresh = 0;
      if (await silentToken() && token !== old) return api(url, opt, true);
      token = '';
    }
    throw new Error('আবার Gmail সাইন ইন করতে হবে');
  }
  if (!r.ok) throw new Error('Google Drive ত্রুটি ' + r.status);
  return r;
}

async function find(name = FILE) {
  const q = encodeURIComponent(`name='${name}'`);
  const r = await api(`https://www.googleapis.com/drive/v3/files?spaces=appDataFolder&q=${q}&orderBy=modifiedTime desc&fields=files(id,modifiedTime)`);
  return (await r.json()).files?.[0];
}

const read = async (f) => (await api(`https://www.googleapis.com/drive/v3/files/${f.id}?alt=media`)).json();

async function write(name, data, old) {
  const body = new FormData();
  const meta = old ? {} : { name, parents: ['appDataFolder'] };
  body.append('metadata', new Blob([JSON.stringify(meta)], { type: 'application/json' }));
  body.append('file', new Blob([JSON.stringify(data)], { type: 'application/json' }));
  const r = await api(`https://www.googleapis.com/upload/drive/v3/files${old ? '/' + old.id : ''}?uploadType=multipart&fields=id,modifiedTime`, { method: old ? 'PATCH' : 'POST', body });
  return r.json();
}

// মূল ব্যাকআপ বদলানোর আগে পুরনো কপি আলাদা রাখা হয়
const PREV = 'hisab-khata-prev.json';
const SAFE = 'hisab-khata-safe.json';

async function upload(data, opt = {}) {
  const old = await find();
  if (old) {
    const before = await read(old);
    const had = before?.tx?.length || 0;
    const now = data?.tx?.length || 0;
    if (had && (opt.archive || now < had / 2)) await write(SAFE, before, await find(SAFE));
    if (had && new Date(old.modifiedTime).toDateString() !== new Date().toDateString()) await write(PREV, before, await find(PREV));
  }
  await write(FILE, data, old);
}

async function download() {
  const f = await find();
  return f ? read(f) : null;
}

async function versions() {
  const out = [];
  for (const [name, label] of [[FILE, 'সর্বশেষ ব্যাকআপ'], [PREV, 'আগের দিনের কপি'], [SAFE, 'বড় পরিবর্তনের আগের কপি']]) {
    const f = await find(name);
    if (f) out.push({ label, time: f.modifiedTime, data: await read(f) });
  }
  const s = await find('hisab-sync.json');
  if (s) out.push({ label: 'ফোন-কম্পিউটার মিলের কপি', time: s.modifiedTime, data: (await read(s))?.data });
  return out;
}

// Drive-এর অ্যাপ ফোল্ডারে কী কী আছে (সমস্যা খোঁজার জন্য)
const listFiles = async () => (await (await api('https://www.googleapis.com/drive/v3/files?spaces=appDataFolder&pageSize=100&orderBy=modifiedTime desc&fields=files(name,size,modifiedTime)')).json()).files || [];

const putFile = async (name, data) => write(name, data, await find(name));
const stat = async (name) => (await find(name)) || null;
const getFile = async (name) => { const f = await find(name); return f ? read(f) : null; };

const UPDATE_URL = 'https://raw.githubusercontent.com/contactmdariful/hisab-khata/main/update/version.json';

async function checkUpdate() {
  const r = await fetch(UPDATE_URL + '?t=' + Date.now(), { cache: 'no-store' });
  if (!r.ok) throw new Error('আপডেট সার্ভার পাওয়া যায়নি');
  return r.json();
}

async function applyUpdate(u) {
  if (!u.url.startsWith('https://raw.githubusercontent.com/contactmdariful/hisab-khata/main/update/')) throw new Error('অচেনা ঠিকানা');
  const bundle = await CapacitorUpdater.download({ url: u.url, version: u.version, checksum: u.checksum });
  await CapacitorUpdater.set(bundle);
}

// ফিঙ্গারপ্রিন্ট: ফোনে সেভ করা ছাপ দিয়ে যাচাই
const hasFinger = () => NativeBiometric.isAvailable().then((r) => !!r.isAvailable, () => false);
const checkFinger = () => NativeBiometric.verifyIdentity({ title: 'হিসাব খাতা খুলুন', negativeButtonText: 'PIN দিন' });

// ফাইল বানিয়ে শেয়ার মেনু খোলা (সেভ, WhatsApp, Drive ইত্যাদি)
async function shareFile(name, base64) {
  if (!Capacitor.isPluginAvailable('Share') || !Capacitor.isPluginAvailable('Filesystem')) throw new Error('নতুন APK ইনস্টল করতে হবে');
  const { uri } = await Filesystem.writeFile({ path: name, data: base64, directory: Directory.Cache });
  try { await Share.share({ title: name, files: [uri] }); } catch (e) { if (!/cancel/i.test(e.message)) throw e; }
}

// প্রতিদিন রাত ৯টায় হিসাব লেখার কথা মনে করিয়ে দেওয়া
async function setNight(on) {
  if (!Capacitor.isPluginAvailable('LocalNotifications')) throw new Error('নতুন APK ইনস্টল করতে হবে');
  await LocalNotifications.cancel({ notifications: [{ id: 1 }] });
  if (!on) return;
  const p = await LocalNotifications.requestPermissions();
  if (p.display !== 'granted') throw new Error('ফোনের সেটিংস থেকে নোটিফিকেশন অনুমতি দিন');
  await LocalNotifications.schedule({ notifications: [{ id: 1, title: 'হিসাব খাতা', body: 'আজকের হিসাব লিখেছেন?', schedule: { on: { hour: 21, minute: 0 }, allowWhileIdle: true } }] });
}

// নোটিফিকেশনের অনুমতি আছে কি না জানা ও চাওয়া
async function notifyState(ask) {
  if (!Capacitor.isPluginAvailable('LocalNotifications')) return '';
  const p = await (ask ? LocalNotifications.requestPermissions() : LocalNotifications.checkPermissions());
  return p.display;
}

// বিল, কিস্তি ও ধার ফেরতের তারিখে ফোনের নোটিফিকেশন (আইডি 100 থেকে)
async function setDues(list) {
  const old = (await LocalNotifications.getPending()).notifications.filter((n) => n.id >= 100);
  if (old.length) await LocalNotifications.cancel({ notifications: old.map((n) => ({ id: n.id })) });
  if (list.length) await LocalNotifications.schedule({ notifications: list.map((n, i) => ({ id: 100 + i, title: n.title, body: n.body, schedule: { at: new Date(n.at), allowWhileIdle: true } })) });
}

if (Capacitor.isNativePlatform()) {
  CapacitorUpdater.notifyAppReady();
  window.Native = {
    signIn, silentToken, checkUpdate, applyUpdate, shareFile, setNight, notifyState, setDues, hasFinger, checkFinger, upload, download, versions, listFiles, putFile, getFile, stat,
    exit: () => App.exitApp(),
    onBack: (fn) => App.addListener('backButton', fn),
  };
}

// কম্পিউটার বা ব্রাউজার: Google-এর পপআপ দিয়ে সাইন ইন, একই Drive ফোল্ডার
const KEEP = 'khata-token';

function loadGoogle() {
  if (document.getElementById('gsi')) return;
  const el = document.createElement('script');
  el.id = 'gsi';
  el.src = 'https://accounts.google.com/gsi/client';
  el.async = true;
  el.onerror = () => el.remove();
  document.head.appendChild(el);
}

function webToken() {
  try {
    const t = JSON.parse(localStorage.getItem(KEEP));
    token = t && t.until > Date.now() + 60000 ? t.value : '';
  } catch (e) { token = ''; }
  return token;
}

function webSignIn(hint) {
  return new Promise((ok, no) => {
    const g = window.google?.accounts?.oauth2;
    if (!g) { loadGoogle(); return no(new Error('ইন্টারনেট দেখে আবার চাপুন')); }
    g.initTokenClient({
      client_id: WEB_CLIENT_ID,
      scope: SCOPES[0] + ' https://www.googleapis.com/auth/userinfo.email',
      login_hint: hint || '',
      callback: async (r) => {
        if (r.error || !g.hasGrantedAllScopes(r, SCOPES[0])) return no(new Error('Drive অনুমতি পাওয়া যায়নি। টিক দিয়ে অনুমতি দিন'));
        try {
          token = r.access_token;
          const me = await (await api('https://www.googleapis.com/oauth2/v3/userinfo')).json();
          if (hint && me.email !== hint) { token = ''; return no(new Error(hint + ' দিয়ে সাইন ইন করুন')); }
          localStorage.setItem(KEEP, JSON.stringify({ value: token, until: Date.now() + r.expires_in * 1000 }));
          ok(me.email || '');
        } catch (e) { no(e); }
      },
      error_callback: () => no(new Error('সাইন ইন জানালা বন্ধ হয়েছে বা আটকানো হয়েছে')),
    }).requestAccessToken();
  });
}

if (!Capacitor.isNativePlatform() && /^https?:$/.test(location.protocol)) {
  loadGoogle();
  window.Native = {
    web: true, signIn: webSignIn, silentToken: async () => webToken(), signOut: () => { token = ''; localStorage.removeItem(KEEP); },
    hasFinger: async () => false, upload, download, versions, listFiles, putFile, getFile, stat,
  };
}
