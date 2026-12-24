import test from 'node:test';
import assert from 'node:assert/strict';
import { fetchReferences } from '../../src/api/fetchReferences.js';

test('empty or invalid IDs never request an unrestricted collection', async () => {
  assert.deepEqual(await fetchReferences(assert.fail, [null, 0, 'bad', -1]), []);
});

test('references use bounded batches, deduplicate and restore order without unavailable posts', async () => {
  const ids = Array.from({ length: 101 }, (_, i) => i + 1);
  const sizes = [];
  const posts = await fetchReferences(async params => {
    const batch = params.include.split(',').map(Number);
    assert.equal(params.per_page, batch.length);
    assert.equal(params._fields, 'id,title');
    sizes.push(batch.length);
    return { data: batch.reverse().filter(id => id !== 2).map(id => ({ id })) };
  }, [...ids, '1']);
  assert.deepEqual(sizes, [100, 1]);
  assert.deepEqual(posts.map(post => post.id), ids.filter(id => id !== 2));
});
