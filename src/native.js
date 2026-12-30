import { Capacitor } from '@capacitor/core';
import { App } from '@capacitor/app';
import { CapacitorUpdater } from '@capgo/capacitor-updater';
import { NativeBiometric } from '@capgo/capacitor-native-biometric';
import { Filesystem, Directory } from '@capacitor/filesystem';
import { Share } from '@capacitor/share';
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

async function find() {
  const q = encodeURIComponent(`name='${FILE}'`);
  const r = await api(`https://www.googleapis.com/drive/v3/files?spaces=appDataFolder&q=${q}&orderBy=modifiedTime desc&fields=files(id,modifiedTime)`);
  return (await r.json()).files?.[0];
}

async function upload(data) {
  const old = await find();
  const body = new FormData();
  const meta = old ? {} : { name: FILE, parents: ['appDataFolder'] };
  body.append('metadata', new Blob([JSON.stringify(meta)], { type: 'application/json' }));
  body.append('file', new Blob([JSON.stringify(data)], { type: 'application/json' }));
  await api(`https://www.googleapis.com/upload/drive/v3/files${old ? '/' + old.id : ''}?uploadType=multipart`, { method: old ? 'PATCH' : 'POST', body });
}

async function download() {
  const f = await find();
  if (!f) return null;
  return (await api(`https://www.googleapis.com/drive/v3/files/${f.id}?alt=media`)).json();
}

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

if (Capacitor.isNativePlatform()) {
  CapacitorUpdater.notifyAppReady();
  window.Native = {
    signIn, silentToken, checkUpdate, applyUpdate, shareFile, hasFinger, checkFinger, upload, download,
    exit: () => App.exitApp(),
    onBack: (fn) => App.addListener('backButton', fn),
  };
}
