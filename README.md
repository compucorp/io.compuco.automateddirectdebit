# "Automated Direct Debit" CiviCRM Extension

Lets recurring contributions switch to a direct debit payment scheme (BACS, SEPA, PAD) and automates payment collection through external payment processors such as GoCardless.

## Requirements

- CiviCRM 5.51 or later, using Compucorp's patched builds: https://github.com/compucorp/civicrm-core/releases
- [Membership Extras](https://github.com/compucorp/uk.co.compucorp.membershipextras) (`uk.co.compucorp.membershipextras`)

## Unpaid instalments on old plans

When a plan is renewed or replaced, its **Is Active** is set to No. The setting **Take payments on plans that are not the latest in their series** (Payment Plan Settings page) decides whether the collection job still takes what is unpaid on it. It is off on existing sites and on for new installs.

There is no limit on how old an instalment can be. Check what would be taken:

- **on an existing site, before the setting is switched on**;
- **on a new install, after plans are imported and before the first run of "External Direct Debit Payment Collection"**. The importer stores Is Active = No when `payment_plan_is_active` is left blank, so an imported plan can count as an old plan even if it was never replaced.

To check:

1. Run [docs/instalments-on-old-plans.sql](docs/instalments-on-old-plans.sql) on the site's CiviCRM database (MySQL 8). It only reads, and lists every instalment that would be taken: when, how much, and whether another plan already covers the same period.
2. Agree each row with the client: collect it, cancel it, or contact the member first.
3. For an instalment that should not be collected, do what the `if_not_collecting` column says. Where it says to cancel the instalment only, do not cancel the plan: the newer plan uses the same mandate, and cancelling the old plan cancels that mandate too.
4. Run the query again. When only agreed instalments are left, switch the setting on, or start the job on a new install.

The list covers old plans only. Unpaid instalments on the latest plans are taken whatever the setting is, so check those as well after an import.

## Tests

CI (`.github/workflows/tests.yml`) runs the PHPUnit tests on CiviCRM 6.4.1 with Compucorp's 6.4.1 patches, PHP 8.3 (`compucorp/php-fpm.civicrm:8.3`), MySQL 8.0 and PHPUnit 9.

### Running the tests

The tests are headless: they need a buildkit site with this extension and Membership Extras installed, and a separate test database set as `TEST_DB_DSN` in `civicrm.settings.php`, as the CI workflow does. Then, from the extension directory:

```bash
phpunit9
```

Run a single file or test with `phpunit9 tests/phpunit/CRM/Api4/AutoDirectDebitPaymentPlanTest.php` or `phpunit9 --filter testMethodName`.
