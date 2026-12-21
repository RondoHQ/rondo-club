import test from 'node:test';
import assert from 'node:assert/strict';
import { ticketAttempt } from '../../src/utils/ticketAttempt.js';

const post = { event: 10, session: 'vr', point: 'entry' };
const request = 'd029301d-f485-4ac7-a1ab-db38eceec017';
const code = 'rondo-ticket:55:2:' + 'b'.repeat(64);

test('a reload can recover only the operator’s own pending station receipt, without a bearer code', (t) => {
  const values = new Map();
  const original = Object.getOwnPropertyDescriptor(globalThis, 'sessionStorage');
  Object.defineProperty(globalThis, 'sessionStorage', {
    configurable: true,
    value: {
      getItem: (key) => values.get(key),
      setItem: (key, value) => values.set(key, value),
      removeItem: (key) => values.delete(key),
    },
  });
  t.after(() => {
    if (original) Object.defineProperty(globalThis, 'sessionStorage', original);
    else delete globalThis.sessionStorage;
  });

  const receipt = ticketAttempt(1, post);
  for (const other of ['rondo-pass:demo', 'https://example.test/payment', code.slice(0, -1)]) {
    assert.equal(receipt.remember({ code: other, request }), null);
  }
  assert.equal(values.size, 0);
  assert.deepEqual(receipt.remember({ code, request }), { order: 55, request });
  assert.equal(values.size, 1);
  assert.equal(JSON.stringify([...values]).includes('b'.repeat(64)), false);
  assert.deepEqual(ticketAttempt(1, post).load(), { order: 55, request });
  assert.equal(ticketAttempt(2, post).load(), null);
  for (const patch of [{ event: 11 }, { session: 'za' }, { point: 'locker' }]) {
    assert.equal(ticketAttempt(1, { ...post, ...patch }).load(), null);
  }
  receipt.clear();
  assert.equal(values.size, 0);
  assert.equal(receipt.load(), null);
});

test('memory-only recovery remains available when the browser blocks storage', (t) => {
  const original = Object.getOwnPropertyDescriptor(globalThis, 'sessionStorage');
  Object.defineProperty(globalThis, 'sessionStorage', {
    configurable: true,
    get() {
      throw new Error('Storage disabled');
    },
  });
  t.after(() => {
    if (original) Object.defineProperty(globalThis, 'sessionStorage', original);
    else delete globalThis.sessionStorage;
  });
  const receipt = ticketAttempt(3, post);
  assert.deepEqual(receipt.remember({ code, request }), { order: 55, request });
  receipt.clear();
  assert.equal(receipt.load(), null);
});
