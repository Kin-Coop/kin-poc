# Kin Bank Import (`kin_bank_import`)

Admin page where a user uploads a Co-operative Bank transaction CSV and gets a
cleaned copy back as a download. Cleaning rules: [SPEC.md](SPEC.md). Step 2
of the next steps is a button that runs the follow-up CiviCRM payment jobs.

- **Page:** `/admin/config/services/kin-bank-import`
  (Configuration » Web services » Clean Co-operative Bank CSV)
- **Permission:** `use kin bank import` (restricted)
- **No file storage:** the upload is read from PHP's temporary upload file
  and never saved as a managed file or file entity, or written anywhere. PHP
  deletes the temp file at the end of the request. The cleaned CSV is streamed
  back in the same response.

## Layout

| Path | What |
|---|---|
| `src/Cleaner/CoopBankCsvCleaner.php` | All cleaning logic. Plain PHP, no Drupal dependencies. |
| `src/Civicrm/PaymentJobRunner.php` | Runs the CiviCRM jobs in order and summarises the results. Plain PHP; the APIv3 call is passed in. |
| `src/Form/BankCsvCleanForm.php` | The upload form and download response, plus the next-step buttons. |
| `config/install/kin_bank_import.settings.yml` | Labels, links/actions and instructions for the three next-step buttons. |
| `tests/src/Unit/CoopBankCsvCleanerTest.php` | Unit tests for the cleaner. |
| `tests/src/Unit/PaymentJobRunnerTest.php` | Unit tests for the job order, parameters and messages. |
| `tests/fixtures/` | Sample export and expected output for each stage. |

## Tests

Inside the Drupal site (DDEV):

```bash
ddev exec vendor/bin/phpunit -c web/core web/modules/custom/kin_bank_import
```

Without Drupal (from this module directory):

```bash
composer install -d tests/standalone
tests/standalone/vendor/bin/phpunit -c phpunit.standalone.xml
```

## Next-step buttons

Edit `config/install/kin_bank_import.settings.yml` before first enabling the
module. Once the module is installed, change the active config instead, e.g.
`drush config:edit kin_bank_import.settings`. A `url` is an internal path
starting with `/` or an absolute `https://` URL. Entries with a bad URL are
hidden.

A step can have `action: run_payment_jobs` instead of a `url`. It is then a
button that, without needing a CSV upload:

1. runs `Job.recurringgenerate` (Offline Payments Recurring Contributions
   Generation, from `ca.civicrm.contributionrecur`), then
2. runs `KinpaymentsPayment.match_payments` with `include_unmatched=1` (from
   `kinpayments`),

and shows a Drupal status message for each, e.g. "Match Payments completed:
3 matched, 1 unmatched, …". If the first job fails, Match Payments is not run
and an error message says why. Results are also logged to the
`kin_bank_import` channel.

The jobs are called directly through APIv3 with the parameters above, not as
the scheduled jobs, so the parameters saved on the Scheduled Jobs page are not
used and the runs do not appear in the scheduled job log.

The recurring generation job has no working lock, so avoid pressing the button
while cron is running that job: overlapping runs could create duplicate
contributions.
