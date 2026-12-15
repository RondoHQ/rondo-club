import { feeListQuery } from '@/hooks/useFees';
import api, { prmApi, wpApi } from './client';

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

export const contributionInvoices = {
  queryKey: ['invoices', contributionView],
  queryFn: async () => (await prmApi.getInvoices(contributionView)).data,
  staleTime: 30_000,
};

export function preloadPageData(client, path, user) {
  if (path === '/financien/contributie' && user?.can_access_financieel) {
    void client.prefetchQuery(feeListQuery(contributionView));
    void client.prefetchQuery(contributionInvoices);
  }
  if (path === '/teams' && user?.can_access_teams) void client.prefetchQuery(teamsListQuery);
  if (path === '/people' && user?.is_kader) void client.prefetchQuery(preferencesQuery);
}
