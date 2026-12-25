// Run against two clean Vite builds on one origin, retaining the original worker.
import { readFileSync, existsSync } from 'node:fs';
import { createServer } from 'node:http';
import { createRequire } from 'node:module';
import { once } from 'node:events';
import assert from 'node:assert/strict';

const { firefox, webkit, chromium } = createRequire(import.meta.url)('playwright');
const base = '/wp-content/themes/rondo-club/dist/';
const [plain, mapped] = process.argv.slice(2);
const map = JSON.parse(readFileSync(mapped + '/importmap.json', 'utf8'));
assert.ok(Object.keys(map.imports).length);
let active = plain;
const server = createServer((req, res) => {
  const path = new URL(req.url, 'http://localhost').pathname;
  if (path === '/') {
    const manifest = JSON.parse(readFileSync(active + '/.vite/manifest.json', 'utf8'));
    const entry = manifest['src/main.jsx'].file;
    const tag = active === mapped ? '<script type="importmap">' + JSON.stringify(map) + '</script>' : '';
    res.writeHead(200, { 'Content-Type': 'text/html', 'Cache-Control': 'no-store' });
    return res.end(tag + '<script>window.rondoConfig={isLoggedIn:false};window.rondoEntryLoaded=()=>window.booted=true</script>' +
      '<script type="module" src="' + base + entry + '"></script>');
  }
  const file = path === '/sw.js' ? 'sw.js' : path.startsWith(base) ? path.slice(base.length) : '';
  if (!file || !/^[\w./-]+$/.test(file) || file.includes('..')) return res.writeHead(404).end();
  const source = [active, plain, mapped].find(dir => existsSync(dir + '/' + file));
  if (!source) return res.writeHead(404).end();
  const mime = { js: 'text/javascript', css: 'text/css', woff2: 'font/woff2', html: 'text/html' };
  res.writeHead(200, { 'Content-Type': mime[file.split('.').pop()] || 'application/octet-stream' });
  res.end(readFileSync(source + '/' + file));
});
server.listen(0, '127.0.0.1');
await once(server, 'listening');
try {
  for (const engine of [chromium, firefox, webkit]) {
    const browser = await engine.launch();
    try {
      const page = await browser.newPage();
      page.on('pageerror', error => console.error(error.message));
      for (const dir of [plain, mapped, plain]) {
        active = dir;
        await page.goto('http://127.0.0.1:' + server.address().port);
        await page.waitForFunction(() => window.booted, null, { timeout: 15000 });
        if (dir === mapped) {
          assert.ok(await page.evaluate(() => Boolean(navigator.serviceWorker.controller)));
        } else {
          await page.evaluate(async () => {
            await navigator.serviceWorker.register('/sw.js');
            await navigator.serviceWorker.ready;
          });
        }
      }
      console.log(engine.name(), 'entry, import map with existing worker and rollback passed');
    } finally {
      await browser.close();
    }
  }
} finally {
  server.close();
}
