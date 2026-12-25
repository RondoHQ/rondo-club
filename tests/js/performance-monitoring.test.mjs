import { test } from 'node:test';
import assert from 'node:assert/strict';
import { mkdtempSync, mkdirSync, writeFileSync, readFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { resolveConfig } from 'vite';
import { getWebVitalsOptions, safePath, sanitizeTransaction } from '../../src/utils/performance-monitoring.js';

test('Web Vitals keeps all metrics when Array.at is available', () => {
  assert.deepEqual(getWebVitalsOptions(), { ignore: [] });
});

test('Web Vitals disables only CLS and INP when Array.at is not callable', () => {
  const descriptor = Object.getOwnPropertyDescriptor(Array.prototype, 'at');
  const results = [];
  try {
    for (const value of [undefined, null, false]) {
      Object.defineProperty(Array.prototype, 'at', { ...descriptor, value });
      results.push(getWebVitalsOptions());
    }
  } finally {
    Object.defineProperty(Array.prototype, 'at', descriptor);
  }
  for (const result of results) assert.deepEqual(result, { ignore: ['cls', 'inp'] });
});

test('performance payload retains timings and IDs but strips private data at every level', () => {
  const trace = { trace_id: 'a'.repeat(32), span_id: 'b'.repeat(16), op: 'http.client', data: { token: 'PRIVATE' } };
  const event = sanitizeTransaction({
    event_id: 'c'.repeat(32), transaction: '/people/PRIVATE?token=PRIVATE#PRIVATE',
    start_timestamp: 10, timestamp: 12, release: 'test@1',
    user: { email: 'PRIVATE' }, request: { headers: { cookie: 'PRIVATE' } },
    extra: { secret: 'PRIVATE' }, breadcrumbs: ['PRIVATE'], tags: { name: 'PRIVATE' },
    contexts: { trace, browser: { name: 'PRIVATE' } },
    spans: [{ ...trace, description: 'GET https://example.invalid/api/contact?token=PRIVATE',
      start_timestamp: 10, timestamp: 11, data: { body: 'PRIVATE' }, tags: { name: 'PRIVATE' } }],
  });
  assert.doesNotMatch(JSON.stringify(event), /PRIVATE|example.invalid|cookie|body/);
  assert.equal(event.timestamp - event.start_timestamp, 2);
  assert.equal(event.contexts.trace.trace_id, trace.trace_id);
  assert.equal(event.spans[0].timestamp - event.spans[0].start_timestamp, 1);
  assert.equal(safePath('/api/contact?secret=PRIVATE'), '/api/contact');
  assert.equal(safePath('/PRIVATE/PRIVATE'), '/:id/:id');
});

test('span count is bounded and arbitrary operation labels do not escape', () => {
  const event = sanitizeTransaction({ spans: Array.from({ length: 150 }, () => ({ op: 'PRIVATE', status: 'PRIVATE', description: 'PRIVATE' })) });
  assert.equal(event.spans.length, 100);
  assert.doesNotMatch(JSON.stringify(event), /PRIVATE/);
});

// Generate the real worker from vite.config.js over a stub build, which skips
// the slow application build.
test('the worker reuses hashed assets, revisions the offline page and skips icons', async (t) => {
  const outDir = mkdtempSync(join(tmpdir(), 'rondo-worker-'));
  t.after(() => rmSync(outDir, { recursive: true, force: true }));
  const hashed = [
    'assets/main-AAAAAAAA.css',
    'assets/main-AAAAAAAA.js',
    'assets/montserrat-latin-600-normal-AAAAAAAA.woff2',
    'assets/rolldown-runtime-AAAAAAAA.js',
    'assets/vendor-AAAAAAAA.js',
  ];
  for (const name of [...hashed, 'offline.html', 'icons/icon-192x192.png', 'assets/Teams-AAAAAAAA.js']) {
    mkdirSync(dirname(join(outDir, name)), { recursive: true });
    writeFileSync(join(outDir, name), name);
  }

  const root = fileURLToPath(new URL('../../', import.meta.url));
  const config = await resolveConfig({ root, logLevel: 'silent', build: { outDir } }, 'build');
  await config.plugins.find(({ name }) => name === 'vite-plugin-pwa').api.generateSW();

  const worker = readFileSync(join(outDir, 'sw.js'), 'utf8');
  const entries = [...worker.matchAll(/"?url"?:\s*"([^"]+)",\s*"?revision"?:\s*(null|"[^"]+")/g)];
  const precache = Object.fromEntries(entries.map(([, url, revision]) => [url, JSON.parse(revision)]));
  const prefix = '/wp-content/themes/rondo-club/dist/';

  // A new offline page keeps its URL, so only a revision makes browsers fetch it.
  assert.match(precache[`${prefix}offline.html`], /^[0-9a-f]{32}$/);
  delete precache[`${prefix}offline.html`];
  assert.deepEqual(precache, Object.fromEntries(hashed.map((name) => [prefix + name, null])));
});
