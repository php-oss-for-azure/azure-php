# Test Setup Guide

This guide explains how to set up an Azure account for the live tests of this repository, both for the `Live Azure Tests` GitHub Actions workflow and for running them locally.

The workflow needs three Microsoft Entra app registrations:

| App registration | Used for | Signs in with |
|---|---|---|
| Deployment identity | Creating and deleting the storage accounts of each run | GitHub's OIDC token (no secret) |
| Test identity | The credentials the tests themselves use, with access to blob data | Client secret and GitHub's OIDC token |
| Certificate identity | The certificate credential tests; has no access to anything | The certificate fixtures in `tests/fixtures` |

The steps below use the Azure CLI. You need to be `Owner` of the subscription (to assign roles) and able to create app registrations in the tenant.

```bash
az login
az account set --subscription "<subscription-id>"

SUBSCRIPTION_ID="$(az account show --query id -o tsv)"
TENANT_ID="$(az account show --query tenantId -o tsv)"
REPOSITORY="php-oss-for-azure/azure-php"
ENVIRONMENT="azure-testing"
```

Use a subscription that holds nothing else. The deployment identity and the test identity get roles on the whole subscription, because every run creates its storage accounts in a new resource group.

### 1. Register the storage resource provider

A new subscription has no resource providers registered.

```bash
az provider register --namespace Microsoft.Storage --wait
```

### 2. Create the deployment identity

This identity deploys `infra/main.bicep` at the start of a run and deletes the resource group at the end. It needs `Contributor` on the subscription: the deployment is subscription-scoped because `main.bicep` creates the resource group, and it reads the storage account keys.

```bash
INFRA_CLIENT_ID="$(az ad app create --display-name "azure-php-live-tests-deploy" --query appId -o tsv)"
INFRA_OBJECT_ID="$(az ad sp create --id "${INFRA_CLIENT_ID}" --query id -o tsv)"

az ad app federated-credential create --id "${INFRA_CLIENT_ID}" --parameters "{
  \"name\": \"github-${ENVIRONMENT}\",
  \"issuer\": \"https://token.actions.githubusercontent.com\",
  \"subject\": \"repo:${REPOSITORY}:environment:${ENVIRONMENT}\",
  \"audiences\": [\"api://AzureADTokenExchange\"]
}"

az role assignment create \
  --assignee-object-id "${INFRA_OBJECT_ID}" \
  --assignee-principal-type ServicePrincipal \
  --role "Contributor" \
  --scope "/subscriptions/${SUBSCRIPTION_ID}"
```

### 3. Create the test identity

The tests sign in as this identity with a client secret and with GitHub's OIDC token (workload identity).

```bash
IDENTITY_CLIENT_ID="$(az ad app create --display-name "azure-php-live-tests" --query appId -o tsv)"
IDENTITY_OBJECT_ID="$(az ad sp create --id "${IDENTITY_CLIENT_ID}" --query id -o tsv)"

az ad app federated-credential create --id "${IDENTITY_CLIENT_ID}" --parameters "{
  \"name\": \"github-${ENVIRONMENT}\",
  \"issuer\": \"https://token.actions.githubusercontent.com\",
  \"subject\": \"repo:${REPOSITORY}:environment:${ENVIRONMENT}\",
  \"audiences\": [\"api://AzureADTokenExchange\"]
}"
```

Create the client secret. It is printed once.

```bash
az ad app credential reset --id "${IDENTITY_CLIENT_ID}" --append \
  --display-name "github-live-tests" --years 1 --query password -o tsv
```

The identity tests only request a token for `https://graph.microsoft.com/.default`. The app registration needs no Microsoft Graph permission for that.

### 4. Give the test identity access to blob data

The storage tests that authenticate with Microsoft Entra ID read and write blobs as the test identity, and request user delegation keys. That needs the `Storage Blob Data Contributor` role:

```bash
az role assignment create \
  --assignee-object-id "${IDENTITY_OBJECT_ID}" \
  --assignee-principal-type ServicePrincipal \
  --role "Storage Blob Data Contributor" \
  --scope "/subscriptions/${SUBSCRIPTION_ID}"
```

| Role | Allows | Tests that need it |
|---|---|---|
| `Storage Blob Data Reader` | Reading blobs, requesting a user delegation key | Not enough on its own |
| `Storage Blob Data Contributor` | The above, plus writing and deleting blobs | Flysystem `copy()`, `move()` and `temporaryUrl()` with Entra ID; uploads through a user delegation SAS |

A user delegation SAS never grants more than the identity that requested the key may do itself. Without the contributor role those tests fail with `AuthorizationPermissionMismatch`.

