import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';
import * as React from 'react';
import { renderToStaticMarkup } from 'react-dom/server';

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

const lazyPages = readFileSync(new URL('../../src/lazyPages.js', import.meta.url), 'utf8');
const names = [...lazyPages.matchAll(/^export const (\w+)/gm)].map(match => match[1]);
const Spinner = () => 'loading';

// The real file, with its page imports answered by the test.
function loadPages(importPage, react = React) {
  const body = lazyPages
    .replace(/^import .*$/gm, '')
    .replaceAll('import(', 'importPage(')
    .replace(/^export /gm, '');
  return new Function('React', 'ContentLoadingSpinner', 'importPage', 'window', `
    const { createElement, lazy: reactLazy, useEffect, useState } = React;
    ${body}
    return { preloadPage, pages: { ${names} } };
  `)(react, Spinner, importPage, {});
}

// Just enough of a mounted component to run its effect.
function mount(importedPages, name, props) {
  const { hooks, pages } = importedPages;
  const states = [];
  let effect;
  return {
    render() {
      let index = 0;
      hooks.useState = initial => {
        const i = index++;
        if (!(i in states)) states[i] = initial instanceof Function ? initial() : initial;
        return [states[i], value => { states[i] = value; }];
      };
      hooks.useEffect = run => { effect = run; };
      return pages[name](props);
    },
    async settle() {
      const unmount = effect();
      await new Promise(resolve => setImmediate(resolve));
      return unmount;
    },
  };
}

function withHooks(importPage) {
  const hooks = {};
  const react = {
    ...React,
    useState: (...args) => hooks.useState(...args),
    useEffect: (...args) => hooks.useEffect(...args),
  };
  return { hooks, ...loadPages(importPage, react) };
}

test('no page makes the first render wait for Suspense', () => {
  const { pages } = loadPages(() => new Promise(() => {}));
  assert.ok(names.length > 60);
  for (const name of names) {
    // React.lazy throws here, because there is no Suspense boundary.
    assert.equal(renderToStaticMarkup(React.createElement(pages[name])), 'loading', name);
  }
});

test('shows a loaded page with its props, and at once on the next visit', async () => {
  let imports = 0;
  const Alv = () => null;
  const app = withHooks(async () => { imports++; return { default: Alv }; });
  const first = mount(app, 'Alv', { secretary: true });
  assert.equal(first.render().type, Spinner);
  await first.settle();
  const shown = first.render();
  assert.equal(shown.type, Alv);
  assert.equal(shown.props.secretary, true);
  assert.equal(mount(app, 'Alv').render().type, Alv);
  assert.equal(imports, 1);
});

test('a failed load reaches the error screen and the next visit tries again', async () => {
  const gone = new Error('Failed to fetch dynamically imported module');
  let online = false;
  const Profile = () => null;
  const app = withHooks(async () => { if (!online) throw gone; return { default: Profile }; });
  const first = mount(app, 'Profile');
  first.render();
  await first.settle();
  assert.throws(() => first.render(), error => error === gone);

  online = true;
  const second = mount(app, 'Profile');
  assert.equal(second.render().type, Spinner);
  await second.settle();
  assert.equal(second.render().type, Profile);
});

test('only pages with a path are preloaded', async () => {
  const imported = [];
  const { preloadPage } = loadPages(async path => { imported.push(path); return {}; });
  for (const path of ['/teams', '/people/12', '/profile', 'null']) preloadPage(path);
  assert.deepEqual(imported, ['@/pages/Teams/TeamsList', '@/pages/People/PersonDetail']);
});
