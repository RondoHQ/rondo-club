import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { buildPeopleExportRows } from '../../src/pages/People/peopleExport.js';
import { fetchAllPeoplePages } from '../../src/api/fetchAllPeoplePages.js';
import { buildCsv } from '../../src/utils/csvExport.js';
import * as listColumns from '../../src/utils/personListColumns.js';

const person = {
  id: 1, first_name: 'Zoë', infix: 'van', last_name: 'Dijk', team_id: 12, modified: '2026-10-30T12:30:00',
  fields: { email_1: 'hidden@example.test', birthdate: '2000-01-02', knvb_id: 'ABCD123', active: false, count: 0,
    addresses: [{ street_name: 'Sportlaan', house_number: 12, house_number_addition: 'A', postal_code: '1234 AB', city: 'Wijchen', country: 'Nederland' }],
  },
};
const column = (id, label = id, type = 'core') => ({ id, label, type });

test('exports exactly the visible columns in their selected order, including address parts', () => {
  const columns = [column('city', 'Plaats'), column('last_name', 'Achternaam'), column('address', 'Adres'), column('first_name', 'Voornaam')];
  assert.deepEqual(buildPeopleExportRows([person], columns), [
    ['Plaats', 'Achternaam', 'Adres', 'Voornaam'], ['Wijchen', 'van Dijk', 'Sportlaan 12A', 'Zoë'],
  ]);
  assert.ok(!buildCsv(buildPeopleExportRows([person], columns)).includes('hidden@example.test'));
  assert.deepEqual(buildPeopleExportRows([person], [column('first_name')]), [['first_name'], ['Zoë']]);
});

test('exports canonical custom fields, dates, false and zero without dropping values', () => {
  const columns = [column('knvb_id'), column('birthdate'), column('modified'), column('active', 'Actief', 'true_false'), column('count', 'Aantal', 'number'), column('missing')];
  assert.deepEqual(buildPeopleExportRows([person], columns)[1], ['ABCD123', '2000-01-02', '2026-10-30', 'Nee', 0, '']);
  assert.equal(buildPeopleExportRows([person], [column('alias')], { alias: { canonical_name: 'knvb_id', type: 'text' } })[1][0], 'ABCD123');
});

// Startup of the people list. Kept together with its imports.
import { after, before, beforeEach } from 'node:test';
import { fileURLToPath } from 'node:url';
import { createElement } from 'react';
import { renderToString } from 'react-dom/server';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { createServer } from 'vite';

let server;
let api;
let requests;

// Load the real modules, including their "@/" imports, and answer in place of the network.
before(async () => {
  globalThis.window = { location: { pathname: '/people', search: '' }, rondoConfig: {} };
  server = await createServer({
    root: fileURLToPath(new URL('../..', import.meta.url)),
    configFile: false,
    appType: 'custom',
    logLevel: 'error',
    optimizeDeps: { noDiscovery: true },
    resolve: { alias: { '@': fileURLToPath(new URL('../../src', import.meta.url)) } },
    server: { middlewareMode: true, hmr: false, watch: null, ws: false },
  });
  api = (await server.ssrLoadModule('/src/api/client.js')).default;
});
after(() => server?.close());
beforeEach(() => {
  requests = [];
  api.defaults.adapter = async config => {
    requests.push(config);
    return { data: { case_ids: [], count: 0 }, status: 200, statusText: 'OK', headers: {}, config };
  };
});

const kader = { id: 1, is_kader: true };

async function settled(client) {
  while (client.isFetching()) await new Promise(resolve => { setTimeout(resolve, 1); });
}

test('list preferences are requested once, however many callers ask for them', async () => {
  const { preferencesQuery, preloadPageData } = await server.ssrLoadModule('/src/api/pageQueries.js');
  const client = new QueryClient({ defaultOptions: { queries: { staleTime: 5 * 60 * 1000 } } });
  preloadPageData(client, '/people', kader);
  preloadPageData(client, '/people', kader);
  await client.fetchQuery(preferencesQuery);
  preloadPageData(client, '/people', kader);
  assert.deepEqual(requests.map(request => request.url), ['/rondo/v1/user/list-preferences']);
  client.clear();
});

