# Security policy

## Reporting a vulnerability

Report it privately, through GitHub's private vulnerability reporting:
[open a new report](https://github.com/wilderamorim/laravel-esignature/security/advisories/new), or go to the
**Security** tab of this repository and choose **Report a vulnerability**. You need a GitHub account.

Please do not open a public issue, pull request or discussion about a vulnerability before it is fixed.

Include, if you can:

- the version or commit, with the PHP and Laravel versions;
- what an attacker controls and what they get;
- the steps or a test that reproduces it. `Saloon\Http\Faking\MockClient` reproduces most cases without an account.

Never send a real token, webhook secret, document, signing link, file address or personal data. Replace them with
made-up values.

## Supported versions

No version has been released yet. Fixes go to the `main` branch. This section will list the supported versions after
the first release.

## Scope

This policy covers the code of this package. A problem in the service of a signature provider has to be reported to
that provider.

The [security guide](docs/guide/security.md) says what the package protects and what your application has to protect,
and [THREAT-MODEL.md](THREAT-MODEL.md) records the assumptions of the package. The package has not had an independent
security audit.
