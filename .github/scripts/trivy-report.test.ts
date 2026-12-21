import assert from 'node:assert/strict';
import { test } from 'node:test';
import { InputError } from '#ci/slack.ts';
import { parseTrivy } from '#ci/trivy-report.ts';

const composer = {
  Target: 'composer.lock',
  Type: 'composer',
  Packages: [{ Name: 'guzzlehttp/guzzle' }],
};
const consumers = ['highest', 'lowest'].map((resolution) => ({
  ...composer,
  Target: `${resolution}/composer.lock`,
}));
const tools = {
  Target: '.github/scripts/pnpm-lock.yaml',
  Type: 'pnpm',
  Packages: [{ Name: 'typescript' }],
};
const finding = { PkgName: 'example', VulnerabilityID: 'CVE-2026-1111', Severity: 'MEDIUM' };

test('Trivy reports the lockfile severity even without an available fix', () => {
  assert.deepEqual(
    parseTrivy({
      SchemaVersion: 2,
      Results: [...consumers, tools, { ...composer, Vulnerabilities: [finding] }],
    }),
    [{ name: 'example', severity: 'moderate', id: 'CVE-2026-1111' }],
  );
});

test('partial and unreadable reports cannot count as clean', () => {
  assert.throws(() => parseTrivy({ SchemaVersion: 2, Results: [composer, tools] }), InputError);
  for (const results of [
    null,
    [composer],
    [tools, tools],
    [tools, null],
    [tools, { ...composer, Packages: [] }],
    [tools, { ...composer, Vulnerabilities: 'invalid' }],
    [tools, { ...composer, Vulnerabilities: [{ ...finding, Severity: 'urgent' }] }],
    [tools, { ...composer, Vulnerabilities: [{ ...finding, VulnerabilityID: ' ' }] }],
  ]) {
    assert.throws(
      () => parseTrivy({ SchemaVersion: 2, Results: results && [...consumers, ...results] }),
      InputError,
    );
  }
});