test('no other first page and no account without staff access requests list preferences', async () => {
  const { preloadPageData, preferencesQuery } = await server.ssrLoadModule('/src/api/pageQueries.js');
  const client = new QueryClient();
  for (const path of ['/', '/people/12', '/people/jubilarissen', '/people/onboarding', '/teams', '/profile']) {
    preloadPageData(client, path, kader);
  }
  preloadPageData(client, '/people', { id: 2, is_kader: false });
  preloadPageData(client, '/people', undefined);
  await settled(client);
  assert.equal(client.getQueryState(preferencesQuery.queryKey), undefined);
  assert.ok(!requests.some(request => request.url.includes('list-preferences')));
  client.clear();
});

// Every first page with its own data: who may see it, and exactly what it asks for.
const caseTeams = '/wp/v2/teams?per_page=100&_fields=id,fields.activiteit';
const firstPages = [
  ['/teams', null, { can_access_teams: true }, ['/wp/v2/teams?per_page=100&_fields=id,title,fields,player_count,staff_count']],
  ['/tuchtzaken', null, { can_access_fairplay: true, current_discipline_season_id: 7 }, ['/rondo/v1/discipline-cases?seizoen=7', caseTeams]],
  ['/tuchtzaken', null, { can_access_fairplay: true, can_edit_financieel: true, current_discipline_season_id: null },
    ['/rondo/v1/invoices/all-invoiced-cases', '/rondo/v1/discipline-cases', caseTeams]],
  ['/financien', null, { can_access_financieel: true },
    ['/rondo/v1/discipline-cases/uninvoiced-count', '/rondo/v1/invoices?view=dashboard', '/rondo/v1/fees?view=dashboard']],
  ['/financien/facturen', null, { can_access_financieel: true }, ['/rondo/v1/invoices?view=table&table_status=unpaid']],
  ['/financien/facturen', 'all', { can_access_financieel: true }, ['/rondo/v1/invoices?view=table&table_status=']],
  ['/financien/facturen', 'overdue', { can_access_financieel: true }, ['/rondo/v1/invoices?view=table&table_status=overdue']],
  ['/financien/contributie', null, { can_access_financieel: true }, ['/rondo/v1/fees?view=contribution', '/rondo/v1/invoices?view=contribution']],
];
const allFlags = { can_access_teams: true, can_access_fairplay: true, can_edit_financieel: true, can_access_financieel: true };

function requestedUrls() {
  return requests.map(({ url, params = {} }) => {
    const query = Object.entries(params).map(([key, value]) => `${key}=${value}`).join('&');
    return query ? `${url}?${query}` : url;
  }).sort();
}

test('each first page requests exactly its own data, once, and nothing without permission', async () => {
  const { preloadPageData } = await server.ssrLoadModule('/src/api/pageQueries.js');
  for (const [path, status, flags, urls] of firstPages) {
    const label = `${path} ${status} ${Object.keys(flags)}`;
    const client = new QueryClient({ defaultOptions: { queries: { staleTime: 5 * 60 * 1000 } } });
    requests = [];
    preloadPageData(client, path, { ...kader, ...flags }, status, null);
    // The layout asks again when it renders: once while loading, once with the answers in.
    preloadPageData(client, path, { ...kader, ...flags }, status);
    await settled(client);
    preloadPageData(client, path, { ...kader, ...flags }, status);
    await settled(client);
    assert.deepEqual(requestedUrls(), [...urls].sort(), label);
    client.clear();

    requests = [];
    const others = Object.fromEntries(Object.entries(allFlags).filter(([flag]) => !(flag in flags)));
    preloadPageData(client, path, { ...kader, ...others, current_discipline_season_id: 7 }, status, null);
    preloadPageData(client, path, undefined, status, null);
    await settled(client);
    assert.deepEqual(requestedUrls(), [], `${label}, without permission`);
    client.clear();
  }
});

