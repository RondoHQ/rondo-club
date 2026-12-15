// A completed job can stay in WordPress for months. Only refresh on a live transition.
export async function pollInvoiceJob(client, keys, api, processBatches) {
  const running = client.getQueryData(keys.bulkJob)?.status === 'running';
  const { data } = running && processBatches
    ? await api.processBulkInvoiceJob()
    : await api.getBulkInvoiceJobStatus();

  if (running && data?.status === 'done') {
    await Promise.all([
      client.invalidateQueries({ queryKey: keys.list({}) }),
      client.invalidateQueries({ queryKey: ['invoices'] }),
      client.invalidateQueries({ queryKey: ['sidebar', 'invoices', 'count'] }),
    ]);
  }
  return data;
}
