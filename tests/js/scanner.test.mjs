import test from 'node:test';
import assert from 'node:assert/strict';
import { cameraGate, keyboardGate, passResult, TEST_CODE } from '../../src/utils/scanner.js';

test('a held QR code requires a clear gap, a different visitor never waits', () => {
  const see = cameraGate();
  assert.equal(see('a', 0), true);
  assert.equal(see('a', 2000), false);
  assert.equal(see('', 2100), false);
  assert.equal(see('a', 2220), false);
  assert.equal(see('b', 2340), true);
  see('', 2400);
  see('', 3100);
  assert.equal(see('b', 3200), true);
});

test('one HID line per Enter, including long codes and a scanner with CRLF', () => {
  const key = keyboardGate();
  let time = 0;
  for (const code of [TEST_CODE, 'abc.Def-123_'.repeat(100)]) {
    for (const char of code) assert.equal(key(char, (time += 5)), '');
    assert.equal(key('Enter', (time += 5)), code);
    assert.equal(key('Enter', (time += 5)), '');
  }
});

test('interrupted, edited and oversized lines never deliver their tail as a scan', () => {
  const key = keyboardGate();
  key('a', 1);
  key('b', 905);
  assert.equal(key('Enter', 910), null);
  key('a', 911);
  key('Backspace', 912);
  assert.equal(key('Enter', 913), null);
  for (let i = 0; i < 4097; i++) key('x', 1000 + i);
  assert.equal(key('Enter', 5100), null);
  key('C', 5101);
  assert.equal(key('Enter', 5102), 'C');
});

test('only an explicit new admission shows green and no personal identifiers are copied', () => {
  const pass = { valid: true, person: { id: 5, name: 'Lid', knvb_id: 'secret' }, pass_type: 'bondslid' };
  assert.equal(passResult(pass, false).status, 'info');
  assert.throws(() => passResult(pass, true));
  assert.throws(() => passResult({}, false));
  const result = (admission) => passResult({ ...pass, admission }, true);
  assert.equal(result({ duplicate: true }).status, 'used');
  assert.equal(result({ duplicate: true, recovered: true }).status, 'recovered');
  assert.equal(result({ counted: true }).status, 'valid');
  assert.equal(JSON.stringify(result({ counted: true })).includes('secret'), false);
  assert.equal(passResult({ ...pass, valid: false, reason: 'revoked' }, true).status, 'invalid');
});

test('a match guest shows the inviter and no member photo', () => {
  const result = passResult(
    {
      valid: true,
      guest: { name: 'Bezoeker', host_name: 'Uitnodiger' },
      pass_type: 'guest',
      admission: { counted: true },
    },
    true,
  );
  assert.equal(result.detail, 'Gastpas · Gast van Uitnodiger');
  assert.equal(result.name, 'Bezoeker');
  assert.equal(result.photo, undefined);
});
