# Support

Cicada 1.0 requires PHP 8.4 or later in the PHP 8 series.
[Continuous integration](https://github.com/grobmeier/cicada/actions/workflows/php.yml)
tests the standalone distribution and Composer installation on PHP 8.4 and 8.5.
The old Symfony implementation has a separate regression suite on PHP 8.4.

Start with the [examples](https://grobmeier.solutions/cicada/) or the
[method reference](https://grobmeier.solutions/cicada/reference/).
The documented routing, request, response and template APIs are the public interface.
Treat internal classes and the generated route index format as implementation details.
Rebuild indexes when you upgrade.

For a reproducible bug, [open an issue](https://github.com/grobmeier/cicada/issues).
Include a small route, a request, the actual response and the response you expected.
Specify your PHP version, Cicada version, server and cache mode.
Remove secrets and personal data. Use the [private reporting procedure](SECURITY.md) for security issues.

Support is community based. There is no guaranteed response time.
