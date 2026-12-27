# Admin end-to-end tests (static workflow)

These Playwright tests exercise the real WordPress Admin page and authenticated AJAX discovery, setup, check execution and cleanup using synthetic plugins. They cover the static portion of #607, including an existing Behat add-on, an inactive plugin, rendered findings, a JSON download, repeat scans and invalid requests.

Runtime-only, mixed and all-category active-plugin execution are not covered by this initial suite. They require follow-up once the existing runtime authentication failure (#1445) is addressed; this initial contribution does not close #607.

## Run locally

Use a disposable native WordPress site only. From a full checkout named `plugin-check`, with Docker, Node.js (see the repository's .nvmrc), npm and Composer installed:

1. Install dependencies: `composer install --no-dev`, `npm ci`, and `npm ci --prefix tests/e2e`.
2. Install Chromium: `npm exec --prefix tests/e2e -- playwright install chromium` (on Linux CI use `--with-deps`).
3. Start `npm run wp-env -- start --config=.wp-env.e2e.json`.
4. Activate Plugin Check, `pcp-e2e-fixture` and the existing `pcp-addon`; deactivate `inactive-fixture`. Ensure the disposable site's `home` and `siteurl` match the browser origin (e.g. `http://localhost:9430`).
5. Set `PCP_WP_URL`, `PCP_WP_USER` and `PCP_WP_PASSWORD` to the disposable site's administrator credentials. Run `npm test --prefix tests/e2e`. The default `tests/e2e/e2e-results.json` report contains only structured test evidence, not cookie or nonce values. An optional `PCP_E2E_LOG` can set the output path. All seven scenarios run on every invocation; partial case filtering is not supported.
6. Stop the environment using `npm run wp-env -- stop --config=.wp-env.e2e.json`. Use `destroy` instead of `stop` if you want to discard the disposable database.

The suite restricts browser requests and AJAX calls to the configured loopback origin. It does not mock check results, change authentication, or install a third-party plugin. A nonzero exit indicates failed verification. Test fixtures contain deliberate findings and must not be installed on production sites.
