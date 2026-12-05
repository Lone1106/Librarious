# Tests

Unit tests for the parts of Librarious that need no database (ISBN, IBAN and encryption, readable addresses,
alphabetical order, accent colours, CSV, the error log): `tests/unit/`. Signing in – that it doesn't tell who has an
account, and that signing out ends a session everywhere – is tested against a database in memory, built by the
migrations: `tests/database/`. Nothing is sent (CodeIgniter's e-mail mock). They use CodeIgniter's test tools and PHPUnit.

```bash
ddev exec vendor/bin/phpunit        # or, with PHP installed locally: composer test
```

Reports go to `build/` (ignored by git). See the CodeIgniter user guide, "Testing", for writing more tests.
