<#
 Deploy ke InfinityFree via FTP. Password DB & FTP diminta di terminal ini (tidak disimpan, tidak masuk repo).
 Contoh:  powershell -ExecutionPolicy Bypass -File tools\deploy-infinityfree.ps1 -Domain splitbill.example.com
 -DryRun : hanya membuat paket di folder sementara (tanpa FTP) untuk diperiksa.
#>
param(
  [string]$Domain, [string]$FtpHost, [string]$FtpUser, [string]$RemoteDir, [string]$DbHost, [string]$DbName, [string]$DbUser,
  [switch]$Ssl, [switch]$DryRun
)
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
function Ask($label, $cur) { if ($cur) { return $cur }; $v = Read-Host $label; if (-not $v) { throw "$label wajib diisi" }; return $v }
function AskSecret($label, $envName) { if ($envName -and [Environment]::GetEnvironmentVariable($envName)) { return [Environment]::GetEnvironmentVariable($envName) }; $s = Read-Host $label -AsSecureString; $b = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($s); try { return [Runtime.InteropServices.Marshal]::PtrToStringAuto($b) } finally { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($b) } }
function PhpStr($v) { $bs = [string][char]92; return "'" + $v.Replace($bs, $bs + $bs).Replace("'", $bs + "'") + "'" }

$Domain = Ask 'Domain subdomain (mis. splitbill.example.com)' $Domain
$DbHost = Ask 'MySQL host (mis. sql123.infinityfree.com)' $DbHost
$DbName = Ask 'MySQL nama database (mis. if0_12345_splitbill)' $DbName
$DbUser = Ask 'MySQL username (mis. if0_12345)' $DbUser
$DbPass = if ($DryRun) { 'dry-run' } else { AskSecret 'MySQL password (panel InfinityFree)' 'SB_DB_PASS' }

# ---- 1. staging ----
$stage = Join-Path $env:TEMP 'splitbill-deploy'
if (Test-Path $stage) { Remove-Item $stage -Recurse -Force }
New-Item -ItemType Directory $stage | Out-Null
$skipDirs = @('.git', 'tests', 'tools', 'docs', 'node_modules')
$skipFiles = @('SPEC.md', '.gitignore')   # database/install.php & demo.php (CLI/demo) juga tidak dikirim
function Skip($rel) {
  $parts = $rel -split '[/\\]'
  foreach ($d in $parts[0..($parts.Count - 2)]) { if ($skipDirs -contains $d) { return $true } }
  $name = $parts[-1]
  if ($parts[0] -eq 'storage' -and $name -ne '.htaccess') { return $true }
  if ($parts.Count -eq 1 -and $skipFiles -contains $name) { return $true }
  if ($parts[0] -eq 'database' -and @('install.php', 'demo.php') -contains $name) { return $true }
  if ($name -eq 'local.php') { return $true }
  return $false
}
foreach ($f in (Get-ChildItem $root -Recurse -File -Force)) {
  $rel = $f.FullName.Substring($root.Length + 1)
  if (Skip $rel) { continue }
  $dest = Join-Path $stage $rel; New-Item -ItemType Directory (Split-Path $dest) -Force | Out-Null; Copy-Item $f.FullName $dest
}
$key = -join ((1..24) | ForEach-Object { '{0:x}' -f (Get-Random -Maximum 16) })
$local = @"
<?php
// Dibuat oleh deploy-infinityfree.ps1 - jangan dikomit.
return [
  'db' => ['host' => $(PhpStr $DbHost), 'name' => $(PhpStr $DbName), 'user' => $(PhpStr $DbUser), 'pass' => $(PhpStr $DbPass)],
  'app' => ['debug' => false],
  'realtime' => 'poll', 'poll_ms' => 8000,
  'install_key' => '$key',
];
"@
[IO.File]::WriteAllText((Join-Path $stage 'config\local.php'), $local, (New-Object Text.UTF8Encoding $false))
$files = Get-ChildItem $stage -Recurse -File -Force
Write-Host "Paket siap: $($files.Count) file di $stage"
if ($DryRun) { Write-Host '[DryRun] tidak ada yang diunggah.'; $files | ForEach-Object { $_.FullName.Substring($stage.Length + 1) }; return }

# ---- 2. upload FTP ----
$FtpHost = Ask 'FTP host (panel InfinityFree, mis. ftpupload.net)' $FtpHost
$FtpUser = Ask 'FTP username' $FtpUser
$RemoteDir = Ask 'Folder tujuan di server (biasanya /namadomain/htdocs)' $RemoteDir
$cred = New-Object Net.NetworkCredential($FtpUser, (AskSecret 'FTP password' 'SB_FTP_PASS'))
$base = $RemoteDir.Trim('/')
function Ftp($method, $path, $bytes) {
  for ($i = 1; $i -le 3; $i++) {
    try {
      $req = [Net.FtpWebRequest]::Create("ftp://$FtpHost/" + (($path -split '/' | ForEach-Object { [Uri]::EscapeDataString($_) }) -join '/'))
      $req.Method = $method; $req.Credentials = $cred; $req.UseBinary = $true; $req.UsePassive = $true; $req.EnableSsl = [bool]$Ssl; $req.KeepAlive = $false
      if ($bytes) { $req.ContentLength = $bytes.Length; $s = $req.GetRequestStream(); $s.Write($bytes, 0, $bytes.Length); $s.Close() }
      $req.GetResponse().Close(); return
    } catch { if ($i -eq 3) { throw } ; Start-Sleep -Seconds 2 }
  }
}
$made = @{}
foreach ($f in $files) {
  $rel = ($f.FullName.Substring($stage.Length + 1) -replace '\\', '/')
  $dir = ''; foreach ($seg in (Split-Path $rel -Parent) -split '[/\\]') { if (-not $seg) { continue }; $dir = if ($dir) { "$dir/$seg" } else { $seg }; if (-not $made[$dir]) { try { Ftp 'MKD' "$base/$dir" $null } catch { if ("$_" -notmatch '550|exist') { Write-Host "  (MKD $dir : $($_.Exception.InnerException.Message)$($_.Exception.Message))" } } ; $made[$dir] = $true; Start-Sleep -Milliseconds 500 } }
  Ftp 'STOR' "$base/$rel" ([IO.File]::ReadAllBytes($f.FullName))
  Write-Host "  ↑ $rel"
}
Write-Host "`nSelesai diunggah. Langkah berikut:"
Write-Host "  1. Buka  https://$Domain/install.php"
Write-Host "  2. Kunci instalasi: $key"
Write-Host "  3. Isi username & password Super Admin (pilih sendiri), klik Pasang."
if ($env:SB_NOPROMPT) { Remove-Item $stage -Recurse -Force; Write-Host 'Mode tanpa prompt: install.php TIDAK dihapus - hapus setelah instalasi.'; return }
$null = Read-Host 'Setelah instalasi sukses, tekan Enter untuk MENGHAPUS install.php dari server'
try { Ftp 'DELE' "$base/public/install.php" $null; Write-Host 'install.php dihapus dari server.' } catch { Write-Host 'Gagal menghapus otomatis; hapus public/install.php lewat File Manager.' }
Remove-Item $stage -Recurse -Force
