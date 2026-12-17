<#
.SYNOPSIS
  Records the WebView2 Runtime state of a Windows runner after a personal
  installer has been installed.

.DESCRIPTION
  This script is deliberately read-only. It inspects registry locations,
  well-known WebView2 directories, the installed application directory and
  processes, then writes a JSON report plus a plain-text log. Every exception is
  captured in stdout, in $env:GITHUB_STEP_SUMMARY and in the log file so a
  failure is never silent.

.PARAMETER InstallerPath
  Path of the NSIS installer that was executed.

.PARAMETER InstallDir
  Directory the installer was told to use (/D argument).

.PARAMETER InstallerExitCode
  Exit code returned by the installer process.

.PARAMETER OutputDir
  Directory for webview2-runtime.json and webview2-runtime.log.

.PARAMETER LogPath
  Optional explicit log path; defaults to <OutputDir>\webview2-runtime.log.
#>
[CmdletBinding()]
param(
  [string]$InstallerPath = "",
  [string]$InstallDir = "",
  [int]$InstallerExitCode = -1,
  [string]$OutputDir = "",
  [string]$LogPath = ""
)

if (-not $OutputDir) { $OutputDir = Join-Path (Join-Path $env:GITHUB_WORKSPACE 'parity-evidence') 'personal-build' }
$ErrorActionPreference = 'Continue'
$started = Get-Date
$logLines = [System.Collections.Generic.List[string]]::new()
$errors = [System.Collections.Generic.List[string]]::new()

function Log {
  param([string]$Message)
  $logLines.Add($Message)
  Write-Host $Message
}

function Record-Error {
  param([string]$Context, $ErrorRecord)
  $detail = "$Context`n$($ErrorRecord | Format-List * -Force | Out-String)"
  $errors.Add($detail)
  Log $detail
  [Console]::Error.WriteLine($detail)
}

function Write-Outputs {
  param($Report)
  if (-not (Test-Path $OutputDir)) { New-Item -ItemType Directory -Force -Path $OutputDir | Out-Null }
  $jsonPath = Join-Path $OutputDir 'webview2-runtime.json'
  $Report | ConvertTo-Json -Depth 8 | Set-Content -Path $jsonPath -Encoding utf8
  $logTarget = if ($LogPath) { $LogPath } else { Join-Path $OutputDir 'webview2-runtime.log' }
  $logParent = Split-Path -Parent $logTarget
  if ($logParent -and -not (Test-Path $logParent)) { New-Item -ItemType Directory -Force -Path $logParent | Out-Null }
  $logLines | Set-Content -Path $logTarget -Encoding utf8
  if ($env:GITHUB_STEP_SUMMARY) {
    $logLines | ForEach-Object { Add-Content -Path $env:GITHUB_STEP_SUMMARY -Value $_ -Encoding utf8 }
  }
}

