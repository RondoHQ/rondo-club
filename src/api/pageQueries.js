import { disciplineCasesQuery, disciplineTeamsQuery, uninvoicedDisciplineCountQuery } from '@/hooks/useDisciplineCases';
import { allInvoicedCaseIdsQuery, invoiceQuery, invoiceTableQuery, invoiceTableStatus } from '@/hooks/useInvoices';
import { feeListQuery } from '@/hooks/useFees';
import { personDetailQuery } from '@/hooks/usePeople';
import api, { wpApi } from './client';

export const teamsListQuery = {
  queryKey: ['teams'],
  queryFn: async () => (await wpApi.getTeams({
    per_page: 100,
    _fields: 'id,title,fields,player_count,staff_count',
  })).data,
};

export const preferencesQuery = {
  queryKey: ['user', 'list-preferences'],
  queryFn: async () => (await api.get('/rondo/v1/user/list-preferences')).data,
};

export const contributionView = { view: 'contribution' };

export const contributionInvoices = invoiceQuery(contributionView);
export const financeInvoices = invoiceQuery({ view: 'dashboard' });
export const financeFees = feeListQuery({ view: 'dashboard' });

export function preloadPerson(client, path, user) {
  const match = /^\/people\/([1-9]\d*)\/?$/.exec(path);
  if (match && user?.is_kader) void client.prefetchQuery(personDetailQuery(match[1]));
}

export function preloadPageData(client, path, user, rawStatus = null) {
  preloadPerson(client, path, user);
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
  if (path === '/people' && user?.is_kader) void client.prefetchQuery(preferencesQuery);
}
