# Test report V0.5.0

Four Magento Open Source instances, Luma theme, Redis sessions, two Store Views (en_US, fr_FR), 23 December 2026. Code tested: the content of `git archive` on the commit that sets the version to 0.5.0. Only documentation changed afterwards.

| Check | 2.4.6, PHP 8.2 | 2.4.7, PHP 8.3 | 2.4.8, PHP 8.4 | 2.4.9, PHP 8.5 |
|---|---|---|---|---|
| Update by the documented procedure: `setup:upgrade`, `setup:di:compile`, `setup:db:status` | PASS, from 0.4.0 | PASS, from 0.4.0 | PASS, from a development version of 0.5.0 | PASS, from 0.4.0 |
| Restricted role and override created in 0.4.0, read again after `setup:upgrade`: "Del001 menu" granted once, other permissions and override identical | PASS | PASS | not repeated | PASS, Core already installed by Composer |
| Services: comparison, index, override, preferences | PASS | PASS | PASS | PASS |
| Admin HTTP: 2FA, Del001 menu, permissions, `form_key`, tokens, role saved in 0.4.0 | PASS | PASS | PASS | PASS |
| Alert on overrides that no longer apply, services | PASS | PASS | PASS | PASS |
| Chromium, `default` mode, `en_US` and `fr_FR` accounts: list, override saved then removed, tabs, comparison, alert | PASS | PASS | PASS | PASS |
| `deploy:mode:set production`, deployed files identical to the package, then the same Chromium run | PASS | PASS | PASS | PASS |
| In production mode: 0.4.0 code put back, then update to 0.5.0 with `setup:static-content:deploy`, then the same Chromium run | not tested | not tested | not tested | PASS |

In the repository: `node --test ui/tests/*.mjs` PASS, 54/54; `php qa/regressions_v040.php` and `php qa/snapshots_v040.php` PASS; two builds of the interface with identical bytes.

**Alert**: 28 overrides that no longer apply (another theme, another language, a deleted Store View) are all listed, over two pages. An active override and an Admin panel override in another language are not. After the language of the Store View is changed, the override that was active joins the list and the one saved for the new language leaves it; the reverse when the language is restored.

**First attempts that failed, then passed when repeated**: in `default` mode, the first sign-in or the first page timed out on each instance, probably because Magento was still generating its static files, and once on 2.4.8 the 2FA page of Magento returned an error; on 2.4.7 in production mode, two pages were cut by a network change on the test machine. None came back once the files were there.

## Known limits

- An override written in PHP for an exception theme (User-Agent rule, scheduled design) is reported as not applied although it is used.
- The other limits of 0.4.0 still apply: [0.4.0 test report](../v040/TEST_REPORT.md#known-limits).

## Not repeated for 0.5.0

Orders, emails, real cron run, Varnish, import and export files, JS dictionary in the store, volumes: tested in 0.4.0, their code has not changed. Never tested: see [0.4.0](../v040/TEST_REPORT.md#not-tested), except the production mode and the translated interface on 2.4.7, now covered above.
