// Photographs a set: node shoot.mjs <slide> <out.png> [samples] [scale] [limit] [big]
// Opens studio/index.html in a Chrome with no window, waits for the light to settle, saves it.
import { spawn } from 'node:child_process';
import { writeFileSync, mkdtempSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
const [n, out, samples = 300, scale = 1, limit = 60, big = 1] = process.argv.slice(2);      // limit: seconds before giving up
let broke = false;
const port = 9400 + Math.floor(Math.random() * 400);
const chrome = spawn('/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', ['--headless=new', '--use-angle=metal', '--enable-gpu', '--ignore-gpu-blocklist', '--hide-scrollbars',
  '--disable-background-timer-throttling', '--disable-renderer-backgrounding', `--remote-debugging-port=${port}`, `--user-data-dir=${mkdtempSync(join(tmpdir(), 'ctx-studio-'))}`, '--window-size=1080,1350', 'about:blank'], { stdio: 'ignore' });
const nap = ms => new Promise(r => setTimeout(r, ms));
let page;
for (let i = 0; i < 40 && !page; i++) { await nap(250); try { page = (await (await fetch(`http://127.0.0.1:${port}/json`)).json()).find(t => t.type === 'page'); } catch {} }
const ws = new WebSocket(page.webSocketDebuggerUrl); await new Promise(r => ws.onopen = r);
let id = 0; const wait = new Map();
ws.onmessage = m => { const d = JSON.parse(m.data); if (d.id) { wait.get(d.id)?.(d.result); wait.delete(d.id); } else if (d.method === 'Runtime.exceptionThrown') broke = true, console.error('PAGE', d.params.exceptionDetails.exception?.description?.slice(0, 700) ?? d.params.exceptionDetails.text); else if (d.method === 'Runtime.consoleAPICalled' && d.params.type === 'error') console.error('LOG', d.params.args.map(a => a.value ?? a.description).join(' ').slice(0, 900)); };
const cdp = (method, params = {}) => new Promise(r => { wait.set(++id, r); ws.send(JSON.stringify({ id, method, params })); });
await cdp('Runtime.enable'); await cdp('Page.enable');
await cdp('Emulation.setDeviceMetricsOverride', { width: 1080, height: 1350, deviceScaleFactor: 1, mobile: false });
await cdp('Page.navigate', { url: `http://localhost:8080/brand/posts/who-we-are/studio/index.html?n=${n}&samples=${samples}&scale=${scale}&big=${big}` });
const t0 = Date.now(); let last = '';
for (;;) {
  await nap(700);
  const v = (await cdp('Runtime.evaluate', { expression: 'window.shot || ""' }))?.result?.value ?? '';
  if (v === 'done') break;
  if (broke || (Date.now() - t0) > limit * 1000) { console.error('stopped at', v); break; }
  last = v;
}
const png = await cdp('Page.captureScreenshot', { format: 'png' });
writeFileSync(out, Buffer.from(png.data, 'base64'));
console.log(out, last, Math.round((Date.now() - t0) / 1000) + 's');
ws.close(); chrome.kill(); process.exit(0);
