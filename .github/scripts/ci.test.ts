import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { existsSync, mkdtempSync, readdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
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
  strategy?: {
    'fail-fast'?: boolean;
    matrix: { php?: string[]; include?: { image: string }[] };
  };
  container?: string;
  'runs-on': string;
  'timeout-minutes': number;
  steps: Step[];
}

interface Workflow {
  permissions: Record<string, string>;
  jobs: Record<string, Job>;
}

interface Ci extends Workflow {
  on: { pull_request: null; push: { branches: string[] } };
  jobs: Record<string, Job> & {
    gate: Job & { needs: string[] };
    alert: Job;
    test: Job;
    package: Job;
  };
}

const FOLDER = '.github/workflows';

function read(file: string) {
  return parse(readFileSync(join(FOLDER, file), 'utf8')) as Workflow;
}

const ci = read('ci.yml') as Ci;
const workflows = readdirSync(FOLDER).map((file) => ({ file, ...read(file) }));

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
  const { gate, alert, ...others } = ci.jobs;
  const jobs = Object.keys(others).filter((name) => !name.startsWith('stop-after-'));
  assert.equal(gate.name, 'CI');
  assert.equal(gate.if, 'always()');
  assert.equal(alert.needs, 'gate');
  assert.deepEqual(gate.needs.toSorted(), jobs.toSorted());
});

test('the first failure of a long job stops the whole run', () => {
  const stops = Object.entries(ci.jobs).filter(([name]) => name.startsWith('stop-after-'));
  for (const [name, { needs, if: condition, permissions, steps }] of stops) {
    assert.equal(name, `stop-after-${String(needs)}`);
    // It runs only after a failure, so that it never cancels a good run.
    assert.match(condition ?? '', /^failure\(\) && /u);
    assert.deepEqual(permissions, { actions: 'write' });
    // Nothing else runs next to this permission.
    assert.equal(steps.length, 1);
    assert.match(steps[0]?.run ?? '', /^gh run cancel "\$GITHUB_RUN_ID" [^\n]*$/u);
  }
  assert.deepEqual(
    stops.map(([, { needs }]) => needs),
    ['check', 'test', 'libcurl', 'package'],
  );
  for (const [name, { strategy }] of Object.entries(ci.jobs)) {
    assert.equal(strategy?.['fail-fast'], undefined, name);
  }
  const steps = Object.values(ci.jobs).flatMap((job) => job.steps);
  const runs = steps.map(({ run = '' }) => run).join('\n');
  for (const [runner, flag, times] of [
    [/vendor\/bin\/phpunit.*/gu, ' --stop-on-defect', 3],
    [/-m unittest .*/gu, ' --failfast ', 2],
  ] as const) {
    const commands = [...runs.matchAll(runner)].map(([command]) => command);
    assert.equal(commands.length, times);
    for (const command of commands) assert.ok(command.includes(flag), command);
  }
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

test('CI tests every PHP version from the oldest that composer.json allows', () => {
  const { require: needed } = JSON.parse(readFileSync('composer.json', 'utf8')) as {
    require: { php: string };
  };
  const versions = ci.jobs.test.strategy?.matrix.php ?? [];
  assert.deepEqual(versions, ['8.3', '8.4', '8.5', '8.6']);
  assert.equal(needed.php, `^${versions[0]}`);
  assert.deepEqual(ci.jobs.package.strategy?.matrix.php, [versions[0], versions.at(-1)]);
});

test('every action and image is pinned, and no checkout keeps its token', () => {
  for (const { file, jobs } of workflows) {
    for (const [name, job] of Object.entries(jobs)) {
      const where = `${file} ${name}`;
      if (job.uses !== undefined) {
        assert.match(job.uses, /^\.\/\.github\/workflows\//u, where);
        continue;
      }
      assert.equal(job['runs-on'], 'ubuntu-24.04', where);
      assert.ok(job['timeout-minutes'] > 0, where);
      const images = job.strategy?.matrix.include?.map(({ image }) => image);
      assert.equal(job.container, images && '${{ matrix.image }}', where);
      for (const image of images ?? []) assert.match(image, /@sha256:[a-f0-9]{64}$/u, where);
      for (const { uses = '', with: inputs } of job.steps) {
        assert.match(uses, /^$|@[a-f0-9]{40}$/u, where);
        if (uses.startsWith('actions/checkout@')) {
          assert.equal(inputs?.['persist-credentials'], false, where);
        }
      }
    }
  }
});

test('only these jobs can write', () => {
  const writes = workflows.flatMap(({ file, permissions, jobs }) => {
    assert.ok(!Object.values(permissions).includes('write'), file);
    return Object.entries(jobs).flatMap(([name, job]) =>
      Object.entries(job.permissions ?? {})
        .filter(([, access]) => access === 'write')
        .map(([permission]) => `${file} ${name} ${permission}`),
    );
  });
  assert.deepEqual(writes.toSorted(), [
    'ci.yml codeql security-events',
    'ci.yml dependency-review pull-requests',
    'ci.yml stop-after-check actions',
    'ci.yml stop-after-libcurl actions',
    'ci.yml stop-after-package actions',
    'ci.yml stop-after-test actions',
    'reference.yml deploy id-token',
    'reference.yml deploy pages',
    'release.yml announce contents',
    'release.yml reference id-token',
    'release.yml reference pages',
    'security.yml gitleaks security-events',
  ]);
});

test('every script that a workflow runs is there', () => {
  for (const { file, jobs } of workflows) {
    const runs = Object.values(jobs).flatMap(({ steps = [] }) => steps.map(({ run = '' }) => run));
    const scripts = runs
      .join('\n')
      .matchAll(/(?:^|\s)((?:\.github|tools|api-specs)\/[\w/.-]+\.(?:sh|ts|php|py))\b/gu);
    for (const [, script = ''] of scripts) assert.ok(existsSync(script), `${file}: ${script}`);
  }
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

test('Trivy distinguishes findings and incomplete scans from clean runs', (context) => {
  const directory = scratch(context);
  writeFileSync(
    join(directory, 'trivy'),
    '#!/usr/bin/env bash\nset -euo pipefail\nexit "$STATUS"\n',
    { mode: 0o700 },
  );
  const report = join(directory, 'trivy.json');
  const env = { PATH: `${directory}:${process.env['PATH']}`, RUNNER_TEMP: directory };
  const trees = [
    { Type: 'composer', Target: 'composer.lock', Packages: [{ Name: 'phpunit/phpunit' }] },
    { Type: 'pnpm', Target: 'pnpm-lock.yaml', Packages: [{ Name: 'typescript' }] },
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
