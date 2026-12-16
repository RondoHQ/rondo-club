import { useQuery, useQueryClient } from '@tanstack/react-query';
import { pollInvoiceJob } from '@/utils/invoiceJob';
import { prmApi } from '@/api/client';

/**
 * Query keys for fee data
 */
export const feeKeys = {
  all: ['fees'],
  list: (params) => [...feeKeys.all, 'list', params],
  summary: (params) => [...feeKeys.all, 'summary', params],
  person: (personId, params) => [...feeKeys.all, 'person', personId, params],
  bulkJob: ['fees', 'bulk-job'],
  billingSettings: (season) => ['fees', 'billing-settings', season],
};

export function feeListQuery(params = {}) {
  return {
    queryKey: feeKeys.list(params),
    queryFn: async () => (await prmApi.getFeeList(params)).data,
  };
}

export function useFeeList(params = {}) {
  return useQuery(feeListQuery(params));
}

export function useFeeForecast(enabled) {
  const params = { forecast: true };
  return useQuery({
    enabled,
    queryKey: feeKeys.summary(params),
    queryFn: async () => (await prmApi.getFeeSummary(params)).data,
  });
}

export function personHistoryQuery(personId, season = '') {
  return {
    queryKey: ['invoices', 'person', personId, 'history', season],
    queryFn: async () => (await prmApi.getPersonFinanceHistory(personId, season ? { season } : {})).data,
  };
}

// Share the initial transport, while keeping independent cache keys for invoice
// mutations, fee recalculation, and historical season changes.
export function preloadPersonFinance(client, personId, season) {
  let pending;
  const load = () => {
    pending ??= prmApi.getPersonFinanceHistory(personId, { view: 'profile', season: season || undefined })
      .then(response => response.data)
      .finally(() => { pending = undefined; });
    return pending;
  };
  void client.prefetchQuery({
    queryKey: personHistoryQuery(personId, season).queryKey,
    queryFn: async () => (await load()).history,
  });
  void client.prefetchQuery({
    queryKey: feeKeys.person(personId, {}),
    queryFn: async () => (await load()).fee,
  });
}

/**
 * Hook for fetching fee data for a single person
 *
 * @param {number} personId - The person ID
 * @param {Object} params - Optional params (season filter)
 * @returns {Object} Query result with data, isLoading, error
 */
export function usePersonFee(personId, params = {}) {
  return useQuery({
    queryKey: feeKeys.person(personId, params),
    queryFn: async () => {
      const response = await prmApi.getPersonFee(personId, params);
      return response.data;
    },
    enabled: !!personId,
  });
}

/**
 * Hook for polling bulk invoice job status.
 * Automatically refetches every 2 seconds while a job is running.
 *
 * @param {boolean} processBatches - Whether polling may process the next batch.
 * @returns {Object} Query result with data (job status), isLoading, error
 */
export function useBulkInvoiceJob(processBatches = false) {
  const client = useQueryClient();
  return useQuery({
    queryKey: feeKeys.bulkJob,
    refetchOnMount: 'always',
    queryFn: () => pollInvoiceJob(client, feeKeys, prmApi, processBatches),
    refetchInterval: (query) => {
      return query.state.data?.status === 'running' ? 2000 : false;
    },
  });
}

/**
 * Hook for fetching billing settings for a season.
 *
 * @param {string} season - Season key (e.g. '2025-2026')
 * @returns {Object} Query result with data, isLoading, error
 */
export function useBillingSettings(season) {
  return useQuery({
    queryKey: feeKeys.billingSettings(season),
    queryFn: async () => {
      const response = await prmApi.getBillingSettings({ season });
      return response.data;
    },
    enabled: !!season,
  });
}
