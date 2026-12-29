---
sidebar_position: 1
title: Microsoft Entra ID
---

import EntraIdAuthorizePage from '@site/src/components/docs/authorize/EntraIdAuthorizePage';

<EntraIdAuthorizePage
  serviceName="Azure Blob Storage"
  clientClassName="BlobServiceClient"
  clientFqn="AzureOss\\Storage\\Blob\\BlobServiceClient"
  endpointSubdomain="blob"
  dataContributorRole="Storage Blob Data Contributor"
  dataReaderRole="Storage Blob Data Reader"
  notes={[
    "Token-based credentials cannot generate service or account SAS URLs (`canGenerateSasUri()` returns `false`). Generate a user delegation SAS with `getUserDelegationKey()` and `generateUserDelegationSasUri()` instead.",
    'Requesting a user delegation key needs a role with the `generateUserDelegationKey` action, such as Storage Blob Data Contributor or Storage Blob Delegator.',
  ]}
/>
