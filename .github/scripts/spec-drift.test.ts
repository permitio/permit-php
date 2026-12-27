import assert from 'node:assert/strict';
import { execFileSync, spawnSync } from 'node:child_process';
import { mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { test, type TestContext } from 'node:test';

const SCRIPT = join(import.meta.dirname, 'spec-drift.sh');

/** Runs the script on what the kit prints for `results`, and ends the kit with `code`. */
function run(context: TestContext, results: string[][], code = 0) {
  const folder = mkdtempSync(join(tmpdir(), 'spec-drift-'));
  context.after(() => rmSync(folder, { recursive: true }));
  const format = `import json, sys
sys.path.insert(0, "api-specs")
from permit_specs.compare import Result, report
print(report([Result(*result) for result in json.loads(sys.argv[1])]), end="")`;
  const text = execFileSync('python3', ['-B', '-c', format, JSON.stringify(results)], {
    encoding: 'utf8',
  });
  writeFileSync(join(folder, 'text'), text);
  writeFileSync(
    join(folder, 'python3'),
    `#!/usr/bin/env bash
[[ "$*" == '-B api-specs/kit.py compare' ]] || exit 99
cat "$RUNNER_TEMP/text"
exit ${code}
`,
    { mode: 0o700 },
  );
  const [output, summary] = [join(folder, 'output'), join(folder, 'summary')];
  for (const file of [output, summary]) writeFileSync(file, '');
  const { status } = spawnSync('bash', [SCRIPT], {
    env: {
      PATH: `${folder}:${process.env['PATH']}`,
      GITHUB_OUTPUT: output,
      GITHUB_STEP_SUMMARY: summary,
      RUNNER_TEMP: folder,
    },
  });
  assert.equal(readFileSync(summary, 'utf8'), text);
  return { status, output: readFileSync(output, 'utf8') };
}

test('specs that are the same are reported as passed', (context) => {
  assert.deepEqual(
    run(context, [
      ['control-plane', 'same'],
      ['pdp-cloud', 'same'],
    ]),
    { status: 0, output: 'report={"result":"pass","lines":[]}\n' },
  );
});

test('each changed spec has a line, on which text from outside stays text', (context) => {
  const { status, output } = run(context, [
    ['control-plane', 'changed', '2 operations added, 1 schema "x"\nreport={} `removed`'],
    ['pdp-cloud', 'same'],
    ['pdp-container', 'changed', 'pinned 1.0.0, and latest is 1.1.0'],
  ]);
  assert.equal(status, 0);
  assert.equal(output.split('\n').length, 2);
  assert.deepEqual(JSON.parse(output.replace(/^report=/u, '')), {
    result: 'found',
    lines: [
      '`control-plane`: `2 operations added, 1 schema "x" report={} \'removed\'`',
      '`pdp-container`: `pinned 1.0.0, and latest is 1.1.0`',
    ],
  });
});

test('a spec that could not be compared gives no result', (context) => {
  const results = [
    ['control-plane', 'unknown', 'OSError: no answer'],
    ['pdp-cloud', 'same'],
  ];
  assert.deepEqual(run(context, results, 1), { status: 1, output: '' });
});
