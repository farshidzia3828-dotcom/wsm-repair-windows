param(
  [Parameter(Mandatory=$true)][string]$Installer,
  [Parameter(Mandatory=$true)][string]$Evidence,
  [Parameter(Mandatory=$true)][string]$Location,
  [Parameter(Mandatory=$true)][string]$Windows10Image,
  [Parameter(Mandatory=$true)][string]$Windows11Image
)
$ErrorActionPreference='Stop'
if (-not (Test-Path $Installer -PathType Leaf)) { throw "Installer missing: $Installer" }
if (-not (Get-Command az -ErrorAction SilentlyContinue)) { throw 'Azure CLI is unavailable' }
$account = az account show --output json | ConvertFrom-Json
if (-not $account.id) { throw 'Azure OIDC login is unavailable' }
$nameSeed="$env:GITHUB_REPOSITORY|$env:GITHUB_RUN_ID|$env:GITHUB_RUN_ATTEMPT"
if ($nameSeed -eq '||') { $nameSeed="local|$([DateTimeOffset]::UtcNow.ToUnixTimeMilliseconds())|$PID" }
$nameHasher=[Security.Cryptography.SHA256]::Create();try{$nameHash=([BitConverter]::ToString($nameHasher.ComputeHash([Text.Encoding]::UTF8.GetBytes($nameSeed)))-replace '-','').ToLowerInvariant()}finally{$nameHasher.Dispose()}
$suffix=$nameHash.Substring(0,16);$rg="wsm-release-$($suffix.Substring(0,12))";$storage="wsmgate$suffix"
if($storage.Length -lt 3 -or $storage.Length -gt 24 -or $storage -notmatch '^[a-z0-9]+$'){throw 'Derived Azure storage account name is invalid'}
$container='gate6';$outDir=Join-Path $Evidence 'clean-vm';New-Item -ItemType Directory -Force $outDir|Out-Null
$collector=Join-Path $PSScriptRoot 'collect-clean-vm-evidence.ps1';if(-not(Test-Path $collector)){throw 'Clean VM collector is missing'}
$provision=[ordered]@{passed=$false;location=$Location;resource_group=$rg;storage_public_access=$false;cleanup_verified=$false;vms=@()};$collectionComplete=$false
$collector64=[Convert]::ToBase64String([IO.File]::ReadAllBytes($collector));$installerName='wsm-setup.exe'
function AzJson([string[]]$Args){$raw=& az @Args --only-show-errors --output json;if($LASTEXITCODE-ne 0){throw "az failed: $($Args -join ' ')"};if($raw){return $raw|ConvertFrom-Json}}
try {
  AzJson @('group','create','--name',$rg,'--location',$Location)|Out-Null
  AzJson @('storage','account','create','--name',$storage,'--resource-group',$rg,'--location',$Location,'--sku','Standard_LRS','--kind','StorageV2','--allow-blob-public-access','false','--min-tls-version','TLS1_2')|Out-Null
  $key=(AzJson @('storage','account','keys','list','--account-name',$storage,'--resource-group',$rg))[0].value
  & az storage container create --name $container --account-name $storage --account-key $key --only-show-errors --output none;if($LASTEXITCODE-ne 0){throw 'Container creation failed'}
  & az storage blob upload --container-name $container --name $installerName --file $Installer --account-name $storage --account-key $key --overwrite true --only-show-errors --output none;if($LASTEXITCODE-ne 0){throw 'Installer upload failed'}
  $expiry=(Get-Date).ToUniversalTime().AddHours(4).ToString('yyyy-MM-ddTHH:mmZ')
  $installerSas=& az storage blob generate-sas --account-name $storage --account-key $key --container-name $container --name $installerName --permissions r --expiry $expiry --https-only --output tsv
  $installerUrl="https://$storage.blob.core.windows.net/$container/$installerName`?$installerSas"
  $passwordBytes=New-Object byte[] 32;[Security.Cryptography.RandomNumberGenerator]::Fill($passwordBytes);$password=[Convert]::ToBase64String($passwordBytes)+'aA1!'
  $targets=@(@{Name='wsm-win10';OS='Windows 10';Image=$Windows10Image;Blob='windows-10.json'},@{Name='wsm-win11';OS='Windows 11';Image=$Windows11Image;Blob='windows-11.json'})
  foreach($t in $targets){
    AzJson @('vm','create','--resource-group',$rg,'--name',$t.Name,'--location',$Location,'--image',$t.Image,'--size','Standard_D4s_v5','--admin-username','gateadmin','--admin-password',$password,'--public-ip-address','','--nsg','','--security-type','TrustedLaunch')|Out-Null
    $vm=AzJson @('vm','show','--resource-group',$rg,'--name',$t.Name);$publicIp=& az vm list-ip-addresses --resource-group $rg --name $t.Name --query '[0].virtualMachine.network.publicIpAddresses[].ipAddress' --output tsv --only-show-errors
    if($LASTEXITCODE-ne 0 -or $publicIp){throw "VM network identity check failed for $($t.OS)"}
    $idHasher=[Security.Cryptography.SHA256]::Create();try{$idHash=([BitConverter]::ToString($idHasher.ComputeHash([Text.Encoding]::UTF8.GetBytes([string]$vm.id)))-replace '-','').ToLowerInvariant()}finally{$idHasher.Dispose()}
    $trusted=[string]$vm.securityProfile.securityType -eq 'TrustedLaunch';if(-not $trusted -or $vm.provisioningState -ne 'Succeeded'){throw "VM provisioning identity check failed for $($t.OS)"}
    $provision.vms+=@([ordered]@{os=$t.OS;image_urn=$t.Image;resource_id_sha256=$idHash;provisioning_state=[string]$vm.provisioningState;trusted_launch=$trusted;no_public_ip=$true})
    $reportSas=& az storage blob generate-sas --account-name $storage --account-key $key --container-name $container --name $t.Blob --permissions cw --expiry $expiry --https-only --output tsv
    $reportUrl="https://$storage.blob.core.windows.net/$container/$($t.Blob)`?$reportSas"
    $remote=@"
`$ErrorActionPreference='Stop'
`$collector=[Text.Encoding]::UTF8.GetString([Convert]::FromBase64String('$collector64'))
Set-Content C:\collector.ps1 `$collector -Encoding utf8
Invoke-WebRequest '$installerUrl' -OutFile C:\wsm-setup.exe
& powershell -NoProfile -ExecutionPolicy Bypass -File C:\collector.ps1 -Installer C:\wsm-setup.exe -ExpectedOS '$($t.OS)' -Output C:\gate6.json -CleanVM
`$collectorExit=`$LASTEXITCODE
Invoke-WebRequest '$reportUrl' -Method Put -Headers @{'x-ms-blob-type'='BlockBlob'} -InFile C:\gate6.json -ContentType 'application/json'
if(`$collectorExit-ne 0){exit `$collectorExit}
"@
    $encoded=[Convert]::ToBase64String([Text.Encoding]::Unicode.GetBytes($remote))
    $command="powershell -NoProfile -ExecutionPolicy Bypass -EncodedCommand $encoded"
    & az vm run-command invoke --resource-group $rg --name $t.Name --command-id RunPowerShellScript --scripts $command --only-show-errors --output none
    if($LASTEXITCODE-ne 0){throw "Clean VM collector failed on $($t.OS)"}
    & az storage blob download --container-name $container --name $t.Blob --file (Join-Path $outDir $t.Blob) --account-name $storage --account-key $key --overwrite true --only-show-errors --output none
    if($LASTEXITCODE-ne 0){throw "Evidence download failed for $($t.OS)"}
  }
  $collectionComplete=$true
} finally {
  $password=$null;if($passwordBytes){[Array]::Clear($passwordBytes,0,$passwordBytes.Length)}
  $key=$null;$installerSas=$null;$installerUrl=$null;$reportSas=$null;$reportUrl=$null
  $cleanupError=$null
  if((az group exists --name $rg --output tsv 2>$null) -eq 'true'){
    & az group delete --name $rg --yes --only-show-errors
    if($LASTEXITCODE-ne 0){$cleanupError="Azure cleanup failed for resource group $rg"}
  }
  if(-not $cleanupError -and (az group exists --name $rg --output tsv 2>$null) -eq 'false'){$provision.cleanup_verified=$true}else{if(-not $cleanupError){$cleanupError="Azure resource group still exists after cleanup: $rg"}}
  $provision.passed=[bool]($collectionComplete -and $provision.cleanup_verified -and $provision.vms.Count -eq 2)
  $provision|ConvertTo-Json -Depth 8|Set-Content (Join-Path $Evidence 'azure-vm-provisioning.json') -Encoding utf8
  if($cleanupError){throw $cleanupError}
}
