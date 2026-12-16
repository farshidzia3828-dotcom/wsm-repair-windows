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
  [string]$OutputDir = "$env:GITHUB_WORKSPACE\parity-evidence\personal-build",
  [string]$LogPath = ""
)

$ErrorActionPreference = 'Continue'
$started = Get-Date
$logLines = [System.Collections.Generic.List[string]]::new()
$errors = [System.Collections.Generic.List[string]]::new()

function Log {
  param([string]$Message)
  $logLines.Add($Message)
  Write-Host $Message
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
  foreach ($root in $registryRoots) {
    $entry = [ordered]@{ path = $root; exists = (Test-Path $root); entries = @() }
    if ($entry.exists) {
      try {
        foreach ($key in Get-ChildItem $root -ErrorAction SilentlyContinue) {
          $props = Get-ItemProperty $key.PSPath -ErrorAction SilentlyContinue
          $entry.entries += [ordered]@{
            name = $props.name; version = $props.pv; install_path = $props.installPath
          }
        }
      } catch {
        $errors.Add("registry scan failed for $root: $($_.Exception.Message)")
      }
    }
    $report.registry_locations += $entry
    Log "registry: $root exists=$($entry.exists) entries=$($entry.entries.Count)"
  }

  $candidates = @()
  foreach ($entry in $report.registry_locations) {
    foreach ($child in $entry.entries) {
      if ($child.install_path) { $candidates += (Join-Path $child.install_path 'msedgewebview2.exe') }
    }
  }
  foreach ($base in @("$env:ProgramFiles(x86)\Microsoft\EdgeWebView2\Application",
                       "$env:ProgramFiles\Microsoft\EdgeWebView2\Application",
                       "$env:LOCALAPPDATA\Microsoft\EdgeWebView2\Application")) {
    if (Test-Path $base) {
      foreach ($dir in Get-ChildItem $base -Directory -ErrorAction SilentlyContinue) {
        $candidates += (Join-Path $dir.FullName 'msedgewebview2.exe')
      }
    }
  }
  if ($InstallDir) {
    $candidates += (Join-Path $InstallDir 'msedgewebview2.exe')
    $candidates += (Join-Path $InstallDir 'resources\msedgewebview2.exe')
  }
  $seen = @{}
  foreach ($candidate in $candidates) {
    if (-not $candidate) { continue }
    if ($seen.ContainsKey($candidate)) { continue }
    $seen[$candidate] = $true
    $exists = Test-Path $candidate
    $report.executable_paths_checked += [ordered]@{ path = $candidate; exists = $exists }
    Log "executable candidate: $candidate exists=$exists"
    if ($exists -and -not $report.executable_path) { $report.executable_path = $candidate }
  }

  if ($report.executable_path) {
    $item = Get-Item $report.executable_path -ErrorAction SilentlyContinue
    if ($item) {
      $report.file_version = $item.VersionInfo.FileVersion
      $report.file_version_info = $item.VersionInfo.ProductVersion
      try {
        $sig = Get-AuthenticodeSignature $report.executable_path -ErrorAction Stop
        $report.authenticode.status = [string]$sig.Status
        $report.authenticode.signer_subject = [string]$sig.SignerCertificate.Subject
        $report.authenticode.signer_not_before = [string]$sig.SignerCertificate.NotBefore
      } catch {
        $errors.Add("Authenticode check failed: $($_.Exception.Message)")
      }
      Log "WebView2 executable: $($report.executable_path)"
      Log "file version: $($report.file_version) | product version: $($report.file_version_info)"
      Log "Authenticode: $($report.authenticode.status) ($($report.authenticode.signer_subject))"
    }
  } else {
    Log "no msedgewebview2.exe was found"
  }

  try {
    $processes = @(Get-CimInstance Win32_Process -ErrorAction SilentlyContinue |
      Where-Object { $_.Name -match 'msedgewebview2|wsm-desktop' })
    $report.related_processes = @($processes | ForEach-Object {
      [ordered]@{ name = $_.Name; process_id = $_.ProcessId; executable_path = $_.ExecutablePath; parent_process_id = $_.ParentProcessId }
    })
    Log "related processes: $($report.related_processes.Count)"
  } catch {
    $errors.Add("process scan failed: $($_.Exception.Message)")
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
    $errors.Add("port probe failed: $($_.Exception.Message)")
  }

  $report.duration_seconds = [math]::Round(((Get-Date) - $started).TotalSeconds, 1)
  $report.errors = @($errors)
  Write-Outputs -Report $report
  Log "report written to $(Join-Path $OutputDir 'webview2-runtime.json') and webview2-runtime.log"
  if ($report.executable_path -and $report.install_dir.exists) { exit 0 }
  exit 1
} catch {
  $message = $_.Exception.Message
  $stack = $_.ScriptStackTrace
  Log "FATAL: $message"
  if ($stack) { Log $stack }
  $errors.Add("fatal: $message")
  if (-not (Test-Path $OutputDir)) { New-Item -ItemType Directory -Force -Path $OutputDir | Out-Null }
  $failed = [ordered]@{
    captured_at_utc = $started.ToUniversalTime().ToString('o')
    windows_version = $null
    runner_image = $env:RUNNER_IMAGE
    architecture = $env:PROCESSOR_ARCHITECTURE
    installer = [ordered]@{ path = $InstallerPath; exit_code = $InstallerExitCode }
    install_dir = $InstallDir
    executable_path = $null
    errors = @($errors + $message)
    duration_seconds = [math]::Round(((Get-Date) - $started).TotalSeconds, 1)
  }
  $failed | ConvertTo-Json -Depth 6 | Set-Content (Join-Path $OutputDir 'webview2-runtime.json') -Encoding utf8
  $logTarget = if ($LogPath) { $LogPath } else { Join-Path $OutputDir 'webview2-runtime.log' }
  $logLines | Set-Content -Path $logTarget -Encoding utf8
  if ($env:GITHUB_STEP_SUMMARY) { $logLines | ForEach-Object { Add-Content -Path $env:GITHUB_STEP_SUMMARY -Value $_ -Encoding utf8 } }
  exit 1
}
