import { after, before, test } from 'node:test';
import assert from 'node:assert/strict';
import { fileURLToPath } from 'node:url';
import { createElement as h } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { MemoryRouter } from 'react-router-dom';
import { QueryClient, QueryClientProvider, QueryObserver } from '@tanstack/react-query';
import { createServer } from 'vite';
import { currentSchedule } from '../../src/utils/teamSchedule.js';

const NOTE = 'Nieuwste gegevens ophalen…';
const OUTDATED = 'kunnen verouderd zijn';
const NONE = 'Geen wedstrijden in deze periode';
const match = { id: '1', date: '2026-10-20', starts_at: '2026-10-20T15:00:00+02:00', time: '15:00', time_known: true, home: true, home_team: 'Club 2', away_team: 'Tegenstander', status: 'Te spelen' };
const feed = (extra) => ({ season: '2026-2027', matched: true, matches: [match], stale: false, updated_at: '2026-10-19T10:00:00+00:00', calendar_url: 'https://example.test/a.ics', ...extra });
const stored = feed({ stored: true });

let server;
let TeamMatches;
before(async () => {
  globalThis.window = { rondoConfig: {}, location: { href: 'https://example.test/' }, addEventListener() {} };
  const root = fileURLToPath(new URL('../../', import.meta.url));
  server = await createServer({ configFile: false, root, logLevel: 'error', appType: 'custom', server: { middlewareMode: true, ws: false, watch: null }, optimizeDeps: { noDiscovery: true }, resolve: { alias: { '@': `${root}src` } } });
  TeamMatches = (await server.ssrLoadModule('/src/pages/Teams/TeamMatches.jsx')).default;
});
after(async () => {
  await server?.close();
  delete globalThis.window;
});

/** Render the real tab with the given state of the normal and the stored request. */
function render({ fresh, error, fetching = false, last, settings = { teams: [] } }) {
  const client = new QueryClient({ defaultOptions: { queries: { retryOnMount: false, refetchOnMount: false, gcTime: Infinity } } });
  const set = (key, state) => client.getQueryCache().build(client, { queryKey: key }).setState({ status: state.error ? 'error' : state.data ? 'success' : 'pending', dataUpdatedAt: state.data ? Date.now() : 0, ...state });
  set(['team-matches', '9'], { data: fresh, error: error || null, fetchStatus: fetching ? 'fetching' : 'idle' });
  if (last) set(['team-matches-stored', '9'], { data: last });
  if (settings) set(['match-compensation', 'settings'], { data: settings });
  const html = renderToStaticMarkup(h(QueryClientProvider, { client }, h(MemoryRouter, null, h(TeamMatches, { teamId: '9' }))));
  client.clear();
  return html;
}

test('the stored schedule is only shown with the note, and the normal answer replaces both', () => {
  const cancelled = feed({ stored: true, matches: [{ ...match, cancelled: true, status: 'Afgelast' }] });
  for (const last of [stored, cancelled, feed({ stored: true, stale: true })]) {
    const html = render({ fetching: true, last });
    assert.match(html, /Club 2 - Tegenstander/);
    assert.ok(html.includes(NOTE));
  }
  const html = render({ fresh: feed({ matches: [{ ...match, time: '17:00' }] }), last: cancelled });
  assert.match(html, /17:00/);
  assert.ok(!html.includes('Afgelast') && !html.includes(NOTE) && !html.includes(OUTDATED));
});

test('a repeated normal request, or one of another visitor, also shows the note', () => {
  assert.ok(render({ fresh: feed(), fetching: true }).includes(NOTE));
  const busy = feed({ refreshing: true, matches: [] });
  assert.ok(render({ fresh: busy }).includes(NOTE) && !render({ fresh: busy }).includes(NONE));
  assert.ok(render({ fresh: busy, error: new Error('timeout') }).includes(OUTDATED));
});

test('an empty period is never claimed from stored data while the refresh runs', () => {
  const empty = feed({ stored: true, matches: [] });
  const during = render({ fetching: true, last: empty });
  assert.ok(during.includes(NOTE) && !during.includes(NONE));
  assert.ok(!render({ error: new Error('timeout'), last: empty }).includes(NONE));
  assert.ok(render({ fresh: feed({ matches: [] }), last: stored }).includes(NONE));
});

test('a failed normal request keeps the list and says that it may be outdated', () => {
  for (const state of [{ last: stored }, { fresh: feed() }]) {
    const html = render({ ...state, error: new Error('timeout') });
    assert.match(html, /Club 2 - Tegenstander/);
    assert.ok(html.includes(OUTDATED) && html.includes('Opnieuw proberen') && !html.includes(NOTE));
  }
  const refused = render({ error: Object.assign(new Error(), { response: { status: 403, data: { message: 'Geen toegang' } } }), last: stored });
  assert.ok(refused.includes('Geen toegang') && !refused.includes('Tegenstander'));
});

test('nothing stored waits for the normal request as before', () => {
  assert.match(render({ fetching: true, last: { stored: false } }), /Wedstrijden ophalen…/);
  assert.match(render({ error: new Error('timeout'), last: { stored: false } }), /role="alert"/);
  // The registration button must not appear above an already visible stored list.
  assert.match(render({ fetching: true, last: stored, settings: null }), /Wedstrijden ophalen…/);
});

test('a stored answer that arrives after the normal one does not replace it', async () => {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  const answers = {};
  const observe = (key) => new QueryObserver(client, { queryKey: [key], queryFn: () => new Promise(resolve => { answers[key] = resolve; }) });
  const fresh = observe('fresh');
  const last = observe('stored');
  const stop = [fresh.subscribe(() => {}), last.subscribe(() => {})];
  const current = () => currentSchedule(fresh.getCurrentResult(), last.getCurrentResult());
  const settle = () => new Promise(resolve => setTimeout(resolve, 10));
  await settle();
  assert.equal(current().isLoading, true);
  const newest = feed();
  answers.fresh(newest);
  await settle();
  answers.stored(stored);
  await settle();
  assert.deepEqual(last.getCurrentResult().data, stored);
  assert.deepEqual(current(), { data: newest, isLoading: false, refreshing: false, outdated: false });
  stop.forEach(unsubscribe => unsubscribe());
  client.clear();
});
