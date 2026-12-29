# Changelog

## Unreleased

No user-facing changes since `2.3.0`.

## 2.3.0

### Added

- Added the `max_retry_attempts` disk option to limit or disable automatic retries.
- `temporaryUrl()` and `temporaryUploadUrl()` now work with Microsoft Entra ID credentials by signing a user delegation SAS, valid for at most 7 days less 5 minutes, and `providesTemporaryUrls()` returns `true` for them.

### Changed

- Requires `azure-oss/storage-blob-flysystem` `^2.3`.
- With the matching `azure-oss/storage-common` release, retryable requests are retried up to 5 times instead of 10, with shorter delays. A request that keeps failing now gives up after about 25 seconds of waiting instead of about 83.

## 2.2.1

### Fixed

- Fixed the README logo so it renders on Packagist.

## 2.2.0

### Changed

- The package now requires `azure-oss/storage-blob-flysystem:^2.2`.

## 2.1.0

Changes since `2.0.0`.

### Added

- Added ETag- and lease-aware `put()` operations through the `conditions` option.
- Added support for Laravel's `url` disk option when generating public blob URLs through a custom domain or Azure Front Door.
- Added support for Laravel's `temporary_url` disk option for serving signed download and upload URLs through a custom origin while preserving the Blob path and SAS query string.
