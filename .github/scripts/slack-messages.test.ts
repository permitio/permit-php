import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { mkdtempSync, readdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { basename, join } from 'node:path';
import { test, type TestContext } from 'node:test';
import { parse } from 'yaml';

const FOLDER = '.github/workflows';
const RND = 'PERMITIO_RND_SLACK_WEBHOOK_URL';
const SECURITY = 'PERMITIO_SECURITY_ALERTS_SLACK_WEBHOOK_URL';

/** The workflows that post to Slack: the job, the secret of the channel and the other inputs. */
const POSTS = {
  'ci.yml': { name: 'alert', secret: RND, inputs: { message: 'checks' } },
  'release.yml': { name: 'notify', secret: RND, inputs: { message: 'release' } },
  'security.yml': {
    name: 'notify',
    secret: SECURITY,
    inputs: { message: 'security-scan', steps: '${{ toJSON(steps) }}' },
  },
  'spec-drift.yml': { name: 'notify', secret: RND, inputs: { message: 'checks' } },
};

interface Step {
  id?: string;
  if?: string;
  uses?: string;
  run?: string;
  env?: Record<string, string>;
  with?: Record<string, string>;
}

interface Job {
  if?: string;
  needs?: string | string[];
  outputs?: Record<string, string>;
  steps?: Step[];
}

function read(file: string) {
  return readFileSync(join(FOLDER, file), 'utf8');
}

function postOf(file: keyof typeof POSTS) {
  const { jobs } = parse(read(file)) as { jobs: Record<string, Job> };
  const job = jobs[POSTS[file].name] ?? {};
  const { needs = [], steps = [] } = job;
  const [post, last] = steps.slice(-2);
  assert.ok(post && last);
  const { config = '', ...inputs } = post.with ?? {};
  return { jobs, job, needs: [needs].flat(), steps, post, last, config, inputs };
}

/** Every string in a configuration, with the key that holds it. */
function strings(value: unknown, key = ''): [string, string][] {
  if (typeof value === 'string') return [[key, value]];
  if (typeof value !== 'object' || value === null) return [];
  return Object.entries(value).flatMap(([name, inner]) => strings(inner, name));
}

test('only these workflows post to Slack', () => {
  const files = readdirSync(FOLDER).filter((file) => /slack/iu.test(read(file)));
  assert.deepEqual(files.toSorted(), Object.keys(POSTS));
});

for (const file of Object.keys(POSTS) as (keyof typeof POSTS)[]) {
  const { secret, inputs: expected } = POSTS[file];
  const { jobs, job, needs, steps, post, last, config, inputs } = postOf(file);
  const webhook = `\${{ secrets.${secret} }}`;

  test(`${file} posts to its own channel, also when a job or a step before it failed`, () => {
    assert.match(post.uses ?? '', /^permitio\/actions\/slack-notify@[0-9a-f]{40}$/u);
    const needed = '${{ toJSON(needs) }}';
    assert.deepEqual(inputs, { 'webhook-url': webhook, needs: needed, ...expected });
    // The action and its backup use the secret, and nothing else in the workflow does.
    assert.deepEqual(read(file).match(/\$\{\{ secrets\.\w*SLACK\w* \}\}/gu), [webhook, webhook]);
    assert.match(job.if ?? '', /\balways\(\)/u);
    for (const step of steps) assert.match(step.if ?? '', /^\$\{\{ always\(\)/u);
    for (const part of [job, post, last]) assert.ok(!Object.hasOwn(part, 'continue-on-error'));
  });

  test(`${file} reports every job it waits for, and only what exists`, () => {
    // GitHub fills in an expression before the action reads the JSON, so it could change it.
    assert.doesNotMatch(config, /\$\{\{/u);
    const texts = strings(JSON.parse(config));
    const ids = steps.flatMap(({ id }) => id ?? []);
    const reported = texts.filter(([key]) => key === 'job').map(([, name]) => name);
    // Without a list of jobs, the message reports each job of `needs`.
    if (expected.message !== 'checks') assert.deepEqual(reported.toSorted(), needs.toSorted());
    for (const [key, text] of texts) {
      if (key === 'step') assert.ok(ids.includes(text), text);
      for (const [, name = '', output = ''] of text.matchAll(
        /\{needs\.([\w-]+)\.outputs\.([\w-]+)\}/gu,
      )) {
        assert.ok(needs.includes(name), text);
        assert.ok(Object.hasOwn(jobs[name]?.outputs ?? {}, output), text);
      }
      for (const [, id = ''] of text.matchAll(/\{steps\.([\w-]+)\./gu)) {
        assert.ok(ids.includes(id), text);
      }
    }
  });

  test(`${file} still posts when GitHub could not start the action`, (context) => {
    assert.equal(post.id, 'post');
    assert.equal(last.if, "${{ always() && steps.post.outputs.outcome == '' }}");
    assert.equal(last.env?.['WEBHOOK'], webhook);
    const { TEXT = '' } = last.env ?? {};
    // Nothing escapes this text, so it must not hold a name from outside.
    assert.doesNotMatch(TEXT, /\$\{\{/u);
    const env = {
      WEBHOOK: 'https://hooks.example.com/test',
      RUN: 'https://github.com/example/sdk/actions/runs/123',
      TEXT,
    };
    const { folder, path } = stubCurl(context);
    const run = (code: string) =>
      spawnSync('bash', ['--noprofile', '--norc', '-euo', 'pipefail', '-c', last.run ?? ''], {
        encoding: 'utf8',
        env: { PATH: path, FOLDER: folder, CURL_EXIT: code, ...env },
      });
    assert.equal(run('0').status, 0);
    const { text } = JSON.parse(readFileSync(join(folder, 'body'), 'utf8')) as { text: string };
    assert.equal(text, `${TEXT} <${env.RUN}|View the run>`);
    assert.match(text, /^:rotating_light: .*permitio\/permit-php/u);
    // The command line of a process is public on the runner, so the webhook is not in it.
    assert.doesNotMatch(readFileSync(join(folder, 'arguments'), 'utf8'), /hooks/u);
    assert.equal(readFileSync(join(folder, 'config'), 'utf8'), `url = "${env.WEBHOOK}"\n`);
    assert.equal(run('22').status, 22);
  });
}

test('the weekly message reads the reports where the scans leave them', () => {
  const { jobs, steps, config } = postOf('security.yml');
  const { parts } = JSON.parse(config) as { parts: Record<'type' | 'job' | 'step', string>[] };
  const reports = parts.filter(({ type }) => type === 'report');
  assert.ok(reports.length > 0);
  for (const { job, step, ...part } of reports) {
    const download = steps.find(({ id }) => id === step)?.with;
    const upload = jobs[job]?.steps?.find(({ uses }) => uses?.includes('/upload-artifact@'))?.with;
    assert.ok(download && upload, step);
    assert.equal(download['name'], upload['name']);
    const saved = join(download['path'] ?? '', basename(upload['path'] ?? ''));
    assert.deepEqual(
      strings(part).filter(([key]) => key === 'file'),
      [['file', saved.replace('${{ runner.temp }}', '{env.RUNNER_TEMP}')]],
    );
  }
});

/** A PATH on which curl saves its input, its arguments and its configuration. */
function stubCurl(context: TestContext) {
  const folder = mkdtempSync(join(tmpdir(), 'slack-messages-'));
  context.after(() => rmSync(folder, { recursive: true }));
  const script = `#!/usr/bin/env bash
set -euo pipefail
cat >"$FOLDER/body"
echo "$@" >"$FOLDER/arguments"
cat "\${@: -1}" >"$FOLDER/config"
exit "$CURL_EXIT"
`;
  writeFileSync(join(folder, 'curl'), script, { mode: 0o700 });
  return { folder, path: `${folder}:${process.env['PATH']}` };
}
