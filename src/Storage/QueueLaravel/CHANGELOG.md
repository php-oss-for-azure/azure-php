# Changelog

## Unreleased

No user-facing changes since `1.1.0`.

## 1.1.0

### Added

- Added the `max_retry_attempts` connection option to limit or disable automatic retries of requests to Azure Storage.

### Changed

- With the matching `azure-oss/storage-common` release, retryable requests are retried up to 5 times instead of 10, with shorter delays. A request that keeps failing now gives up after about 25 seconds of waiting instead of about 83.

## 1.0.4

### Fixed

- Fixed the README logo so it renders on Packagist.

## 1.0.3

### Changed

- Queue size metric signatures remain compatible with Laravel 10 through 13 when dependencies are resolved on PHP 8.2.

## 1.0.2

### Added

- Support for Laravel 13's queue size metrics contract.
