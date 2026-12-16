import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const php = readFileSync(new URL('../../functions.php', import.meta.url), 'utf8');
const script = php.match(/function rondo_profile_startup_recovery[^]*?<<<'JS'\n([^]*?)\nJS\n/)[1];

function start() {
  let fire;
  const context = {
    window: new EventTarget(),
    AbortController,
    document: { hidden: false },
    navigator: { onLine: true },
    history: { state: { idx: 4 }, replaceState(state) { this.state = state; } },
    location: { href: '/people/1', reloads: 0, reload() { this.reloads++; } },
    clearTimeout() { fire = () => {}; },
    setTimeout(callback) { fire = callback; return 42; },
  };
  runInNewContext(script, context);
  return { ...context, fire: () => fire() };
}

test('retries one stalled profile startup without losing router history or looping', () => {
  const page = start();
  page.fire();
  assert.equal(page.location.reloads, 1);
  assert.equal(page.history.state.idx, 4);
  const retry = start();
  retry.history.state = page.history.state;
  retry.fire();
  assert.equal(retry.location.reloads, 0);
});

test('leaves interacted, navigated, background and offline tabs alone', () => {
  for (const change of [
    ...['rondo:profile-ready', 'pointerdown', 'keydown', 'input', 'pagehide'].map(
      event => page => page.window.dispatchEvent(new Event(event)),
    ),
    page => { page.location.href = '/teams'; },
    page => { page.document.hidden = true; },
    page => { page.navigator.onLine = false; },
  ]) {
    const page = start();
    change(page);
    page.fire();
    assert.equal(page.location.reloads, 0);
  }
});
