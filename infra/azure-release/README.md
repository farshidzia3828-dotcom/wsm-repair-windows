# Azure Windows release environment

This workspace is configured for secretless GitHub-to-Azure authentication with OIDC and Azure Artifact Signing (formerly Trusted Signing).

## Required GitHub repository secrets

- `AZURE_CLIENT_ID`
- `AZURE_TENANT_ID`
- `AZURE_SUBSCRIPTION_ID`
- `AZURE_ARTIFACT_SIGNING_ENDPOINT` (the exact account URI, for example `https://eus.codesigning.azure.net/`)
- `AZURE_ARTIFACT_SIGNING_ACCOUNT`
- `AZURE_ARTIFACT_SIGNING_PROFILE`
- `AZURE_RELEASE_LOCATION`
- `AZURE_WINDOWS10_IMAGE_URN` (a licensed, Gen2/Trusted Launch-capable Windows 10 client image available to the subscription)
- `AZURE_WINDOWS11_IMAGE_URN` (a licensed, Gen2/Trusted Launch-capable Windows 11 client image available to the subscription)

Both image URNs must use publisher `MicrosoftWindowsDesktop`, the matching `Windows-10`/`Windows-11` offer, a Gen2 (`g2`) SKU, and an exact numeric Marketplace version. `latest` is rejected so the two clean-VM baselines are reproducible and auditable.

No PFX, private key, or certificate password is stored in the repository or workflow.

## Required Azure configuration

1. Register the `Microsoft.CodeSigning` resource provider.
2. Create an Artifact Signing account and complete organization identity validation.
3. Create a Public Trust certificate profile.
4. Assign the GitHub OIDC application the **Artifact Signing Certificate Profile Signer** role at the signing account/profile scope.
5. Add a federated credential restricted to this repository and release environment/branch.
6. Permit GitHub Actions `id-token: write`; keep repository contents read-only.

## Current automated guarantees

- `azure/login@v3` uses OIDC; no long-lived Azure client secret is required.
- `azure/artifact-signing-action@v2` signs the release executable first and NSIS/MSI installers second.
- SHA-256 file digests and Microsoft's RFC3161 timestamp endpoint are mandatory.
- Gate 5 verifies Authenticode status, timestamp presence, and one signer thumbprint across executable and installers.
- Gate 7 requires `provider=Azure Artifact Signing` and binds its thumbprint to all Gate 5 artifacts.

## Automated clean VM infrastructure

`qa-system/run_azure_clean_vm_gate.ps1` now creates a run-scoped resource group, private/no-public-IP Windows 10 and Windows 11 VMs, a temporary TLS-only storage account, and short-lived blob SAS URLs. It uploads the exact signed NSIS installer, executes the existing collector through Azure VM Run Command, downloads both reports, and deletes the resource group in `finally`.

Two independent clean client images are required:

- Windows 10, build 10240 through 21999
- Windows 11, build 22000 or newer

The workflow supplies the exact Gate 5 NSIS bytes, runs `qa-system/collect-clean-vm-evidence.ps1`, and returns reports to `parity-evidence/clean-vm/windows-10.json` and `windows-11.json`. Gate 6 independently verifies both report hashes, OS build ranges, machine-ID independence, Authenticode, install/launch/core smoke/uninstall/residue controls, and exact installer SHA-256 equality with Gate 5.

The OIDC identity needs least-privilege rights to create/delete a temporary resource group, VM/network/storage resources, invoke VM Run Command, and read storage account keys. Marketplace terms and Windows client licensing must already be valid for both selected URNs. Without those external Azure entitlements the workflow intentionally writes `BLOCKED-6.md`.

## Official references

- Azure Artifact Signing GitHub Action: https://github.com/azure/trusted-signing-action
- Azure Login Action: https://github.com/Azure/login
- GitHub OIDC with Azure: https://docs.github.com/actions/deployment/security-hardening-your-deployments/configuring-openid-connect-in-azure
- Azure Marketplace image discovery: https://learn.microsoft.com/azure/virtual-machines/windows/cli-ps-findimage
