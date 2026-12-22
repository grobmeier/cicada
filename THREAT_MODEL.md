# Cicada 1.0 threat model

This document covers the router, native PHP renderer, route index and CLI.
The application controls routes, callbacks, view names and filesystem paths.
A remote client controls the request. The web server and deployment account are trusted.
Protect application code, private data, response integrity and service availability.

| Boundary | Risk | Controls and remaining work |
| --- | --- | --- |
| Client to server | Excess traffic, slow requests and large inputs | The router limits the target to 8,192 bytes and body to 1 MiB. Configure timeouts, header and body limits, and rate limits at the server. PHP can receive data before the router runs. |
| Server to callback | Unauthorised access or unintended changes | Routing selects a handler. Authenticate callers, check access to each record, validate inputs and protect browser forms against CSRF. Verify webhook signatures before side effects. |
| Request to storage | Injection or unintended file access | Treat route values and bodies as untrusted. Bind SQL parameters. Map public identifiers to known resources. Keep path decoding consistent between the proxy and application. |
| Data to browser | Script injection | Plain strings produce text. HTML responses contain the supplied markup. Use the renderer’s `$e` for HTML text and quoted attributes. Validate URL schemes separately. Keep untrusted data out of inline scripts and styles. |
| Files to interpreter | Execution of untrusted code | PHP views, route registration files and PHP indexes execute in the application or CLI process. Select files in trusted code. Keep them and their parent directories outside writable trees. Never compile user uploads. |
| Index to router | Stale or modified routes | Rebuild with each deployment. Keep automatic JSON indexes private. Use read-only production indexes from a trusted build. Cache checksums detect damage but cannot prove who produced a file. |
| Application to operator | Disclosure through errors or logs | Restrict logs and redact sensitive fields. Do not send exception details to clients. Use TLS and keep PHP and the server patched. |

Cicada does not isolate malicious PHP code or protect an application after a host compromise.
Test access decisions and deployment permissions in your application.
[Report security problems privately](SECURITY.md).
