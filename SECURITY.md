# Security policy

## Report a vulnerability privately

Use [Report a vulnerability][report] in GitHub's **Security** tab. If the form is
unavailable, contact <support@permit.io>. Keep vulnerability details out of public
issues and pull requests.

Include the affected commit from your `composer.lock`, PHP and dependency versions,
the operation involved and a minimal reproducer. Describe the expected and observed
behavior. Use synthetic users, resources and tenant keys. Redact authorization headers,
API keys, response bodies, customer data and private hostnames.

If a credential was exposed, contact its owner immediately to arrange revocation and
rotation. Include the file, line and commit in the private report. Omit the credential.

## Support and disclosure

Security fixes target the latest revision of `main`. The SDK has no separately maintained
version branches. Include older affected revisions in your report when known.

Maintainers investigate privately, verify the impact and test a fix. They coordinate a
disclosure date with the reporter and publish a security advisory when a fixed revision
is available. Keep details private until the agreed disclosure date.

## Application guidance

Store environment keys on the server. Use trusted HTTPS endpoints for remote PDP and
management requests, and keep certificate verification enabled. Take user and tenant
identities from authenticated application state. If the PDP is unreachable or returns
an invalid response, deny access and record a sanitized diagnostic.

[report]: https://github.com/permitio/permit-php/security/advisories/new
