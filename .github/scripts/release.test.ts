import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { existsSync, mkdirSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { test, type TestContext } from 'node:test';
import { parse } from 'yaml';

const HERE = 'a'.repeat(40);
const OTHER = 'b'.repeat(40);
const REPOSITORY = 'repos/example/php';

/** What the stand-in for `gh` answers: the end of a request, and the JSON for it. */
type Answers = Record<string, unknown>;

/** Answers as GitHub does, writes down each command, and creates the tag of a new release. */
const GH = `#!/usr/bin/env bash
set -euo pipefail
echo "$*" >>"$FOLDER/commands"
case "$1 $2" in
'api '*) answer=$FOLDER/answers/\${2//[^a-z0-9]/_} ;;
'release create')
  if [[ -n \${CREATED-} ]]; then
    printf '[{"ref": "refs/tags/%s", "object": {"sha": "%s"}}]' "$3" "$CREATED" >"$FOLDER/tags"
    cp "$FOLDER/tags" "$FOLDER/answers/"*matching_refs*
  fi
  printf '{"isDraft": false, "isImmutable": %s}' "\${IMMUTABLE-true}" >"$FOLDER/answers/release"
  exit ;;
'release edit') cat >"$FOLDER/notes"; exit ;;
*) answer=$FOLDER/answers/release ;;
esac
if [[ ! -e $answer ]]; then
  echo '{"message": "Not Found"}'
  exit 1
fi
if [[ "$*" == *' --jq '* ]]; then jq -r "\${@: -1}" "$answer"; else cat "$answer"; fi
`;

function project(context: TestContext, answers: Answers = {}) {
  const folder = mkdtempSync(join(tmpdir(), 'php-release-'));
  context.after(() => rmSync(folder, { recursive: true }));
  for (const name of ['answers', 'bin', 'src/Internal']) {
    mkdirSync(join(folder, name), { recursive: true });
  }
  const stub = (name: string, body: string) => {
    writeFileSync(join(folder, 'bin', name), body, { mode: 0o700 });
  };
  stub('gh', GH);
  for (const [name, answer] of Object.entries(answers)) {
    const file = name === 'release' ? name : `${REPOSITORY}/${name}`.replaceAll(/[^a-z0-9]/gu, '_');
    writeFileSync(join(folder, 'answers', file), JSON.stringify(answer));
  }
  const php = "<?php\n\nfinal class Version\n{\n    public const string NUMBER = '1.2.0';\n}\n";
  writeFileSync(join(folder, 'src/Internal/Version.php'), php);
  const changes = '# Changelog\n\n## 1.2.0\n\n- New.\n  More.\n\n## 1.1.0\n\n- Old.\n\n## 1.0.0\n';
  writeFileSync(join(folder, 'CHANGELOG.md'), changes);
  const read = (name: string) => {
    const file = join(folder, name);
    return existsSync(file) ? readFileSync(file, 'utf8') : '';
  };
  const run = (script: string, env: Record<string, string> = {}, ...args: string[]) =>
    spawnSync('bash', [join(import.meta.dirname, script), ...args], {
      cwd: folder,
      encoding: 'utf8',
      env: {
        PATH: `${join(folder, 'bin')}:${process.env['PATH']}`,
        FOLDER: folder,
        GITHUB_OUTPUT: join(folder, 'output'),
        GITHUB_REF: 'refs/heads/main',
        GITHUB_REPOSITORY: 'example/php',
        GITHUB_SHA: HERE,
        VERSION: '1.2.0',
        ...env,
      },
    });
  return { folder, stub, read, run };
}

const tagged = (version: string, sha: string) => [
  { ref: `refs/tags/${version}`, object: { sha, type: 'commit' } },
];
const checks = (...conclusions: (string | null)[]) => ({
  check_runs: conclusions.map((conclusion) => ({ app: { slug: 'github-actions' }, conclusion })),
});
const ci = `commits/${HERE}/check-runs?check_name=CI&filter=latest`;

test('a commit with passed checks can be released as the version that it declares', (context) => {
  for (const version of ['1.2.0', '1.2.0-rc.1']) {
    for (const tags of [
      [],
      // GitHub finds each tag that starts with the name.
      tagged(`${version}0`, OTHER),
      // A second run of a release that failed halfway.
      tagged(version, HERE),
    ]) {
      const { run } = project(context, {
        [`git/matching-refs/tags/${version}`]: tags,
        [ci]: checks('success'),
      });
      const done = run('check-release.sh', { VERSION: version });
      assert.equal(done.status, 0, done.stdout + done.stderr);
    }
  }
});

test('every other commit and version is refused, with the reason', (context) => {
  const tags = 'git/matching-refs/tags/1.2.0';
  const good: Answers = { [tags]: [], [ci]: checks('success') };
  const cases: [string, RegExp, Answers, Record<string, string>][] = [
    ['another branch', /come from main/u, good, { GITHUB_REF: 'refs/heads/feature' }],
    ['a tag', /come from main/u, good, { GITHUB_REF: 'refs/tags/1.2.0' }],
    ['a leading v', /without a v/u, good, { VERSION: 'v1.2.0' }],
    ['two numbers', /without a v/u, good, { VERSION: '1.2' }],
    ['a leading zero', /without a v/u, good, { VERSION: '1.02.0' }],
    ['a beta', /without a v/u, good, { VERSION: '1.2.0-beta.1' }],
    ['a second line', /without a v/u, good, { VERSION: '1.2.0\n1.2.0' }],
    ['another number', /Version\.php has 1\.2\.0/u, good, { VERSION: '1.2.1' }],
    ['a used version', /never changes/u, { ...good, [tags]: tagged('1.2.0', OTHER) }, {}],
    ['a failed check', /has not passed/u, { ...good, [ci]: checks('failure') }, {}],
    ['a running check', /has not passed/u, { ...good, [ci]: checks('success', null) }, {}],
    ['no check', /has not passed/u, { ...good, [ci]: checks() }, {}],
    [
      'a check of another app',
      /has not passed/u,
      { ...good, [ci]: { check_runs: [{ app: { slug: 'other' }, conclusion: 'success' }] } },
      {},
    ],
    ['no answer about tags', /Not Found|^$/u, { [ci]: checks('success') }, {}],
  ];
  for (const [name, reason, answers, env] of cases) {
    const refused = project(context, answers).run('check-release.sh', env);
    assert.notEqual(refused.status, 0, name);
    assert.match(refused.stdout, reason, name);
  }
});

test('a version without notes in the changelog is refused', (context) => {
  const { folder, run } = project(context, {
    'git/matching-refs/tags/1.2.0': [],
    [ci]: checks('success'),
  });
  for (const text of ['## 1.1.0\n\n- Old.\n', '## 1.2.0\n\n## 1.1.0\n\n- Old.\n', '## 1.2.0\n']) {
    writeFileSync(join(folder, 'CHANGELOG.md'), text);
    const refused = run('check-release.sh');
    assert.equal(refused.status, 1);
    assert.match(refused.stderr, /needs notes under the heading '## 1\.2\.0'/u);
  }
});

const environment = {
  name: 'release',
  can_admins_bypass: false,
  deployment_branch_policy: { protected_branches: false, custom_branch_policies: true },
  protection_rules: [{ type: 'required_reviewers', reviewers: [{ type: 'Team' }] }],
};
const ruleset = {
  target: 'tag',
  enforcement: 'active',
  conditions: { ref_name: { include: ['~ALL'], exclude: [] as string[] } },
  rules: [{ type: 'creation' }, { type: 'update' }, { type: 'deletion' }],
};
const settings = (own: object = {}, rules: object = {}): Answers => ({
  'environments/release': { ...environment, ...own },
  'rulesets?targets=tag&per_page=100': [{ id: 5 }, { id: 7 }],
  'rulesets/5': { ...ruleset, enforcement: 'disabled' },
  'rulesets/7': { ...ruleset, ...rules },
});

test('a release needs a protected environment and protected tags', (context) => {
  const run = (answers: Answers) => project(context, answers).run('check-settings.sh');
  const done = run(settings());
  assert.equal(done.status, 0, done.stdout + done.stderr);

  const { 'environments/release': none, ...missing } = settings();
  assert.ok(none);
  assert.match(run(missing).stdout, /administrator has to create it/u);
  for (const own of [
    { can_admins_bypass: true },
    { deployment_branch_policy: null },
    { protection_rules: [] },
    { protection_rules: [{ type: 'required_reviewers', reviewers: [] }] },
    { protection_rules: [{ type: 'wait_timer', wait_timer: 5 }] },
  ]) {
    const refused = run(settings(own));
    assert.equal(refused.status, 1, JSON.stringify(own));
    assert.match(refused.stdout, /needs required reviewers/u);
  }
  for (const rules of [
    { enforcement: 'evaluate' },
    { target: 'branch' },
    { rules: ruleset.rules.slice(1) },
    { rules: ruleset.rules.slice(0, 2) },
    { conditions: { ref_name: { include: ['refs/tags/v*'], exclude: [] } } },
    { conditions: { ref_name: { include: ['~ALL'], exclude: ['refs/tags/1.*'] } } },
  ]) {
    const refused = run(settings({}, rules));
    assert.equal(refused.status, 1, JSON.stringify(rules));
    assert.match(refused.stdout, /No active ruleset/u);
  }
});

const TAGS = 'git/matching-refs/tags/1.2.0';
const RELEASED = { isDraft: false, isImmutable: true };

test('a release starts without its notes and without the mark Latest', (context) => {
  for (const [version, mark] of [
    ['1.2.0', '--latest=false'],
    ['1.2.0-rc.1', '--prerelease'],
  ] as const) {
    const { read, run } = project(context, {
      'immutable-releases': { enabled: true },
      [`git/matching-refs/tags/${version}`]: [],
    });
    const done = run('publish-release.sh', { VERSION: version, CREATED: HERE });
    assert.equal(done.status, 0, done.stdout + done.stderr);
    const creates = read('commands')
      .split('\n')
      .filter((line) => line.startsWith('release create'));
    assert.equal(creates.length, 1);
    assert.ok(
      creates[0]?.startsWith(
        `release create ${version} --repo example/php --target ${HERE} ${mark} --title ${version} `,
      ),
      creates[0],
    );
  }
});

test('a second run finds the release and creates nothing', (context) => {
  const { read, run } = project(context, {
    'immutable-releases': { enabled: true },
    [TAGS]: tagged('1.2.0', HERE),
    release: RELEASED,
  });
  assert.equal(run('publish-release.sh').status, 0);
  assert.doesNotMatch(read('commands'), /release create/u);
});

test('nothing is published over another version or into a repository that can change it', (context) => {
  for (const [answers, reason] of [
    [{ [TAGS]: [] }, /Immutable releases are off/u],
    [{ [TAGS]: [], 'immutable-releases': { enabled: false } }, /Immutable releases are off/u],
    [{ [TAGS]: tagged('1.2.0', OTHER), 'immutable-releases': { enabled: true } }, /never changes/u],
  ] as const) {
    const { read, run } = project(context, answers);
    const refused = run('publish-release.sh', { CREATED: HERE });
    assert.equal(refused.status, 1);
    assert.match(refused.stdout, reason);
    assert.doesNotMatch(read('commands'), /release create/u);
  }
});

test('a release with another commit or one that can change is not announced', (context) => {
  for (const [env, reason] of [
    [{ CREATED: OTHER }, /not at the commit/u],
    [{}, /not at the commit/u],
    [{ CREATED: HERE, IMMUTABLE: 'false' }, /can still change/u],
  ] as const) {
    const { run } = project(context, { 'immutable-releases': { enabled: true }, [TAGS]: [] });
    const refused = run('publish-release.sh', env);
    assert.equal(refused.status, 1);
    assert.match(refused.stdout, reason);
  }
});

test('the notes come from the changelog, and only a final version is Latest', (context) => {
  for (const [version, latest] of [
    ['1.2.0', ' --latest'],
    ['1.2.0-rc.1', ''],
  ] as const) {
    const { read, run } = project(context);
    const done = run('announce-release.sh', { VERSION: version });
    assert.equal(done.status, 0, done.stderr);
    assert.equal(
      read('commands'),
      `release edit ${version} --repo example/php --notes-file -${latest}\n`,
    );
    assert.equal(read('notes'), '- New.\n  More.\n');
  }
});

/** A stand-in for Packagist. Each request reads the next of `replies`, and then the last one. */
function packagist(context: TestContext, replies: unknown[]) {
  const { folder, stub, read, run } = project(context);
  replies.forEach((reply, index) => {
    writeFileSync(join(folder, `reply${index}`), JSON.stringify(reply));
  });
  stub(
    'curl',
    `#!/usr/bin/env bash
set -euo pipefail
number=$(wc -l <"$FOLDER/requests" 2>/dev/null || echo 0)
echo "\${@: -1}" >>"$FOLDER/requests"
if ((number >= ${replies.length})); then number=${replies.length - 1}; fi
if [[ $(cat "$FOLDER/reply$((number))") == null ]]; then exit 22; fi
cat "$FOLDER/reply$((number))"
`,
  );
  stub('sleep', '#!/usr/bin/env bash\necho "$1" >>"$FOLDER/waits"\n');
  return { read, run: () => run('wait-for-packagist.sh') };
}

const packages = (...versions: object[]) => ({
  packages: { 'permitio/permit-php': versions },
  minified: 'composer/2.0',
});
const entry = (version: string, reference: string) => ({ version, source: { reference } });

test('the check waits until Packagist has the version from this commit', (context) => {
  const old = packages(entry('1.1.0', OTHER));
  const { read, run } = packagist(context, [null, old, packages(entry('1.2.0', HERE))]);
  const done = run();
  assert.equal(done.status, 0, done.stdout + done.stderr);
  assert.equal(read('waits'), '15\n15\n');
  assert.equal(
    read('requests'),
    'https://repo.packagist.org/p2/permitio/permit-php.json\n'.repeat(3),
  );
});

test('a version with the commit of the entry before it has that commit', (context) => {
  // Packagist leaves out what an entry has in common with the one before it.
  const { run } = packagist(context, [packages(entry('1.3.0', HERE), { version: '1.2.0' })]);
  assert.equal(run().status, 0);
});

test('another commit fails at once, and a missing version after a while', (context) => {
  const other = packagist(context, [packages(entry('1.2.0', OTHER), entry('1.1.0', HERE))]);
  const refused = other.run();
  assert.equal(refused.status, 1);
  assert.match(refused.stdout, new RegExp(`has 1\\.2\\.0 from the commit ${OTHER}`, 'u'));
  assert.equal(other.read('waits'), '');

  const missing = packagist(context, [packages(entry('1.2.0-rc.1', HERE))]);
  const late = missing.run();
  assert.equal(late.status, 1);
  assert.match(late.stdout, /does not have 1\.2\.0 yet/u);
  assert.equal(missing.read('waits').split('\n').length - 1, 80);
});

interface Job {
  needs?: string | string[];
  if?: string;
  environment?: string;
  permissions?: Record<string, string>;
  steps?: { uses?: string; run?: string; with?: Record<string, string> }[];
}

const { on, jobs } = parse(readFileSync('.github/workflows/release.yml', 'utf8')) as {
  on: { workflow_dispatch: { inputs: Record<string, { type: string; default?: unknown }> } };
  jobs: Record<string, Job>;
};

test('only a person starts a release, and it is a rehearsal unless they say so', () => {
  assert.deepEqual(Object.keys(on), ['workflow_dispatch']);
  const { version, publish } = on.workflow_dispatch.inputs;
  assert.equal(version?.type, 'string');
  assert.deepEqual([publish?.type, publish?.default], ['boolean', false]);
  assert.equal(jobs['publish']?.if, 'inputs.publish');

  /** The jobs that `name` waits for, directly or not. */
  const before = (name: string): string[] =>
    [jobs[name]?.needs ?? []].flat().flatMap((need) => [need, ...before(need)]);
  const rehearsed = ['validate', 'package'];
  assert.deepEqual([...new Set(before('publish'))].toSorted(), rehearsed.toSorted());
  for (const [name, job] of Object.entries(jobs)) {
    if (rehearsed.includes(name)) {
      assert.equal(job.if, undefined, name);
    } else if (name === 'notify') {
      assert.equal(job.if, '${{ always() && inputs.publish }}');
    } else if (name !== 'publish') {
      // Without always() or a like function, a job is skipped with the one that it needs.
      assert.ok(before(name).includes('publish'), name);
      assert.doesNotMatch(job.if ?? '', /always|cancelled|failure/u, name);
    }
  }
});

test('only the approved job can use the app, and it checks the approval first', () => {
  const text = readFileSync('.github/workflows/release.yml', 'utf8');
  assert.equal(text.match(/RELEASE_APP_PRIVATE_KEY/gu)?.length, 1);
  for (const [name, { environment: protectedBy, steps = [] }] of Object.entries(jobs)) {
    const token = steps.findIndex(({ uses }) => uses?.includes('/create-github-app-token@'));
    assert.equal(token !== -1, name === 'publish', name);
    assert.equal(protectedBy, name === 'publish' ? 'release' : undefined, name);
    if (name !== 'publish') continue;
    const check = steps.findIndex(({ run }) => run === 'bash .github/scripts/check-settings.sh');
    assert.ok(check !== -1 && check < token);
    const { 'client-id': id, 'private-key': key, ...rights } = steps[token]?.with ?? {};
    assert.ok(id && key);
    assert.deepEqual(rights, {
      'permission-administration': 'read',
      'permission-contents': 'write',
    });
    // Code from the internet never runs next to the token.
    assert.ok(steps.every(({ run = '' }) => !/composer|npm/u.test(run)));
  }
});

test('the changelog of this checkout has notes that also work on the page of the release', () => {
  const version = /NUMBER = '(.*)';/u.exec(readFileSync('src/Internal/Version.php', 'utf8'))?.[1];
  assert.ok(version);
  const { status, stdout } = spawnSync(
    'bash',
    [join(import.meta.dirname, 'release-notes.sh'), version],
    { encoding: 'utf8' },
  );
  assert.equal(status, 0);
  // A link has to be whole there, because the page knows no other file and no list of links.
  for (const [link, target = ''] of stdout.matchAll(/\]([([][^)\]]*)/gu)) {
    assert.match(target, /^\(https:\/\//u, link);
  }
});
