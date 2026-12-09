param(
  [Parameter(Mandatory=$true)][string]$Installer,
  [Parameter(Mandatory=$true)][ValidateSet('Windows 10','Windows 11')][string]$ExpectedOS,
  [Parameter(Mandatory=$true)][string]$Output,
  [Parameter(Mandatory=$true)][switch]$CleanVM
)
$ErrorActionPreference='Stop'
$result=[ordered]@{os=$null;os_version=$null;os_build=$null;machine_id=$null;installer_sha256=$null;clean_vm=[bool]$CleanVM;installer_signature_valid=$false;install_passed=$false;launch_passed=$false;core_smoke_passed=$false;uninstall_passed=$false;residue_check_passed=$false;errors=@()}
try {
  if (-not (Test-Path $Installer -PathType Leaf)) { throw "Installer missing: $Installer" }
  $result.installer_sha256=(Get-FileHash $Installer -Algorithm SHA256).Hash.ToLowerInvariant()
  $os=Get-CimInstance Win32_OperatingSystem
  $product=(Get-ItemProperty 'HKLM:\SOFTWARE\Microsoft\Windows NT\CurrentVersion').ProductName
  $buildNumber=[int]$os.BuildNumber
  $caption=if ($buildNumber -ge 22000) {'Windows 11'} elseif ($buildNumber -ge 10240) {'Windows 10'} else {$os.Caption}
  $result.os=$caption;$result.os_version=$os.Version;$result.os_build=$os.BuildNumber
  if ($caption -ne $ExpectedOS) { throw "Expected $ExpectedOS, detected $caption" }
  $guid=(Get-ItemProperty 'HKLM:\SOFTWARE\Microsoft\Cryptography').MachineGuid
  $hasher=[Security.Cryptography.SHA256]::Create()
  try { $digest=$hasher.ComputeHash([Text.Encoding]::UTF8.GetBytes($guid)) } finally { $hasher.Dispose() }
  $result.machine_id=([BitConverter]::ToString($digest)-replace '-','').ToLowerInvariant()
  $sig=Get-AuthenticodeSignature $Installer;$result.installer_signature_valid=$sig.Status -eq 'Valid'
  if (-not $result.installer_signature_valid) { throw "Installer signature is $($sig.Status)" }
  $before=@(Get-Process | Select-Object -ExpandProperty Id)
  $install=Start-Process $Installer -ArgumentList '/S' -PassThru -Wait
  if ($install.ExitCode -ne 0) { throw "Installer exit code $($install.ExitCode)" }
  $result.install_passed=$true
  $roots=@('HKCU:\Software\Microsoft\Windows\CurrentVersion\Uninstall','HKLM:\Software\Microsoft\Windows\CurrentVersion\Uninstall','HKLM:\Software\WOW6432Node\Microsoft\Windows\CurrentVersion\Uninstall')
  $entry=foreach($root in $roots){if(Test-Path $root){Get-ChildItem $root|ForEach-Object{Get-ItemProperty $_.PSPath}|Where-Object{$_.DisplayName -match 'WP Store Manager'}}}|Select-Object -First 1
  if (-not $entry) { throw 'Installed application was not found in uninstall registry' }
  $installLocation=[string]$entry.InstallLocation
  $exe=if($installLocation -and (Test-Path $installLocation)){Get-ChildItem $installLocation -Filter '*.exe' -File|Where-Object{$_.Name -notmatch 'uninstall'}|Select-Object -First 1}else{$null}
  if (-not $exe -and $entry.DisplayIcon) {
    $iconPath=([string]$entry.DisplayIcon).Trim('"') -replace ',\d+$',''
    if (Test-Path $iconPath -PathType Leaf) { $exe=Get-Item $iconPath; $installLocation=$exe.DirectoryName }
  }
  if (-not $exe) { throw 'Installed application executable was not found from InstallLocation or DisplayIcon' }
  $app=Start-Process $exe.FullName -PassThru;Start-Sleep -Seconds 12
  if ($app.HasExited) { throw "Application exited early with code $($app.ExitCode)" }
  $result.launch_passed=$true
  $result.core_smoke_passed=[bool]($app.MainWindowHandle -ne 0 -or (Get-Process -Id $app.Id -ErrorAction SilentlyContinue))
  Stop-Process $app.Id -Force -ErrorAction SilentlyContinue
  if (-not $result.core_smoke_passed) { throw 'Core launch smoke did not observe a live application process' }
  $uninstall=[string]$entry.QuietUninstallString;if(-not $uninstall){$uninstall=[string]$entry.UninstallString}
  if (-not $uninstall) { throw 'Uninstall command missing' }
  $m=[regex]::Match($uninstall,'^"([^"]+)"\s*(.*)$');if($m.Success){$uExe=$m.Groups[1].Value;$uArgs=$m.Groups[2].Value}else{$parts=$uninstall -split '\s+',2;$uExe=$parts[0];$uArgs=if($parts.Count -gt 1){$parts[1]}else{''}}
  if($uArgs -notmatch '(/S|/quiet)'){$uArgs=($uArgs+' /S').Trim()}
  $u=Start-Process $uExe -ArgumentList $uArgs -PassThru -Wait;if($u.ExitCode -ne 0){throw "Uninstaller exit code $($u.ExitCode)"}
  $result.uninstall_passed=$true;Start-Sleep -Seconds 3
  $result.residue_check_passed= -not ($installLocation -and (Test-Path $installLocation))
} catch { $result.errors+=String($_.Exception.Message) }
$dir=Split-Path $Output -Parent;if($dir){New-Item -ItemType Directory -Force $dir|Out-Null}
$result|ConvertTo-Json -Depth 8|Set-Content $Output -Encoding utf8
if(-not ($result.clean_vm -and $result.installer_signature_valid -and $result.install_passed -and $result.launch_passed -and $result.core_smoke_passed -and $result.uninstall_passed -and $result.residue_check_passed)){exit 1}
