import test from 'node:test';
import assert from 'node:assert/strict';
import { QueryClient } from '@tanstack/react-query';
import { pollInvoiceJob } from '../../src/utils/invoiceJob.js';

const keys = { bulkJob: ['fees', 'bulk-job'], list: params => ['fees', 'list', params] };
const watched = [keys.list({ view: 'dashboard' }), ['invoices', { view: 'dashboard' }], ['sidebar', 'invoices', 'count']];

for (const admin of [true, false]) {
  test('only a running job triggers one refresh on completion, admin=' + admin, async () => {
    const client = new QueryClient();
    const calls = [];
    const api = {
      getBulkInvoiceJobStatus: async () => { calls.push('status'); return { data: { status: 'done' } }; },
      processBulkInvoiceJob: async () => { calls.push('process'); return { data: { status: 'done' } }; },
    };
    const reset = () => watched.forEach(key => client.setQueryData(key, {}));
    const poll = async () => client.setQueryData(keys.bulkJob, await pollInvoiceJob(client, keys, api, admin));
    reset();
    await poll();
    assert.ok(watched.every(key => !client.getQueryState(key).isInvalidated));
    client.setQueryData(keys.bulkJob, { status: 'running' });
    await poll();
    assert.ok(watched.every(key => client.getQueryState(key).isInvalidated));
    reset();
    await poll();
    assert.ok(watched.every(key => !client.getQueryState(key).isInvalidated));
    assert.deepEqual(calls, ['status', admin ? 'process' : 'status', 'status']);
    client.clear();
  });
}
