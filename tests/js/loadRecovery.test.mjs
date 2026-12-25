import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const php = readFileSync(new URL('../../functions.php', import.meta.url), 'utf8');
const script = php.match(/function rondo_load_recovery[^]*?<<<'JS'\n([^]*?)\nJS\n/)[1];

function start({ documentTook = 300 } = {}) {
  let now = 0;
  let due;
  let callback;
  const observers = new Set();
  const context = {
    window: new EventTarget(),
    AbortController,
    PerformanceObserver: class {
      constructor(notify) { this.notify = notify; }
      observe() { observers.add(this); }
      disconnect() { observers.delete(this); }
    },
    performance: { now: () => now, getEntriesByType: () => [{ responseEnd: documentTook }] },
    document: { hidden: false },
    navigator: { onLine: true },
    history: { state: { idx: 4 }, replaceState(state) { this.state = state; } },
    location: { href: '/people/1', reloads: 0, reload() { this.reloads++; } },
    clearTimeout() { callback = undefined; },
    setTimeout(run, ms) { callback = run; due = now + ms; return 42; },
  };
  runInNewContext(script, context);
  return {
    ...context,
    arrive() { observers.forEach(observer => observer.notify()); },
    wait(ms) {
      const until = now + ms;
      while (callback && due <= until) {
        now = due;
        const run = callback;
        callback = undefined;
        run();
      }
      now = until;
    },
  };
}

test('retries one stalled start without losing router history or looping', () => {
  const page = start();
  page.wait(5999);
  assert.equal(page.location.reloads, 0);
  page.wait(1);
  assert.equal(page.location.reloads, 1);
  assert.equal(page.history.state.idx, 4);
  const retry = start();
  retry.history.state = page.history.state;
  retry.wait(60000);
  assert.equal(retry.location.reloads, 0);
});

test('waits while downloads keep arriving, and longer on a slow connection', () => {
  const page = start();
  for (let i = 0; i < 5; i++) {
    page.wait(5000);
    page.arrive();
  }
  assert.equal(page.location.reloads, 0);
  page.wait(6000);
  assert.equal(page.location.reloads, 1);

  const slow = start({ documentTook: 1015 });
  slow.wait(20000);
  assert.equal(slow.location.reloads, 0);
  slow.wait(300);
  assert.equal(slow.location.reloads, 1);
});

test('leaves loaded, interacted, navigated, background and offline tabs alone', () => {
  for (const change of [
    page => page.window.rondoEntryLoaded(),
    ...['pointerdown', 'keydown', 'input', 'pagehide'].map(
      event => page => page.window.dispatchEvent(new Event(event)),
    ),
    page => { page.location.href = '/teams'; },
    page => { page.document.hidden = true; },
    page => { page.navigator.onLine = false; },
  ]) {
    const page = start();
    change(page);
    page.wait(60000);
    assert.equal(page.location.reloads, 0);
  }
});

test('a lazy page can watch its own chunk after the start succeeded', () => {
  const page = start();
  page.window.rondoEntryLoaded();
  const loaded = page.window.rondoWatchLoad();
  page.wait(3000);
  loaded();
  page.wait(60000);
  assert.equal(page.location.reloads, 0);
  page.window.rondoWatchLoad();
  page.wait(6000);
  assert.equal(page.location.reloads, 1);
});
