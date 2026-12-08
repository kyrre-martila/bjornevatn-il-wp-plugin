import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';

// Fixtures are projections, never live import data or stored private contact blobs.
for (const entity of ['teams', 'matches', 'sponsors']) {
  const value = JSON.parse(await readFile(new URL(`../tests/fixtures/${entity}.json`, import.meta.url), 'utf8'));
  assert.equal(value.synthetic, true);
  assert.equal(value.contract_version, 'draft-1');
  assert.ok(value.items.length > 0 && value.items.length <= 100);
  assert.equal(new Set(value.items.map((item) => item.id)).size, value.items.length);
}
console.log('Validated 3 synthetic contract fixtures.');
