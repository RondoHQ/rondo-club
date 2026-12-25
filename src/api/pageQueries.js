import { disciplineCasesQuery, disciplineTeamsQuery, uninvoicedDisciplineCountQuery } from '@/hooks/useDisciplineCases';
import { allInvoicedCaseIdsQuery, invoiceQuery, invoiceTableQuery, invoiceTableStatus } from '@/hooks/useInvoices';
import { feeKeys, feeListQuery, personHistoryQuery, preloadPersonFinance } from '@/hooks/useFees';
import { personDetailQuery, transformPerson } from '@/hooks/usePeople';
import api, { wpApi, prmApi } from './client';

export const teamsListQuery = {
  queryKey: ['teams'],
  queryFn: async () => (await wpApi.getTeams({
    per_page: 100,
    _fields: 'id,title,fields,player_count,staff_count',
  })).data,
};

// WordPress returns at most 100 teams per request, so a full answer may be incomplete.
export const teamNamesQuery = {
  queryKey: ['teams', 'names'],
  queryFn: async () => (await wpApi.getTeams({ per_page: 100, _fields: 'id,title' })).data,
};

export const preferencesQuery = {
  queryKey: ['user', 'list-preferences'],
  queryFn: async () => (await api.get('/rondo/v1/user/list-preferences')).data,
};

export const contributionView = { view: 'contribution' };

export const contributionInvoices = invoiceQuery(contributionView);
export const financeInvoices = invoiceQuery({ view: 'dashboard' });
export const financeFees = feeListQuery({ view: 'dashboard' });

export function personShiftsQuery(id) {
  return {
    queryKey: ['people', id, 'shifts'],
    queryFn: async () => (await prmApi.getPersonShifts(id)).data,
    staleTime: 60 * 1000,
  };
}

function preloadPerson(client, path, user, snapshot) {
  const match = /^\/people\/([1-9]\d*)\/?$/.exec(path);
  if (!match || !user?.is_kader) return;
  const id = match[1];
  const detail = personDetailQuery(id);
  const shifts = personShiftsQuery(id);
  const season = new URLSearchParams(window.location.search).get('financeSeason') || '';
  if (snapshot?.userId === user.id && snapshot?.person?.id === Number(id)) {
    client.setQueryData(detail.queryKey, transformPerson(snapshot.person));
    if (snapshot.shifts?.person_id === Number(id)) client.setQueryData(shifts.queryKey, snapshot.shifts);
    if (!season && user.can_access_financieel && snapshot.finance?.fee && snapshot.finance.history) {
      client.setQueryData(personHistoryQuery(Number(id)).queryKey, snapshot.finance.history);
      client.setQueryData(feeKeys.person(Number(id), {}), snapshot.finance.fee);
    }
  }
  // Fresh keys are skipped. Missing or denied responses still use the regular API.
  void client.prefetchQuery(detail);
  void client.prefetchQuery(shifts);
  if (user.can_access_financieel) preloadPersonFinance(client, Number(id), season);
}

// The people list waits for these, so that saved columns reach its request.
function preloadPeopleList(client, path, user) {
  if (/^\/people\/?$/.test(path) && user?.is_kader) void client.prefetchQuery(preferencesQuery);
}

// main.jsx calls this before the app renders, with the profile embedded in the page as snapshot.
export function preloadPageData(client, path, user, rawStatus = null, snapshot) {
  preloadPerson(client, path, user, snapshot);
  const finance = path === '/financien' && user?.can_access_financieel;
  const fairplay = path === '/tuchtzaken' && user?.can_access_fairplay;
  if (fairplay && user.can_edit_financieel) {
    void client.prefetchQuery(allInvoicedCaseIdsQuery);
  }
  if (fairplay && user.current_discipline_season_id !== undefined) {
    void client.prefetchQuery(disciplineCasesQuery(user.current_discipline_season_id, user.id));
    void client.prefetchQuery(disciplineTeamsQuery(user.id));
  }
  if (finance) {
    void client.prefetchQuery(uninvoicedDisciplineCountQuery);
    void client.prefetchQuery(financeInvoices);
    void client.prefetchQuery(financeFees);
  }
  if (path === '/financien/facturen' && user?.can_access_financieel) {
    void client.prefetchQuery(invoiceTableQuery(invoiceTableStatus(rawStatus)));
  }
  if (path === '/financien/contributie' && user?.can_access_financieel) {
    void client.prefetchQuery(feeListQuery(contributionView));
    void client.prefetchQuery(contributionInvoices);
  }
  if (path === '/teams' && user?.can_access_teams) void client.prefetchQuery(teamsListQuery);
  preloadPeopleList(client, path, user);
}
