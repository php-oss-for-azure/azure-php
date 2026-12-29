# Changelog

## Unreleased

### Added

- Added user delegation SAS support for clients that authenticate with Microsoft Entra ID: `ShareServiceClient::getUserDelegationKey()` and `getUserDelegationKeyAsync()` take `ShareGetUserDelegationKeyOptions` and return a `UserDelegationKey`, and `ShareClient::generateUserDelegationSasUri()`, `ShareFileClient::generateUserDelegationSasUri()` and `ShareSasBuilder::buildWithUserDelegationKey()` sign a SAS with it. A user delegation SAS requires service version `2025-07-05` or later.
- Added `ShareSasBuilder::setDelegatedUserObjectId()` for user delegation SAS.
- Added `ShareStorageException` for error responses of the service.

### Changed

- Requires `azure-oss/storage-common` `^2.3`.
- `ShareSasBuilder` now throws `UnableToGenerateSasException` when a signed value contains a line break.

## 0.2.1

### Fixed

- Fixed the README logo so it renders on Packagist.

## 0.2.0

### Changed

- Added support for Guzzle 8 while retaining Guzzle 7 support.

## 0.1.1

### Changed

- File share SAS generation now uses the shared storage-common date helper for SAS timestamp formatting.

## 0.1.0

### Added

- Added `ShareServiceClient`, `ShareClient`, `ShareDirectoryClient`, and `ShareFileClient` for minimal Azure Files client navigation and SAS generation.
- Added `ShareSasBuilder` plus share and file SAS permission value objects, including path-based signing for directory clients.
- Added Azure Files SAS tests covering connection-string parsing, permission ordering, builder output, and live file/share SAS reads when Azure test infrastructure is available.
