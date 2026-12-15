import { disciplineCasesQuery, disciplineNamesQuery, disciplineTeamsQuery } from '@/hooks/useDisciplineCases';
import { allInvoicedCaseIdsQuery, invoiceQuery, invoiceTableQuery, invoiceTableStatus } from '@/hooks/useInvoices';
import { feeListQuery } from '@/hooks/useFees';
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

export function preloadPageData(client, path, user, rawStatus = null) {
  const finance = path === '/financien' && user?.can_access_financieel;
  const fairplay = path === '/tuchtzaken' && user?.can_access_fairplay;
  if (finance || (fairplay && user.can_edit_financieel)) {
    void client.prefetchQuery(allInvoicedCaseIdsQuery);
  }
  if ((finance || fairplay) && user.current_discipline_season_id !== undefined) {
    const query = disciplineCasesQuery(user.current_discipline_season_id);
    if (fairplay) {
      void client.prefetchQuery(disciplineTeamsQuery(user.id));
      void client.fetchQuery(query).then(cases => {
        const names = disciplineNamesQuery(user.id, cases);
        if (names.enabled) return client.prefetchQuery(names);
      }).catch(() => {}); // The mounted query handles errors.
    } else {
      void client.prefetchQuery(query);
    }
  }
  if (finance) {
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
