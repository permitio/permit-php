import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { test, type TestContext } from 'node:test';
import { parse } from 'yaml';

interface Step {
  uses?: string;
  run?: string;
  with?: Record<string, unknown>;
}

interface Job {
  name?: string;
  uses?: string;
  if?: string;
  needs: string | string[];
  permissions?: Record<string, string>;
  'runs-on': string;
  'timeout-minutes': number;
  steps: Step[];
}

interface Workflow {
  on: { pull_request: null; push: { branches: string[] } };
  jobs: Record<string, Job> & {
    gate: Job & { needs: string[] };
    alert: Job;
  };
}

function workflow(name: string): Workflow {
  return parse(readFileSync(`.github/workflows/${name}.yml`, 'utf8')) as Workflow;
}

const ci = workflow('ci');

test('Dependabot updates the private workflow package from the repository root', () => {
  const manifest = JSON.parse(readFileSync('package.json', 'utf8')) as {
    private: boolean;
    engines: { node: string };
    devDependencies: { '@types/node': string };
  };
  const config = parse(readFileSync('.github/dependabot.yml', 'utf8')) as {
    updates: { 'package-ecosystem': string; directory: string }[];
  };
  const npm = config.updates.filter((entry) => entry['package-ecosystem'] === 'npm');
  assert.deepEqual(
    npm.map((entry) => entry.directory),
    ['/'],
  );
  assert.equal(manifest.private, true);
  assert.equal(
    manifest.devDependencies['@types/node'].split('.')[0],
    manifest.engines.node.split('.')[0],
  );
});

test('CI runs on all PRs and checks every job that can run on them', () => {
  assert.equal(ci.on.pull_request, null);
  assert.deepEqual(ci.on.push.branches, ['main']);
  const { gate, alert, ...jobs } = ci.jobs;
  assert.equal(gate.name, 'CI');
  assert.equal(gate.if, 'always()');
  assert.equal(alert.needs, 'gate');
  assert.deepEqual(gate.needs.toSorted(), Object.keys(jobs).toSorted());
});

test('CI rejects failures, cancellations and unexpected skips', () => {
  const { gate } = ci.jobs;
  const script = gate.steps[0]?.run;
  assert.ok(script);
  for (const event of ['push', 'pull_request']) {
    const results = Object.fromEntries(
      gate.needs.map((key) => [
        key,
        { result: key === 'dependency-review' && event === 'push' ? 'skipped' : 'success' },
      ]),
    );
    const check = (overrides: Record<string, { result: string }>): number | null =>
      spawnSync('bash', ['-euo', 'pipefail', '-c', script], {
        env: {
          PATH: process.env['PATH'],
          JOBS: JSON.stringify({ ...results, ...overrides }),
          GITHUB_EVENT_NAME: event,
        },
      }).status;
    assert.equal(check({}), 0);
    for (const key of gate.needs) {
      for (const result of ['skipped', 'cancelled', 'failure']) {
        if (result !== results[key]?.result) {
          assert.equal(check({ [key]: { result } }), 1, `${key} ${result} on ${event}`);
        }
      }
    }
  }
});

test('every action is pinned and only CodeQL may upload analysis', () => {
  for (const [name, job] of Object.entries(ci.jobs)) {
    assert.equal(job['runs-on'], 'ubuntu-24.04');
    assert.ok(job['timeout-minutes'] > 0);
    assert.equal(job.permissions?.['id-token'], undefined);
    assert.equal(job.permissions?.['security-events'], name === 'codeql' ? 'write' : undefined);
    for (const step of job.steps) {
      if (!step.uses) continue;
      assert.match(step.uses, /@[a-f0-9]{40}$/u);
      if (step.uses.startsWith('actions/checkout@')) {
        assert.equal(step.with?.['persist-credentials'], false);
      }
    }
  }
  assert.ok(ci.jobs.gate.needs.includes('codeql'));
});

function scratch(context: TestContext) {
  const directory = mkdtempSync(join(tmpdir(), 'audit-check-'));
  context.after(() => rmSync(directory, { recursive: true }));
  return directory;
}

