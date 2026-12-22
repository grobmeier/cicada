# Security policy

## Report a vulnerability

[Send a private report to the maintainers](https://github.com/grobmeier/cicada/security/advisories/new).
Include the Cicada and PHP versions, the installation method, the relevant configuration,
a minimal example with synthetic data, and the expected and actual results.
Remove credentials and personal information. Keep the report out of public issues.

The maintainers use the private report to confirm the impact, discuss a fix and coordinate disclosure.
Check [security advisories](https://github.com/grobmeier/cicada/security/advisories) and
[releases](https://github.com/grobmeier/cicada/releases) for affected versions and updates.

## Supported code

Security fixes apply to the latest 1.0.x patch of the core, PHP renderer, compiler and CLI.
Use an [upstream-supported PHP release](https://www.php.net/supported-versions.php) with the latest patches.
See [support](SUPPORT.md) for the tested versions. The 0.x packages, archived Symfony implementation,
example applications and benchmark fixtures are outside this policy.

## Deploy safely

- Serve only your public directory. Keep source, templates, route indexes and logs outside it.
- Treat templates and prebuilt PHP indexes as executable code. Allow only the deployment account to change them.
- Use a separate private directory for automatic JSON indexes. Keep uploads elsewhere.
- Disable error display in production. Restrict access to logs.
- Verify the release checksum and monitor updates even if you copied only one file.

See the [threat model](THREAT_MODEL.md) for application responsibilities and limits.
