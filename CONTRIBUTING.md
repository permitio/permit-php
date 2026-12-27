# Contributing to the Permit.io PHP SDK

Open a pull request against `main`. Describe the change, what it means for an application that uses
the SDK, and how you tested it. Add a test for each fix. Follow the [code of
conduct](CODE_OF_CONDUCT.md), and report vulnerabilities [privately](SECURITY.md).

## Set up a checkout

You need:

- PHP 8.3 or later with the extensions `curl`, `dom`, `json`, `mbstring`, `openssl`, `pcntl`,
  `tokenizer`, `xml` and `xmlwriter`
- Composer 2.11.4, which honors the cooldown of seven days in [composer.json](composer.json)
- Python 3.11 or later for the [spec kit](api-specs/README.md) and the tests that use it
- Git, Bash and `jq`
- Node.js and pnpm in the versions of [package.json](package.json), only for the workflow scripts in
  [.github/scripts](.github/scripts/) and for the Git hooks

Run these commands from the root of the repository:

```sh
composer install --no-plugins --no-scripts
pnpm install --frozen-lockfile --ignore-scripts
pnpm exec prek install
```

## Check a change

```sh
vendor/bin/phpunit tests/Service/UsersServiceTest.php
composer format
composer typecheck
composer test
pnpm exec prek run --all-files
```

The tests need no API key and no network, because a server on your machine answers them. Never print
an API key, a whole reply or an exception that is not cleaned, and use synthetic users in tests.

| Folder | Contents |
| --- | --- |
| `src` | The SDK. Everything in `Permit\Internal` can change in any version. |
| `src/Model`, `tests/Generated` | Written by `composer models` from the spec. Do not edit them. |
| `api-specs` | The pinned API specs, the list of operations, and the wire cases that other SDKs have too |
| `tests/Conformance` | Plays the wire cases against the SDK |
| `examples` | One small program for each service |
| `docs` | Guides |
| `tools` | Tools for the build and for CI |

- To add a method for an operation of the API, follow [Add an API
  operation](docs/adding-operations.md).
- A change of the public API changes `api/permit-php.txt`. Run `composer api` after an intended one,
  and review the difference. Within a major version, a public name, a type and the name of a
  parameter stay as they are.
- A new file in the root of the repository stays out of the package. If applications need it, change
  `.gitattributes` and `tools/package-files.txt` together. `bash tools/rehearse.sh` builds the
  package from your last commit and installs it in an empty project.
- `bash tools/reference.sh` builds the [site](https://permitio.github.io/permit-php/) with the
  guides and the API reference in `build/reference`. It fails for a warning, for a link that leads
  nowhere, and for a doc that names something that is not there. A new guide in `docs` needs a line
  in the menu, `.phpdoc/template/components/sidebar.html.twig`.
- An example in the comment of a public class or method is a block of PHP. `tests/Docs` runs it, so
  add what it has to do to `SampleCases`.

`CI` runs the tests on PHP 8.3, 8.4, 8.5 and 8.6, and once more with libcurl 7.88 from Debian 12 and
with libcurl 8.23 from Alpine 3.23. The tests have to cover 95% of the code that is not generated.
The first failure of a long job stops the others.

## Dependencies

The SDK needs no Composer package at run time, and a test keeps it so. Commit the lockfiles with a
change of the development tools. A weekly scan checks both lockfiles and the Git history.

Dependabot opens pull requests for Composer, npm, GitHub Actions and the Git hooks. It does not know
these versions, so update them by hand, with the hash or the digest beside each:

- the images of the job `libcurl` in [ci.yml](.github/workflows/ci.yml). They have to stay on Debian
  12 and Alpine 3.23, because of their versions of libcurl.
- Composer in the workflows and in this file
- phpDocumentor in [reference.sh](tools/reference.sh)
- Gitleaks in [install-gitleaks.sh](.github/scripts/install-gitleaks.sh), and Trivy and zizmor in
  the workflows

## Workflows

The rule for `main` requires the check `CI` alone, which waits for every other job of its workflow.
Each Monday, `security.yml` scans the dependencies and the history, and `spec-drift.yml` compares
the published API specs with the pinned ones.

The workflows post to Slack with the shared action `slack-notify` of
[permitio/actions](https://github.com/permitio/actions). The `config` of the step says what the
message reports. With `dry-run: true` the action posts nothing and has the message in its output
`payload`. Do not print the message of the security scan in a public log.

A merge into `main` publishes nothing. See [Publishing](PUBLISHING.md) for the maintainers' steps.
