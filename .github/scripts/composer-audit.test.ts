import assert from 'node:assert/strict';
import { test } from 'node:test';
import { parseComposer } from '#ci/composer-audit.ts';
import { InputError } from '#ci/slack.ts';

const entry = { packageName: 'example/client', advisoryId: 'PKSA-demo' };
const clean = { advisories: [], abandoned: [], filter: [], cooldown: [] };

test('an empty audit has no findings', () => {
  assert.deepEqual(parseComposer(clean), []);
});

test('Composer severities map to the weekly advisory levels', () => {
  for (const [level, expected] of [
    ['critical', 'critical'],
    ['high', 'high'],
    ['medium', 'moderate'],
    ['low', 'low'],
    [null, 'unknown'],
  ]) {
    const advisories = { 'example/client': [{ ...entry, severity: level }] };
    assert.deepEqual(parseComposer({ ...clean, advisories }), [
      { name: 'example/client', severity: expected, id: 'PKSA-demo' },
    ]);
  }
});

test('abandoned packages are reported without disclosing replacement data', () => {
  for (const replacement of [null, 'other/client']) {
    assert.deepEqual(parseComposer({ ...clean, abandoned: { 'example/client': replacement } }), [
      { name: 'example/client', severity: 'unknown', id: 'abandoned' },
    ]);
  }
});

test('skipped checks and incomplete Composer reports cannot pass as clean', () => {
  for (const report of [
    null,
    {},
    [],
    { advisories: [] },
    { ...clean, error: 'offline' },
    { ...clean, filter: ['blocked'] },
    { ...clean, cooldown: ['recent'] },
    { ...clean, 'unreachable-repositories': ['unavailable'] },
    { advisories: [], abandoned: [] },
    { ...clean, advisories: [entry] },
    { ...clean, advisories: {} },
    { ...clean, abandoned: { 'example/client': 42 } },
    { ...clean, 'ignored-advisories': { 'example/client': [entry] } },
  ]) {
    assert.throws(() => parseComposer(report), InputError);
  }
  for (const records of [
    [],
    null,
    [{}],
    [{ ...entry, severity: 'urgent' }],
    [{ ...entry, advisoryId: '' }],
  ]) {
    assert.throws(
      () => parseComposer({ ...clean, advisories: { 'example/client': records } }),
      InputError,
    );
  }
});
