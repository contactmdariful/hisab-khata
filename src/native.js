import { Capacitor } from '@capacitor/core';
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
  return result.profile?.email || '';
}

async function silentToken() {
  if (token) return token;
  await init();
  try { token = (await SocialLogin.getAuthorizationCode({ provider: 'google' })).accessToken || ''; } catch (e) { token = ''; }
  return token;
}

async function api(url, opt = {}) {
  const r = await fetch(url, { ...opt, headers: { ...opt.headers, Authorization: 'Bearer ' + token } });
  if (r.status === 401) { token = ''; throw new Error('আবার Gmail সাইন ইন করতে হবে'); }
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
  await api(`https://www.googleapis.com/upload/drive/v3/files${old ? '/' + old.id : ''}?uploadType=multipart`, { method: old ? 'PATCH' : 'POST', body });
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
  return out;
}

const putFile = async (name, data) => write(name, data, await find(name));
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

if (Capacitor.isNativePlatform()) {
  CapacitorUpdater.notifyAppReady();
  window.Native = {
    signIn, silentToken, checkUpdate, applyUpdate, shareFile, setNight, hasFinger, checkFinger, upload, download, versions, putFile, getFile,
    exit: () => App.exitApp(),
    onBack: (fn) => App.addListener('backButton', fn),
  };
}
