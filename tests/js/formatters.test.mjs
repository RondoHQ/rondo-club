import assert from 'node:assert/strict';
import test from 'node:test';
import { comparePersonNames, formatCurrency } from '../../src/utils/formatters.js';

test('euro formatting preserves Dutch separators when switching precision', () => {
  assert.equal(formatCurrency(1234.5), '€\u00a01.234,50');
  assert.equal(formatCurrency(1234.5, 0), '€\u00a01.235');
  assert.equal(formatCurrency(0, 3), '€\u00a00,000');
  assert.equal(formatCurrency(1234.5, 2), '€\u00a01.234,50');
  assert.equal(formatCurrency(null), '-');
  assert.equal(formatCurrency(undefined), '-');
});

test('name sorting ignores accents, case, outer whitespace and infixes on ties', () => {
  const a = { first_name: ' Éva ', infix: 'van', last_name: 'Smít' };
  const b = { first_name: 'eva', last_name: ' SMIT ' };
  for (const field of ['first_name', 'last_name']) {
    assert.equal(comparePersonNames(a, b, field), 0);
  }
  assert.ok(comparePersonNames(a, { ...b, first_name: 'Zoe' }) < 0);
  assert.ok(comparePersonNames(a, { ...b, last_name: 'Bos' }, 'first_name') > 0);
});