test('Composer rejects incomplete audits and distinguishes dependency findings', (context) => {
  const directory = scratch(context);
  const report = join(directory, 'composer.json');
  writeFileSync(
    join(directory, 'composer'),
    '#!/usr/bin/env bash\nset -euo pipefail\necho "$REPORT"\nexit "$STATUS"\n',
    { mode: 0o700 },
  );
  const run = (data: unknown, status = '0') =>
    spawnSync('bash', ['.github/scripts/audit.sh', report], {
      env: {
        PATH: `${directory}:${process.env['PATH']}`,
        REPORT: JSON.stringify(data),
        STATUS: status,
      },
    }).status;
  const clean = { advisories: [], abandoned: [], filter: [], cooldown: [] };
  const finding = { ...clean, advisories: { 'sdk/test': [{ advisoryId: 'example' }] } };
  assert.equal(run(clean), 0);
  assert.equal(run(clean, '1'), 2);
  assert.equal(run(finding), 2);
  assert.equal(run(finding, '1'), 1);
  assert.equal(run({ ...clean, abandoned: { 'sdk/test': null } }, '1'), 1);
  assert.equal(run({ ...clean, 'ignored-advisories': { 'sdk/test': [] } }), 2);
  assert.equal(run({ ...clean, 'unreachable-repositories': ['example.org'] }), 2);
  assert.equal(run({}), 2);
});

test('runtime floors preserve the package constraints outside direct dependencies', () => {
  const manifest = { require: { php: '^8.3', 'ext-json': '*', 'a/b': '^1.2.3' } };
  const resolve = (resolution: string) =>
    spawnSync('jq', ['--arg', 'resolution', resolution, '-f', '.github/scripts/runtime.jq'], {
      input: JSON.stringify(manifest),
      encoding: 'utf8',
    });
  assert.deepEqual(JSON.parse(resolve('highest').stdout), manifest);
  assert.deepEqual(JSON.parse(resolve('lowest').stdout), {
    require: { php: '^8.3', 'ext-json': '*', 'a/b': '1.2.3' },
  });
  assert.notEqual(resolve('invalid').status, 0);
});

test('Trivy distinguishes findings and incomplete scans from clean runs', (context) => {
  const directory = scratch(context);
  for (const name of ['composer', 'trivy']) {
    writeFileSync(
      join(directory, name),
      '#!/usr/bin/env bash\nset -euo pipefail\nexit "$STATUS"\n',
      { mode: 0o700 },
    );
  }
  const report = join(directory, 'trivy.json');
  const env = { PATH: `${directory}:${process.env['PATH']}`, RUNNER_TEMP: directory };
  const trees = [
    {
      Type: 'composer',
      Target: 'composer.lock',
      Packages: [{ Name: 'phpunit/phpunit' }, { Name: 'guzzlehttp/guzzle' }],
    },
    { Type: 'pnpm', Target: 'pnpm-lock.yaml', Packages: [{ Name: 'typescript' }] },
    ...['highest', 'lowest'].map((name) => ({
      Type: 'composer',
      Target: `${name}/composer.lock`,
      Packages: [{ Name: 'guzzlehttp/guzzle' }],
    })),
  ];
  const run = (results: unknown[], status = '0') => {
    writeFileSync(report, JSON.stringify({ SchemaVersion: 2, Results: results }));
    return spawnSync('bash', ['.github/scripts/trivy.sh', report], {
      env: { ...env, STATUS: status },
    }).status;
  };
  assert.equal(run(trees), 0);
  assert.equal(run(trees, '2'), 2);
  assert.equal(run([]), 2);
  assert.equal(run(trees.slice(1)), 2);
  assert.equal(run([...trees.slice(1), trees[1]]), 2);
  const withFinding = (severity: string, fixed: string) => [
    ...trees.slice(1),
    { ...trees[0], Vulnerabilities: [{ Severity: severity, FixedVersion: fixed }] },
  ];
  assert.equal(run(withFinding('CRITICAL', '2')), 1);
  assert.equal(run(withFinding('HIGH', '2')), 1);
  assert.equal(run(withFinding('HIGH', '')), 0);
  assert.equal(run(withFinding('MEDIUM', '2')), 0);
});

test('Clover gate checks the SDK file, requires statements and enforces 80 percent', (context) => {
  const directory = mkdtempSync(join(process.cwd(), '.coverage-test-'));
  context.after(() => rmSync(directory, { recursive: true }));
  const report = join(directory, 'coverage.xml');
  const check = (covered: number[], name = 'lib/Permit.php') => {
    const statements = covered.map(
      (hits, index) => `<line num="${index + 1}" type="stmt" count="${hits}"/>`,
    );
    writeFileSync(
      report,
      `<coverage><file name="${name}">${statements.join('')}</file></coverage>`,
    );
    return spawnSync('php', ['.github/scripts/check-coverage.php', report], {
      env: { ...process.env, GITHUB_EVENT_NAME: 'push' },
    }).status;
  };
  assert.equal(check([1, 1, 1, 1, 0]), 0);
  assert.notEqual(check([1, 1, 1, 0, 0]), 0);
  assert.notEqual(check([1], 'lib/Configuration.php'), 0);
  assert.notEqual(check([]), 0);
});
