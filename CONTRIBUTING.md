# Contributing

Thank you for considering contributing to this project! Every contribution is welcome and helps improve the quality of the project. To ensure a smooth process and maintain high code quality, please follow the steps below.

Please note that this project adheres to the [TYPO3 Code of Conduct](https://typo3.org/community/values/code-of-conduct). By participating, you are expected to uphold this code.

## Requirements

- [DDEV](https://ddev.readthedocs.io/en/stable/)

## Preparation

```bash
# Clone repository
git clone https://github.com/konradmichalik/typo3-file-sync.git
cd typo3-file-sync

# Start the project with DDEV
ddev start

# Install dependencies
ddev composer install
```

## Run linters

```bash
# All linters
ddev cgl lint

# Specific linters
ddev cgl lint:composer
ddev cgl lint:editorconfig
ddev cgl lint:language
ddev cgl lint:php

# Fix all CGL issues
ddev cgl fix

# Fix specific CGL issues
ddev cgl fix:composer
ddev cgl fix:editorconfig
ddev cgl fix:php
```

## Run static code analysis

```bash
# All static code analyzers
ddev cgl sca

# Specific static code analyzers
ddev cgl sca:php

# Composer dependency analysis
ddev cgl analyze
```

## Run migrations

```bash
# Rector, dry run first
ddev cgl migration:rector -- --dry-run
ddev cgl migration
```

## Run tests

```bash
# All tests (Unit + Functional)
ddev composer test

# Only unit tests
ddev composer test:unit

# Only functional tests (typo3/testing-framework, SQLite unless typo3DatabaseDriver is set)
ddev composer test:functional

# All tests with combined code coverage (pcov, merged via phpcov into .Build/coverage/)
ddev composer test:coverage
```

## TYPO3 Setup

For testing the extension, you need to set up the TYPO3 instances.

```bash
# Install all TYPO3 versions, which are supported by the extension
ddev install all

# Or install specific TYPO3 versions
ddev install 13

# Open the overview page
ddev launch

# Run TYPO3 specific commands
ddev 13 typo3 cache:flush
ddev 13 composer install
ddev all typo3 database:updateschema
```

## Workflow

1. Fork the repository and create a feature branch from `main`.
2. Make your changes and ensure all linters and tests pass.
3. Use descriptive commit messages following the conventional commits format: `<type>: <description>` (e.g. `feat: add S3 resource handler`, `fix: handle missing file metadata`).

## Submit a pull request

After completing your work, **open a pull request** and provide a description of your changes. Ideally, your PR should reference an issue that explains the problem you are addressing.

All mentioned code quality tools will run automatically on every pull request. For more details, see the relevant [workflows][1].

[1]: .github/workflows
