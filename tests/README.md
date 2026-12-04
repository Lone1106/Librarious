# Tests

Unit tests for the parts of Librarious that need no database (ISBN, IBAN and encryption, readable addresses,
alphabetical order, accent colours, CSV): `tests/unit/`. They use CodeIgniter's test tools and PHPUnit.

```bash
ddev exec vendor/bin/phpunit        # or, with PHP installed locally: composer test
```

Reports go to `build/` (ignored by git). See the CodeIgniter user guide, "Testing", for writing more tests.
