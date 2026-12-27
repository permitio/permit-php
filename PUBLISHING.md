# Publishing the PHP SDK

The package is `permitio/permit-php` on [Packagist][packagist]. Packagist reads the tags of this
repository, and publishes each new tag as a version. It needs no token of ours and gets no file from
us. **So a tag is a release**, and the [release workflow](.github/workflows/release.yml) creates it
only after a person approved it. A push, a merge and a pull request publish nothing.

Nobody can replace or remove a version, also not a release candidate, because the tags cannot change
and Composer keeps copies. The fix of a bad version is a new version.

## Prepare a release

1. Set the number in `src/Internal/Version.php`, such as `1.1.0`. A release candidate has the number
   of the final version there. Run `composer api`, because the snapshot of the public API has it
   too.
2. Write the notes in the [changelog](CHANGELOG.md) under a heading with this number, such as
   `## 1.1.0`. Use whole addresses for links, because the page of the release shows the same text.
3. For a final version, set it in the command of the [security
   policy](SECURITY.md#verify-a-release).
4. Merge to `main` and wait until `CI` is green.
5. [Rehearse](#rehearse-a-release), then release a candidate, then the final version. If the
   candidate is good, both can have the same commit.

## Rehearse a release

```sh
gh workflow run release.yml --repo permitio/permit-php --ref main -f version=1.1.0-rc.1
```

This checks the version, the changelog, `CI` and the settings. Then it builds the package as GitHub
builds it for Packagist, compares its files with the reviewed list in `tools/package-files.txt`,
installs it in an empty project on PHP 8.3 and 8.6, and runs `examples/check.php` there against a
stand-in for the PDP. It creates nothing, needs no approval and posts nothing to Slack.

A rehearsal cannot read two things: whether immutable releases are on, and who is on the bypass list
of the tag rule. The release checks the first one before it creates the tag.

The same check of the package runs on your machine, with PHP, Composer and `jq`:

```sh
bash tools/rehearse.sh
```

## Release

```sh
gh workflow run release.yml --repo permitio/permit-php --ref main -f version=1.1.0 -f publish=true
```

Then open the run, choose **Review deployments** and approve the environment `release`. Whoever
starts a release may approve it. Look at the results of `validate` and `package` first.

| Job | What it does |
| --- | --- |
| `validate` | Checks the version, the changelog, `CI` of this commit, the environment and the tag rule |
| `package` | Audits the development tools, builds the package and uses it in an empty project |
| Approval | A person allows the release |
| `publish` | Repeats the checks and creates the tag and the GitHub release |
| `verify` | Checks the signature of the release, waits until Packagist has the version with this commit, and uses it in an empty project |
| `announce` | Adds the notes to the GitHub release, and marks a final version as "Latest" |
| `reference` | Publishes the [API reference][reference] of a final version |
| `notify` | Posts the result to Slack |

`verify` compares every installed file with this commit. Until it passed, the GitHub release says
only that its notes follow. Code from the internet never runs in `publish`, the only job with the
key of the app.

## If a release fails

Use **Re-run failed jobs** in the same run. GitHub allows it for 30 days. A second run of `publish`
asks for the approval again, finds what the first one created, and changes nothing.

| What failed | What to do |
| --- | --- |
| `publish`, before the tag | Repair what the log names and run the failed jobs again. If the log says "Not Found" for the new release, a workflow file changed on `main` after this run started. Start a new run. |
| `verify` does not find the version | Look at the [package][packagist], choose **Update** there, and run the failed jobs again. |
| `verify` finds other files or another commit | Do not announce the version. Find the reason, and release a new version. |
| `announce` or `reference` | The version is out and good. Run the failed jobs again. |

To withdraw a bad version, release a fixed one first. Then name the problem in the notes of the bad
one, here and on GitHub, and publish a [security advisory][advisories] if it is a vulnerability.
`composer audit` then warns every application that has it.

## The site with the API reference

<https://permitio.github.io/permit-php/> shows the guides and the classes of the newest final
version. Its start page is the README. The [reference workflow](.github/workflows/reference.yml)
builds it from the tag that GitHub marks as "Latest". To publish it again:

```sh
gh workflow run reference.yml --repo permitio/permit-php --ref main
```

`bash tools/reference.sh` builds the same pages in `build/reference`. It fails if phpDocumentor
reports an error or a warning, a class has no page, a link leads nowhere, or a doc names something
that is not there. `CI` runs it too.

## Maintainer setup

An administrator does these steps once, in this order. `validate` stops until steps 2 and 3 are
done.

1. **Packagist.** Submit <https://github.com/permitio/permit-php> on [Packagist][submit]. Then add a
   webhook in the settings of this repository, so that Packagist sees a tag at once:
   - Payload URL: `https://packagist.org/api/github?username=` and the name of the maintainer.
   - Content type: `application/json`. Secret: the safe API token of the same maintainer.
   - Events: only the push event.

   Add a second maintainer, so that the package never depends on one account. Both accounts belong
   to named people and sign in with a security key.
2. **Environment `release`.** In **Settings**, **Environments**, create `release`:
   - Required reviewers: the team of the maintainers. Leave **Prevent self-review** off, because the
     team is small.
   - Turn **Allow administrators to bypass** off.
   - Deployment branches: **Selected branches**, with `main` only.
3. **App and tag rule.** Create a private GitHub App in the organization, without a webhook, with
   these repository permissions: **Contents** read and write, **Administration** read. Install it on
   this repository only. Then create a ruleset for tags with the target **All tags** that restricts
   creations, updates and deletions, and with this app as the only one on its bypass list.
4. **Key of the app.** Create a private key, and store it in the environment `release` and nowhere
   else: the variable `RELEASE_APP_CLIENT_ID` and the secret `RELEASE_APP_PRIVATE_KEY`. Delete the
   downloaded file. If the key is lost, create a new one and delete the old one in the app.
5. **Immutable releases.** Turn them on in the general settings of the repository. They count for
   later releases only.
6. **Pages.** In **Settings**, **Pages**, choose **GitHub Actions** as the source. Allow the
   environment `github-pages` for `main` only.
7. **The code from before 1.0.0.** It is in the branch `legacy`. Keep the branch protected against
   changes, and never give it a tag, because Packagist would publish it.
8. **Slack.** The workflows read `PERMITIO_RND_SLACK_WEBHOOK_URL` and
   `PERMITIO_SECURITY_ALERTS_SLACK_WEBHOOK_URL`, which the organization shares with this repository.
   Delete a repository secret that no workflow reads.
9. **Rehearse**, and then release a candidate, such as `1.1.0-rc.1`, to try the second half too.

The rule for `main` requires the check `CI`, the last job of the [CI
workflow](.github/workflows/ci.yml), which waits for the others. A new job needs no change of the
rule.

[advisories]: https://github.com/permitio/permit-php/security/advisories
[packagist]: https://packagist.org/packages/permitio/permit-php
[reference]: https://permitio.github.io/permit-php/
[submit]: https://packagist.org/packages/submit
