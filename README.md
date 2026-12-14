# "Automated Direct Debit" CiviCRM Extension

Lets recurring contributions switch to a direct debit payment scheme (BACS, SEPA, PAD) and automates payment collection through external payment processors such as GoCardless.

## Requirements

- CiviCRM 5.51 or later, using Compucorp's patched builds: https://github.com/compucorp/civicrm-core/releases
- [Membership Extras](https://github.com/compucorp/uk.co.compucorp.membershipextras) (`uk.co.compucorp.membershipextras`)

## Tests

CI (`.github/workflows/tests.yml`) runs the PHPUnit tests on CiviCRM 6.4.1 with Compucorp's 6.4.1 patches, PHP 8.3 (`compucorp/php-fpm.civicrm:8.3`), MySQL 8.0 and PHPUnit 9.

### Running the tests

The tests are headless: they need a buildkit site with this extension and Membership Extras installed, and a separate test database set as `TEST_DB_DSN` in `civicrm.settings.php`, as the CI workflow does. Then, from the extension directory:

```bash
phpunit9
```

Run a single file or test with `phpunit9 tests/phpunit/CRM/Api4/AutoDirectDebitPaymentPlanTest.php` or `phpunit9 --filter testMethodName`.
