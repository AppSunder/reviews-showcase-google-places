# Testing

Everything runs through `scripts/ci`, on your machine as on GitHub. A pull request is merged when every check is green.

| Command | What it checks | Needs |
| --- | --- | --- |
| `scripts/ci lint` | Every PHP file parses | PHP 7.2 or later |
| `scripts/ci test` | Unit tests (`tests/run.php`) and the markup visitors get (`tests/golden.php`) | PHP |
| `scripts/ci coverage` | How much of `includes/` those two run | PHP with pcov |
| `scripts/ci analyse` | Coding mistakes: PHPCS, PHPStan, ESLint (`tests/lint`). Exceptions only go down | PHP 8.3, Composer, Node 22 |
| `scripts/ci build` | `assets/dist` is what `assets/src` builds | Node 22 |
| `scripts/ci dist` | The set of files a release holds | rsync |
| `scripts/ci tools` | Publishing to wordpress.org, against a throwaway repository, and the nightly check of Google's answers | Python 3, Subversion, rsync |
| `scripts/ci integration` | The plugin in a real WordPress, then who may call what, hostile data and injection (`tests/security`) | Docker, Python 3 |
| `scripts/ci migration` | From the original plugin and back, `MIGRATE_FROM=7.2` or `7.3.3` | Docker, Node, Python 3, the full git history |
| `scripts/ci multisite` | A network of sites: activation, a site added later, separate data, deletion | Docker |
| `scripts/ci compat` | Firefox, WebKit, and the latest of the themes, builders and optimisation plugins our sites use. Weekly, not per change: a release of theirs must not block ours | Docker, Node |
| `scripts/ci upgrade` | From an earlier release, `UPGRADE_FROM=1.3.0` | Docker, curl, unzip |
| `scripts/ci e2e` | Widgets and admin pages in Chromium (`tests/e2e`) | Docker, Node |

Every command that starts a WordPress also needs rsync. `WP_IMAGE` and `CLI_IMAGE` choose the WordPress and PHP version, for example `WP_IMAGE=6.0-php7.4-apache CLI_IMAGE=cli-php7.4 scripts/ci integration`. The test site is http://localhost:8080 with user `admin` and password `test`. Screenshots of failures land in `out/e2e`.

`scripts/smoke-live https://example.com/` looks at a real site without changing it. Run it before and after an install.

`scripts/google-canary` asks Google for one real place and checks that the answer still holds everything the plugin reads. It needs a key, so it runs on a schedule outside this repository, not here.

## Where a new test goes

- Logic that needs no database: `tests/run.php`.
- Database, options, cron, uploads or a filter of WordPress: `tests/integration/run.php`.
- A click, a layout or a script: `tests/e2e/ports.mjs`, with its data in `ports.php`.
- A new AJAX or admin-post handler: add it to `endpoints()` in `tests/security/run.py`. The run fails until it is there.
- A change to stored data: also `tests/upgrade/run.php`.

## Rules

- Every bug fix comes with a test that failed before the fix. Check that it did.
- A test that expects nothing to happen also shows that its setup can make it happen, or it proves nothing.
- Google is never called. `tests/env/fake-google.php` answers with the files in `tests/fixtures/google` and refuses every other address. `rsgp_test_google` picks the answer.
- Fixtures are made up. No review, name, place or key of a real business goes into this repository, which is public.
- `php tests/golden.php --write` rewrites the expected markup. Use it only for a change meant to alter the markup, and read the diff.
- In `tests/coverage.json`, `percent` only goes up and `unloaded` only goes down.
- A test that fails now and then is fixed or removed within a week. It is not run again until it passes.
- After a release, add its version and checksum as RELEASING.md says, so upgrades from it are tested.
