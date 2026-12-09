<!--suppress MarkdownUnresolvedLinkLabel -->
# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

- `[Unreleased]` for upcoming features.
- `Added` for new features.
- `Changed` for changes in existing functionality.
- `Deprecated` for soon-to-be removed features.
- `Removed` for now removed features.
- `Fixed` for any bug fixes.
- `Security` in case of vulnerabilities

## [1.2.0] - 2026.12.08

### Added

- Added `getTableName` method.
- Added PHPUnit tests and PHPStan static analysis, run via GitHub Actions on pull requests to `master`.
- Added indexes `idx_log_channel`, `idx_log_level` and `idx_log_created_at` on the `channel`, `level` 
  and `created_at` columns for tables created by the `up` method.

### Changed

- Updated minimum required PHP version to `8.1`, as required by `monolog/monolog` v3.
- Tested up to PHP v8.5.
- Removed `bayfrontmedia/php-array-helpers` dependency.
- Prepared `INSERT` statement is now reused for each record.
- Tables created by the `up` method use `SMALLINT UNSIGNED` for the `level` column and `MEDIUMTEXT` 
  for the `message` column.

### Fixed

- Fixed exceptions in `context` and `extra` being stored as empty JSON objects.
  Exceptions, including those nested in arrays, are now stored with their class, message, code, file and trace
  using Monolog's `NormalizerFormatter`. All other values are stored as before.
- Fixed invalid UTF-8 in `context` and `extra` being stored as invalid JSON.
- Fixed fatal error when `PDO::prepare` returns `false` (when not using `PDO::ERRMODE_EXCEPTION`).

### Security

- Table name is now quoted as an identifier for MySQL and SQLite connections to prevent SQL injection.
  Table names which are already fully quoted are used as-is, and table names for all other drivers are unchanged.

## [1.1.0] - 2024.12.24

### Changed

- Updated column names in `PDOHandler`.

## [1.0.1] - 2024.12.23

### Added

- Tested up to PHP v8.4.
- Updated GitHub issue templates.

## [1.0.0] - 2023.08.18

### Added

- Initial release.