try {
  Log "WebView2 runtime diagnostic started at $($started.ToString('o'))"
  Log "installer path: $InstallerPath"
  Log "installer exit code: $InstallerExitCode"
  Log "install dir: $InstallDir"
  # Load the signature verifier explicitly in the same PowerShell edition as
  # the workflow. An unavailable verifier is a failure, not proof of trust.
  Import-Module Microsoft.PowerShell.Security -ErrorAction Stop
  $signatureCommand = Get-Command 'Microsoft.PowerShell.Security\Get-AuthenticodeSignature' -ErrorAction Stop
  Log "signature verifier available: $($signatureCommand.Name)"

  $report = [ordered]@{
    captured_at_utc = $started.ToUniversalTime().ToString('o')
    windows_version = [ordered]@{
      Caption = $null; Version = $null; BuildNumber = $null
    }
    runner_image = $env:RUNNER_IMAGE
    architecture = [ordered]@{ Environment = $env:PROCESSOR_ARCHITECTURE; Native = $null }
    installer = [ordered]@{
      path = $InstallerPath
      exists = [bool]($InstallerPath -and (Test-Path $InstallerPath))
      exit_code = $InstallerExitCode
    }
    install_dir = [ordered]@{
      path = $InstallDir
      exists = [bool]($InstallDir -and (Test-Path $InstallDir))
      executable = $null
    }
    registry_locations = @()
    executable_paths_checked = @()
    executable_path = $null
    detection_source = $null
    filesystem_locations = @()
    file_version = $null
    file_version_info = $null
    authenticode = [ordered]@{ status = $null; signer_subject = $null; signer_not_before = $null }
    related_processes = @()
    port_9222_listening = $null
    duration_seconds = 0
    errors = @()
  }

  $os = Get-CimInstance Win32_OperatingSystem -ErrorAction SilentlyContinue
  if ($os) {
    $report.windows_version.Caption = $os.Caption
    $report.windows_version.Version = $os.Version
    $report.windows_version.BuildNumber = $os.BuildNumber
  }
  Log "Windows: $($report.windows_version.Caption) ($($report.windows_version.Version), build $($report.windows_version.BuildNumber))"
  Log "runner image: $($env:RUNNER_IMAGE) | architecture: $($env:PROCESSOR_ARCHITECTURE)"

  $nativeArch = $null
  try {
    $nativeArch = [System.Runtime.InteropServices.RuntimeInformation]::OSArchitecture.ToString()
  } catch {
    $nativeArch = $null
  }
  $report.architecture.Native = $nativeArch

  $registryRoots = @(
    'HKLM:\SOFTWARE\Microsoft\EdgeUpdate\Clients',
    'HKLM:\SOFTWARE\WOW6432Node\Microsoft\EdgeUpdate\Clients',
    'HKCU:\Software\Microsoft\EdgeUpdate\Clients'
  )
  $candidates = @()
  foreach ($root in $registryRoots) {
    $entry = [ordered]@{ path = $root; exists = $false; entries = @(); error = $null }
    try {
      $entry.exists = Test-Path -LiteralPath $root -ErrorAction Stop
      if ($entry.exists) {
        foreach ($key in Get-ChildItem -LiteralPath $root -ErrorAction Stop) {
          try {
            $props = Get-ItemProperty -LiteralPath $key.PSPath -ErrorAction Stop
            $entry.entries += [ordered]@{ name=$props.name; version=$props.pv; install_path=$props.installPath }
            if ($props.installPath) {
              $candidates += [ordered]@{ path=(Join-Path $props.installPath 'msedgewebview2.exe'); source='registry' }
            }
          } catch { Record-Error "registry key scan failed" $_ }
        }
      }
    } catch {
      $entry.error = ($_ | Format-List * -Force | Out-String)
      Record-Error "registry scan failed for ${root}:" $_
    }
    $report.registry_locations += $entry
    Log "registry: $root exists=$($entry.exists) entries=$($entry.entries.Count)"
  }

  foreach ($parent in @(${env:ProgramFiles(x86)}, $env:ProgramFiles, $env:LOCALAPPDATA)) {
    if (-not $parent) { continue }
    $base = $null
    try {
      $base = Join-Path (Join-Path (Join-Path $parent 'Microsoft') 'EdgeWebView') 'Application'
      $exists = Test-Path -LiteralPath $base -ErrorAction Stop
      $report.filesystem_locations += [ordered]@{ path=$base; exists=$exists; error=$null }
      if ($exists) {
        foreach ($dir in Get-ChildItem -LiteralPath $base -Directory -ErrorAction Stop) {
          $candidates += [ordered]@{ path=(Join-Path $dir.FullName 'msedgewebview2.exe'); source='filesystem' }
        }
      }
    } catch {
      $detail = ($_ | Format-List * -Force | Out-String)
      $report.filesystem_locations += [ordered]@{ path=$base; exists=$null; error=$detail }
      Record-Error "filesystem scan failed for $base" $_
    }
  }
  if ($InstallDir) {
    $candidates += [ordered]@{ path=(Join-Path $InstallDir 'msedgewebview2.exe'); source='filesystem' }
    $candidates += [ordered]@{ path=(Join-Path (Join-Path $InstallDir 'resources') 'msedgewebview2.exe'); source='filesystem' }
  }
  $seen = @{}
  foreach ($candidate in $candidates) {
    $candidatePath = $candidate.path
    if (-not $candidatePath -or $seen.ContainsKey($candidatePath)) { continue }
    $seen[$candidatePath] = $true
    try {
      $exists = Test-Path -LiteralPath $candidatePath -PathType Leaf -ErrorAction Stop
      $valid = $false
      if ($exists) {
        $item = Get-Item -LiteralPath $candidatePath -ErrorAction Stop
        $sig = Microsoft.PowerShell.Security\Get-AuthenticodeSignature -LiteralPath $candidatePath -ErrorAction Stop
        $valid = [bool]($item.VersionInfo.FileVersion -and $sig.Status -eq 'Valid' -and
                        $sig.SignerCertificate.Subject -match 'Microsoft')
        if ($valid -and -not $report.executable_path) {
          $report.executable_path = $candidatePath
          $report.detection_source = $candidate.source
          $report.file_version = $item.VersionInfo.FileVersion
          $report.file_version_info = $item.VersionInfo.ProductVersion
          $report.authenticode.status = [string]$sig.Status
          $report.authenticode.signer_subject = [string]$sig.SignerCertificate.Subject
          $report.authenticode.signer_not_before = [string]$sig.SignerCertificate.NotBefore
        }
      }
      $report.executable_paths_checked += [ordered]@{ path=$candidatePath; exists=$exists; valid=$valid; source=$candidate.source; error=$null }
      Log "executable candidate: $candidatePath exists=$exists valid=$valid"
    } catch {
      $detail = ($_ | Format-List * -Force | Out-String)
      $report.executable_paths_checked += [ordered]@{ path=$candidatePath; exists=$null; valid=$false; source=$candidate.source; error=$detail }
      Record-Error "executable check failed for $candidatePath" $_
    }
  }
  if ($report.executable_path) {
    Log "WebView2 executable: $($report.executable_path)"
    Log "file version: $($report.file_version) | product version: $($report.file_version_info)"
    Log "Authenticode: $($report.authenticode.status) ($($report.authenticode.signer_subject))"
  } else {
    Log "no valid Microsoft-signed msedgewebview2.exe was found"
  }

  try {
    $processes = @(Get-CimInstance Win32_Process -ErrorAction SilentlyContinue |
      Where-Object { $_.Name -match 'msedgewebview2|wsm-desktop' })
    $report.related_processes = @($processes | ForEach-Object {
      [ordered]@{ name = $_.Name; process_id = $_.ProcessId; executable_path = $_.ExecutablePath; parent_process_id = $_.ParentProcessId }
    })
    Log "related processes: $($report.related_processes.Count)"
  } catch {
    Record-Error "process scan failed" $_
  }

  try {
    $client = New-Object System.Net.Sockets.TcpClient
    $async = $client.BeginConnect('127.0.0.1', 9222, $null, $null)
    $connected = $false
    if ($async.AsyncWaitHandle.WaitOne(2000)) {
      try { $client.EndConnect($async); $connected = $true } catch { $connected = $false }
    }
    $client.Close()
    $report.port_9222_listening = $connected
    Log "127.0.0.1:9222 listening: $connected"
  } catch {
    Record-Error "port probe failed" $_
  }

  $report.duration_seconds = [math]::Round(((Get-Date) - $started).TotalSeconds, 1)
  $report.errors = @($errors)
  Write-Outputs -Report $report
  Log "report written to $(Join-Path $OutputDir 'webview2-runtime.json') and webview2-runtime.log"
  if ($report.executable_path -and $report.install_dir.exists) { exit 0 }
  exit 1
} catch {
  $message = $_.Exception.Message
  Record-Error "fatal" $_
  if (-not (Test-Path $OutputDir)) { New-Item -ItemType Directory -Force -Path $OutputDir | Out-Null }
  $failed = [ordered]@{
    captured_at_utc = $started.ToUniversalTime().ToString('o')
    windows_version = $null
    runner_image = $env:RUNNER_IMAGE
    architecture = $env:PROCESSOR_ARCHITECTURE
    installer = [ordered]@{ path = $InstallerPath; exit_code = $InstallerExitCode }
    install_dir = $InstallDir
    executable_path = $null
    errors = @($errors)
    duration_seconds = [math]::Round(((Get-Date) - $started).TotalSeconds, 1)
  }
  $failed | ConvertTo-Json -Depth 6 | Set-Content (Join-Path $OutputDir 'webview2-runtime.json') -Encoding utf8
  $logTarget = if ($LogPath) { $LogPath } else { Join-Path $OutputDir 'webview2-runtime.log' }
  $logLines | Set-Content -Path $logTarget -Encoding utf8
  if ($env:GITHUB_STEP_SUMMARY) { $logLines | ForEach-Object { Add-Content -Path $env:GITHUB_STEP_SUMMARY -Value $_ -Encoding utf8 } }
  exit 1
}