test('the embedded profile replaces the profile requests only for its own user and person', async () => {
  const { personShiftsQuery, preloadPageData } = await server.ssrLoadModule('/src/api/pageQueries.js');
  const { personDetailQuery } = await server.ssrLoadModule('/src/hooks/usePeople.js');
  const snapshot = {
    userId: 1,
    person: { id: 12, fields: { first_name: 'Zoë' } },
    shifts: { person_id: 12, shifts: ['embedded'] },
    finance: { fee: { amount: 5 }, history: { invoices: [] } },
  };
  const load = async (user, path = '/people/12') => {
    requests = [];
    const client = new QueryClient({ defaultOptions: { queries: { staleTime: 5 * 60 * 1000 } } });
    preloadPageData(client, path, user, null, snapshot);
    preloadPageData(client, path, user);
    await settled(client);
    const id = path.split('/').pop();
    const result = {
      person: client.getQueryData(personDetailQuery(id).queryKey),
      shifts: client.getQueryData(personShiftsQuery(id).queryKey),
      urls: requestedUrls(),
    };
    client.clear();
    return result;
  };

  const own = await load({ ...kader, can_access_financieel: true });
  assert.equal(own.person.first_name, 'Zoë');
  assert.deepEqual(own.shifts, snapshot.shifts);
  assert.deepEqual(own.urls, []);

  for (const [user, id] of [[{ ...kader, id: 2 }, 12], [kader, 13]]) {
    const other = await load(user, `/people/${id}`);
    assert.equal(other.person.first_name, '');
    assert.notDeepEqual(other.shifts, snapshot.shifts);
    assert.deepEqual(other.urls, [`/rondo/v1/people/${id}/shifts`, `/wp/v2/people/${id}?_embed=true&profile_references=1`]);
  }
  assert.deepEqual((await load({ id: 1, is_kader: false })).urls, []);
});

test('only teams beyond the first 100 names are looked up', async () => {
  const { missingTeamIds } = await server.ssrLoadModule('/src/pages/People/peopleListUtils.js');
  const names = Array.from({ length: 100 }, (_, index) => ({ id: index + 1 }));
  assert.deepEqual(missingTeamIds([100, 7, 1], names), []);
  assert.deepEqual(missingTeamIds([120, 7, 101], names), [101, 120]);
  // A coordinator sees only assigned teams: a hidden team is not requested again.
  assert.deepEqual(missingTeamIds([120, 7], names.slice(0, 20)), []);
  assert.deepEqual(missingTeamIds([120, 7], []), []);
  // The names could not be loaded.
  assert.deepEqual(missingTeamIds([9, 7], undefined), [7, 9]);
});

test('team names do not share a query with other team data', async () => {
  const { teamNamesQuery, teamsListQuery } = await server.ssrLoadModule('/src/api/pageQueries.js');
  // "Team instellen..." in the people list keeps { id, name } under this key, not posts.
  assert.notDeepEqual(teamNamesQuery.queryKey, ['teams', 'bulk-organization-options']);
  assert.notDeepEqual(teamNamesQuery.queryKey, teamsListQuery.queryKey);
});

test('column widths saved in this browser do not count as loaded preferences', async t => {
  t.after(() => { delete globalThis.localStorage; });
  const { useListPreferences } = await server.ssrLoadModule('/src/hooks/useListPreferences.js');
  const states = [];
  function Probe() {
    const { isLoading, preferences } = useListPreferences();
    states.push({ isLoading, widths: preferences?.column_widths });
    return null;
  }
  const render = client => renderToString(createElement(QueryClientProvider, { client }, createElement(Probe)));

  globalThis.localStorage = { getItem: () => '{"first_name":222}', setItem() {} };
  const client = new QueryClient();
  render(client);
  client.setQueryData(['user', 'list-preferences'], { visible_columns: ['first_name'], column_widths: { first_name: 180 } });
  render(client);
  client.clear();
  assert.deepEqual(states, [
    { isLoading: true, widths: { first_name: 222 } },
    { isLoading: false, widths: { first_name: 180 } },
  ]);
});

test('formats team names, characteristics, membership labels and selected shift columns only', () => {
  const row = { ...person, characteristics: { playing_member: true, knvb_known: true, parent: true, volunteer: true },
    shift_progress: { status: 'planned', planned: 2, required: 3, family: true } };
  const columns = [column('team'), column('characteristics'), column('type_lid'), column('shift_status'), column('shift_planned')];
  assert.deepEqual(buildPeopleExportRows([row], columns, {}, { 12: 'JO19-1' })[1], [
    'JO19-1', 'Spelend lid, KNVB bekend, Ouder/verzorger, Vrijwilliger', 'Bondslid', 'Voldoende ingepland (Inclusief gezin)', 2,
  ]);
  assert.equal(buildPeopleExportRows([row], [column('first_name')])[0].length, 1);
});

