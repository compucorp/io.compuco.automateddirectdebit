# "Automated Direct Debit" CiviCRM Extension

Lets recurring contributions switch to a direct debit payment scheme (BACS, SEPA, PAD) and automates payment collection through external payment processors such as GoCardless.

## Requirements

- CiviCRM 5.51 or later, using Compucorp's patched builds: https://github.com/compucorp/civicrm-core/releases
- [Membership Extras](https://github.com/compucorp/uk.co.compucorp.membershipextras) (`uk.co.compucorp.membershipextras`)

## Unpaid instalments on old plans

When a plan is renewed or replaced, its **Is Active** is set to No. The setting **Take payments on plans that are not the latest in their series** (Payment Plan Settings page) decides whether the collection job still takes what is unpaid on it. It is off on existing sites and on for new installs. There is no limit on how old an instalment can be.

Before switching it on for an existing site:

1. Agree with the client what to do with each unpaid instalment on their old plans: collect it, cancel it, or contact the member first.
2. Cancel the ones that should not be collected. If a newer plan uses the same mandate, cancel only the instalment, not the old plan, because cancelling the plan also cancels the mandate.
3. Switch the setting on.

On a new site with imported plans, do steps 1 and 2 after the import, and only then switch on the scheduled job "External Direct Debit Payment Collection". The job is off on a new install. Check the plan statuses too: every imported plan that has a mandate and is not Cancelled or Failed is collected.

Recurring donations that GoCardless collects itself, by subscription, are left out.

## Tests

CI (`.github/workflows/tests.yml`) runs the PHPUnit tests on CiviCRM 6.4.1 with Compucorp's 6.4.1 patches, PHP 8.3 (`compucorp/php-fpm.civicrm:8.3`), MySQL 8.0 and PHPUnit 9.

### Running the tests

The tests are headless: they need a buildkit site with this extension and Membership Extras installed, and a separate test database set as `TEST_DB_DSN` in `civicrm.settings.php`, as the CI workflow does. Then, from the extension directory:

```bash
phpunit9
```

Run a single file or test with `phpunit9 tests/phpunit/CRM/Api4/AutoDirectDebitPaymentPlanTest.php` or `phpunit9 --filter testMethodName`.
