import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { existsSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { test, type TestContext } from 'node:test';
import { parse } from 'yaml';

function latest(context: TestContext, tag: string, verified: boolean) {
  const folder = mkdtempSync(join(tmpdir(), 'php-reference-'));
  context.after(() => rmSync(folder, { recursive: true }));
  const gh = `#!/usr/bin/env bash
case "$*" in
'release view --repo example/php --json tagName --jq .tagName') echo '${tag}' ;;
'release verify ${tag} --repo example/php') exit ${verified ? 0 : 1} ;;
*) exit 99 ;;
esac
`;
  writeFileSync(join(folder, 'gh'), gh, { mode: 0o700 });
  const output = join(folder, 'output');
  const { status } = spawnSync('bash', [join(import.meta.dirname, 'latest-release.sh')], {
    env: {
      PATH: `${folder}:${process.env['PATH']}`,
      GITHUB_OUTPUT: output,
      GITHUB_REPOSITORY: 'example/php',
    },
  });
  return { status, output: existsSync(output) ? readFileSync(output, 'utf8') : '' };
}

test('the site shows the newest final version, and only a verified one', (context) => {
  assert.deepEqual(latest(context, '1.10.0', true), { status: 0, output: 'version=1.10.0\n' });
  for (const [tag, verified] of [
    ['1.10.0', false],
    ['1.10.0-rc.1', true],
    ['main', true],
    ['', true],
  ] as const) {
    assert.deepEqual(latest(context, tag, verified), { status: 1, output: '' }, tag);
  }
});

interface Job {
  needs?: string | string[];
  if?: string;
  uses?: string;
  environment?: { name: string };
  permissions?: Record<string, string>;
  outputs?: Record<string, string>;
  steps?: { uses?: string; run?: string; with?: Record<string, string> }[];
}

function workflow(file: string) {
  return parse(readFileSync(`.github/workflows/${file}`, 'utf8')) as {
    on: Record<string, unknown>;
    permissions: Record<string, string>;
    jobs: Record<string, Job>;
  };
}

test('only a release or a person deploys the site, from the tag of the release', () => {
  const { on, permissions, jobs } = workflow('reference.yml');
  assert.deepEqual(on, { workflow_call: null, workflow_dispatch: null });
  assert.deepEqual(permissions, {});
  const { build, deploy, ...others } = jobs;
  assert.deepEqual(others, {});
  const steps = build?.steps ?? [];
  const found = steps.findIndex(({ run }) => run === 'bash .github/scripts/latest-release.sh');
  const code = steps.findIndex(
    ({ with: inputs }) => inputs?.['ref'] === 'refs/tags/${{ steps.release.outputs.version }}',
  );
  const built = steps.findIndex(({ run }) => run === 'bash tools/reference.sh');
  assert.ok(found !== -1 && found < code && code < built);

  // The job that can write runs no code of this repository.
  assert.deepEqual(deploy?.permissions, { 'id-token': 'write', pages: 'write' });
  assert.equal(deploy?.environment?.name, 'github-pages');
  assert.equal(deploy?.steps?.length, 1);
  assert.match(deploy?.steps?.[0]?.uses ?? '', /^actions\/deploy-pages@/u);
  assert.equal(steps.at(-1)?.with?.['name'], build?.outputs?.['artifact']);

  const { reference } = workflow('release.yml').jobs;
  assert.equal(reference?.uses, './.github/workflows/reference.yml');
  assert.equal(reference?.needs, 'announce');
  assert.equal(reference?.if, "${{ !contains(inputs.version, '-') }}");
  const calls = Object.values(workflow('ci.yml').jobs).map((job) => job.uses);
  assert.ok(!calls.includes('./.github/workflows/reference.yml'));
});