test('serializes multi-values and structured custom fields without leaking object internals', () => {
  const row = { fields: { choices: ['A', 'B'], relation: [{ ID: 5, post_title: 'Club', secret: 'private' }, 9], image: { url: 'https://example.test/image.png' }, link: { title: 'Example', url: 'https://example.test/' } } };
  const columns = [column('choices', 'Keuzes', 'checkbox'), column('relation', 'Relatie', 'relationship'), column('image', 'Foto', 'image'), column('link', 'Link', 'link')];
  assert.deepEqual(buildPeopleExportRows([row], columns)[1], ['A, B', 'Club, #9', 'https://example.test/image.png', 'https://example.test/']);
});

test('keeps CSV quoting and blocks spreadsheet formulas in newly selectable text fields', () => {
  const row = { ...person, first_name: '=1+1', fields: { note: 'Hallo; "Zoë"\nTweede regel', unsafe: '\t@SUM(1)', count: -2 } };
  const columns = [column('first_name'), column('note'), column('unsafe'), column('count', 'Aantal', 'number')];
  const rows = buildPeopleExportRows([row], columns);
  assert.equal(rows[1][0], "'=1+1"); assert.equal(rows[1][2], "'\t@SUM(1)"); assert.equal(rows[1][3], -2);
  assert.match(buildCsv(rows), /"Hallo; ""Zoë""\nTweede regel"/);
});

test('export includes every filtered page beyond 100 in order and forwards filters', async () => {
  const calls = [];
  const people = await fetchAllPeoplePages(async params => {
    calls.push(params);
    return { data: { total_pages: 3, people: Array.from({ length: params.page === 3 ? 5 : 100 }, (_, i) => ({ ...person, first_name: `Lid ${(params.page - 1) * 100 + i + 1}` })) } };
  }, { page: 9, per_page: 20, type_lid: 'Bondslid', order: 'asc' });
  assert.equal(people.length, 205);
  assert.deepEqual(calls.map(call => call.page), [1, 2, 3]);
  assert.ok(calls.every(call => call.per_page === 100 && call.type_lid === 'Bondslid' && call.order === 'asc'));
  const rows = buildPeopleExportRows(people, [column('first_name', 'Voornaam')]);
  assert.equal(rows.length, 206); assert.equal(rows[205][0], 'Lid 205');
});

test('a failed subsequent page rejects the complete export', async () => {
  await assert.rejects(fetchAllPeoplePages(async ({ page }) => {
    if (page === 2) throw new Error('Unavailable');
    return { data: { total_pages: 2, people: [person] } };
  }), /Unavailable/);
});

// A field that is read but not requested is silently shown and exported as empty.
for (const [page, constant] of [
  ['VOG/VOGList', 'VOG_LIST_COLUMNS'],
  ['VOG/VOGUpcoming', 'VOG_UPCOMING_COLUMNS'],
  ['People/PeopleOnboarding', 'ONBOARDING_COLUMNS'],
]) {
  test(`${page} requests exactly the person fields it reads`, () => {
    const source = readFileSync(new URL(`../../src/pages/${page}.jsx`, import.meta.url), 'utf8');
    const lists = source.match(/useFilteredPeople\(/g).length;
    assert.equal(source.split(`listColumns: ${constant}`).length - 1, lists, 'every people list passes the shared columns');

    const reads = [...source.matchAll(/\bfields(?:\?\.|\.)?(?:\['(\w+)'\]|(?<=\.)(\w+))/g)].map(([, quoted, plain]) => quoted ?? plain);
    const columns = reads.map(name => name.replace(/^email_\d$/, 'email').replace(/^(mobile|telephone)_\d$/, 'phone'));
    assert.deepEqual([...new Set(columns)].sort(), listColumns[constant].split(',').sort());
  });
}
