import type { DependencyFinding } from '#ci/dependency-finding.ts';
import { InputError } from '#ci/slack.ts';

function object(value: unknown): Record<string, unknown> {
  if (typeof value !== 'object' || value === null || Array.isArray(value)) {
    throw new InputError('Invalid Composer audit report structure.');
  }
  return value as Record<string, unknown>;
}

// Composer encodes maps as [] when the PHP array is empty.
function entries(value: unknown): [string, unknown][] {
  if (Array.isArray(value) && value.length === 0) return [];
  const pairs = Object.entries(object(value));
  if (pairs.length === 0) throw new InputError('Expected the Composer empty array format.');
  return pairs;
}

function advisory(name: string, value: unknown): DependencyFinding {
  const { advisoryId: id, severity, packageName } = object(value);
  if (packageName !== name || typeof id !== 'string' || !id.trim()) {
    throw new InputError('Incomplete Composer advisory.');
  }
  if (severity == null) return { name, id, severity: 'unknown' };
  if (severity === 'medium') return { name, id, severity: 'moderate' };
  if (severity === 'low' || severity === 'high' || severity === 'critical') {
    return { name, id, severity };
  }
  throw new InputError('Invalid Composer severity.');
}

/** Read the Composer audit with abandoned-package reporting enabled. */
export function parseComposer(value: unknown): DependencyFinding[] {
  const report = object(value);
  const incomplete = ['filter', 'cooldown'].some((key) => {
    const checks = report[key];
    return !Array.isArray(checks) || checks.length > 0;
  });
  const skipped = ['ignored-advisories', 'unreachable-repositories'].some(
    (key) => key in report && entries(report[key]).length > 0,
  );
  if ('error' in report || incomplete || skipped) {
    throw new InputError('Composer did not audit every package.');
  }
  const findings: DependencyFinding[] = [];
  for (const [name, records] of entries(report['advisories'])) {
    if (!name.trim() || !Array.isArray(records) || records.length === 0) {
      throw new InputError('Invalid Composer advisory list.');
    }
    for (const item of records) findings.push(advisory(name, item));
  }
  for (const [name, replacement] of entries(report['abandoned'])) {
    if (!name.trim() || (replacement !== null && typeof replacement !== 'string')) {
      throw new InputError('Invalid abandoned package entry.');
    }
    findings.push({ name, id: 'abandoned', severity: 'unknown' });
  }
  return findings;
}
