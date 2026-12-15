import { invoiceQuery, invoiceTableQuery, invoiceTableStatus } from '@/hooks/useInvoices';
import { feeListQuery, feeSummaryQuery } from '@/hooks/useFees';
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
  if (path === '/financien' && user?.can_access_financieel) {
    void client.prefetchQuery(financeInvoices);
    void client.prefetchQuery(financeFees);
    void client.prefetchQuery(feeSummaryQuery());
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