The role is assigned on the subscription because the storage accounts are created per run. A role assignment can take a few minutes to take effect.

### 5. Create the certificate identity

The certificate credential tests sign in with the certificate fixtures in `tests/fixtures`. The private keys of those fixtures are public in this repository, so anyone who knows the tenant ID and client ID can sign in as the app registration that trusts them. That is why they get an app registration of their own, separate from the test identity.

```bash
CERTIFICATE_CLIENT_ID="$(az ad app create --display-name "azure-php-live-tests-certificates" --query appId -o tsv)"
az ad sp create --id "${CERTIFICATE_CLIENT_ID}"

for name in pem-unencrypted pem-encrypted pfx-no-password pfx-password pem-chain-leaf; do
  az ad app credential reset --id "${CERTIFICATE_CLIENT_ID}" --append \
    --cert "@tests/fixtures/client-cert-${name}-public.crt"
done
```

The chain root and intermediate certificates do not need to be uploaded.

> **Warning:** never assign this app registration a role, an API permission or membership of a group, and never upload the certificate fixtures to another app registration. A token for it must stay worthless.

### 6. Configure GitHub

Create an environment named `azure-testing` with required reviewers, so that a run only reaches Azure after approval. Then add these environment secrets:

| Secret | Value |
|---|---|
| `AZURE_INFRA_CLIENT_ID` | Client ID of the deployment identity |
| `AZURE_INFRA_TENANT_ID` | Tenant ID |
| `AZURE_INFRA_SUBSCRIPTION_ID` | Subscription ID |
| `AZURE_IDENTITY_CLIENT_ID` | Client ID of the test identity |
| `AZURE_IDENTITY_TENANT_ID` | Tenant ID |
| `AZURE_IDENTITY_SUBSCRIPTION_ID` | Subscription ID |
| `AZURE_IDENTITY_CLIENT_SECRET` | Client secret of the test identity |
| `AZURE_IDENTITY_CERTIFICATE_CLIENT_ID` | Client ID of the certificate identity |

```bash
gh secret set AZURE_INFRA_CLIENT_ID --repo "${REPOSITORY}" --env "${ENVIRONMENT}" --body "${INFRA_CLIENT_ID}"
```

Every approved run creates five storage accounts and a file share, and deletes them when it finishes.

### 7. Run the tests locally

Deploy the templates yourself:

```bash
az deployment sub create \
  --name "php-oss-for-azure-storage-tests" \
  --location eastus \
  --template-file infra/main.bicep \
  --parameters resourceGroupName="rg-php-oss-for-azure-storage-test"
```

Set these environment variables from the deployment outputs:

- `AZURE_STORAGE_CONNECTION_STRING`
- `AZURE_STORAGE_CONNECTION_STRING_PUBLIC`
- `AZURE_STORAGE_CONNECTION_STRING_SOFT_DELETES`
- `AZURE_STORAGE_CONNECTION_STRING_VERSIONS`
- `AZURE_STORAGE_CONNECTION_STRING_SOFT_DELETES_VERSIONS`

And these for the test identity:

- `AZURE_TENANT_ID`
- `AZURE_CLIENT_ID`
- `AZURE_CLIENT_SECRET`

And this one for the certificate identity:

- `AZURE_CERTIFICATE_CLIENT_ID`

To run the mounted Azure File Share tests, mount the share and set `AZURE_STORAGE_FILE_SHARE_PATH` to the mount path. Those tests expect a local path, not the share name or a connection string. On Linux, with the `file_share_storage_account_name`, `file_share_storage_account_key` and `file_share_smb_path` deployment outputs:

```bash
sudo apt-get update
sudo apt-get install -y cifs-utils

sudo mkdir -p /etc/smbcredentials
cat <<EOF | sudo tee /etc/smbcredentials/<storage-account-name>.cred > /dev/null
username=<storage-account-name>
password=<storage-account-key>
EOF

sudo chmod 600 /etc/smbcredentials/<storage-account-name>.cred
sudo mkdir -p /mnt/azure-file-share

sudo mount -t cifs "<file_share_smb_path>" /mnt/azure-file-share \
  -o "credentials=/etc/smbcredentials/<storage-account-name>.cred,serverino,nosharesock,actimeo=30,mfsymlinks,dir_mode=0777,file_mode=0777,vers=3.1.1"

export AZURE_STORAGE_FILE_SHARE_PATH=/mnt/azure-file-share
```

Then run:

```bash
./vendor/bin/pest --testsuite core
```

Delete the resource group when you are done, so that the storage accounts stop costing money:

```bash
az group delete --name "rg-php-oss-for-azure-storage-test" --yes
```

## License

This project is released under the MIT License. See [LICENSE](../LICENSE) for details.
