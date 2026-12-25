import { afterEach, beforeEach, mock, test } from 'node:test';
import assert from 'node:assert/strict';
import axios from 'axios';
import { recoverStalledReads } from '../../src/api/stalled-reads.js';

beforeEach(() => mock.timers.enable({ apis: ['setTimeout'] }));
afterEach(() => { mock.timers.reset(); setOnline(true); });

function setOnline(onLine) {
  Object.defineProperty(globalThis, 'navigator', { value: { onLine }, configurable: true });
}
setOnline(true);

const flush = () => new Promise(resolve => setImmediate(resolve));

// Every request the server sees, each answered by hand.
function setup() {
  const sent = [];
  const api = axios.create({
    adapter: recoverStalledReads(config => new Promise((resolve, reject) => {
      const answer = data => resolve({ data, status: 200, headers: {}, config });
      config.signal?.addEventListener('abort', () => reject(new axios.CanceledError()));
      sent.push({ config, answer, fail: reject });
    })),
  });
  return { api, sent, wait: async ms => { await flush(); mock.timers.tick(ms); await flush(); } };
}

test('sends an unanswered read once more and leaves the first pending', async () => {
  const { api, sent, wait } = setup();
  const result = api.get('/rondo/v1/my-shifts', { params: { season: '2026' } });
  await wait(9999);
  assert.equal(sent.length, 1);
  await wait(1);
  assert.equal(sent.length, 2);
  assert.equal(sent[1].config.url, '/rondo/v1/my-shifts?_retry=1');
  assert.deepEqual(sent[1].config.params, { season: '2026' });
  assert.equal(sent[0].config.signal.aborted, false);
  sent[1].answer('second');
  assert.equal((await result).data, 'second');
  assert.equal(sent[0].config.signal.aborted, true);
});

test('a slow server still answers the first request and never gets a third', async () => {
  const { api, sent, wait } = setup();
  const result = api.get('/rondo/v1/dashboard');
  await wait(10000);
  await wait(300000);
  assert.equal(sent.length, 2);
  sent[0].answer('first');
  assert.equal((await result).data, 'first');
  assert.equal(sent[1].config.signal.aborted, true);
});

test('a download that keeps moving is left alone until it stops', async () => {
  const { api, sent, wait } = setup();
  const result = api.get('/rondo/v1/people/filtered');
  await flush();
  for (let i = 0; i < 5; i++) {
    await wait(9000);
    sent[0].config.onDownloadProgress({ loaded: i });
  }
  assert.equal(sent.length, 1);
  await wait(10000);
  assert.equal(sent.length, 2);
  sent[1].answer('done');
  await result;
});

test('answered and failed reads are not repeated later', async () => {
  const { api, sent, wait } = setup();
  const good = api.get('/a');
  const bad = api.get('/b');
  await flush();
  sent[0].answer('ok');
  sent[1].fail(new axios.AxiosError('Network Error', 'ERR_NETWORK'));
  await good;
  await assert.rejects(bad, { code: 'ERR_NETWORK' });
  await wait(300000);
  assert.equal(sent.length, 2);
});

test('writes, own timeouts and cancellable reads keep one request', async () => {
  const { api, sent, wait } = setup();
  const controller = new AbortController();
  api.post('/rondo/v1/todos', {});
  api.put('/rondo/v1/todos/1', {});
  api.patch('/rondo/v1/todos/1', {});
  api.delete('/rondo/v1/todos/1');
  api.get('/rondo/v1/ticket-stations', { timeout: 8000 });
  api.get('/rondo/v1/newer', { signal: controller.signal });
  await wait(300000);
  assert.equal(sent.length, 6);
});

test('reads that legitimately take long get a minute', async () => {
  const slow = [
    ['/rondo/v1/fees'], ['/rondo/v1/fees/summary'], ['/rondo/v1/volunteer-statistics'], ['/rondo/v1/volunteer-plans/3'],
    ['/rondo/v1/twelve/revenue'], ['/rondo/v1/surveys/4/export?version=1'], ['/rondo/v1/feedback/8/screenshot', { responseType: 'blob' }],
  ];
  for (const args of slow) {
    const { api, sent, wait } = setup();
    api.get(...args);
    await wait(59999);
    assert.equal(sent.length, 1, args[0]);
    await wait(1);
    assert.equal(sent.length, 2, args[0]);
  }
});

test('waits for the connection before repeating a read', async () => {
  const { api, sent, wait } = setup();
  setOnline(false);
  api.get('/rondo/v1/my-shifts');
  await wait(10000);
  assert.equal(sent.length, 1);
  setOnline(true);
  await wait(10000);
  assert.equal(sent.length, 2);
});

for (const failed of [0, 1]) {
  test(`a failed attempt ${failed} leaves the other read alive`, async () => {
    const { api, sent, wait } = setup();
    const result = api.get('/people');
    await wait(10000);
    sent[failed].fail(new Error('network'));
    await wait(100);
    assert.equal(sent[1 - failed].config.signal.aborted, false);
    sent[1 - failed].answer('ok');
    assert.equal((await result).data, 'ok');
    await wait(30000);
    assert.equal(sent.length, 2);
  });
}

test('two failures reject immediately', async () => {
  const { api, sent, wait } = setup();
  const result = api.get('/people');
  await wait(10000);
  sent[1].fail(new Error('retry'));
  sent[0].fail(new Error('original'));
  await assert.rejects(result, /original/);
});

test('a failed retry does not wait forever for a dead connection', async () => {
  const { api, sent, wait } = setup();
  const result = assert.rejects(api.get('/people'), /retry/);
  await wait(10000);
  sent[1].fail(new Error('retry'));
  await wait(10000);
  await result;
  assert.equal(sent[0].config.signal.aborted, true);
});

test('an access denial immediately stops both attempts', async () => {
  const { api, sent, wait } = setup();
  const result = api.get('/people');
  await wait(10000);
  sent[1].fail(Object.assign(new Error('denied'), { response: { status: 403 } }));
  await assert.rejects(result, /denied/);
  assert.equal(sent[0].config.signal.aborted, true);
});
