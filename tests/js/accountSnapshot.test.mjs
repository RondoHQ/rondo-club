import test from 'node:test';
import assert from 'node:assert/strict';
import { matchesAccount } from '../../src/api/accountSnapshot.js';

test('uses the same signed-in account for localized and JSON configuration', () => {
  assert.equal(matchesAccount({ id: 21 }, '21'), true);
  assert.equal(matchesAccount({ id: 21 }, 21), true);
  assert.equal(matchesAccount({ id: 21 }, '22'), false);
  assert.equal(matchesAccount({ id: 21 }, '21wrong'), false);
  assert.equal(matchesAccount({ id: 0 }, '0'), false);
  assert.equal(matchesAccount(undefined, undefined), false);
});
