# OBE360 Portable MySQL Logical Backup Script
# Auto-detects mysqldump.exe and reads DB host/port/name/user from config/env.local.php or .env.
# Prompts securely for backup password without hardcoding or storing credentials.

$ErrorActionPreference = 'Stop'
$ProjectRoot = Split-Path -Parent $PSScriptRoot
$BackupDir   = Join-Path $ProjectRoot "backups"
if (-not (Test-Path $BackupDir)) { New-Item -ItemType Directory -Path $BackupDir | Out-Null }

function Find-MySqlBinary([string]$ExeName) {
    $inPath = Get-Command $ExeName -ErrorAction SilentlyContinue | Select-Object -ExpandProperty Source -First 1
    if ($inPath) { return $inPath }
    $candidates = @(
        "C:\Program Files\MySQL\MySQL Server 8.0\bin\$ExeName",
        "C:\xampp\mysql\bin\$ExeName",
        "C:\xam\mysql\bin\$ExeName"
    )
    foreach ($c in $candidates) { if (Test-Path $c) { return $c } }
    throw "Could not locate $ExeName in PATH or standard MySQL directories."
}

$Mysqldump = Find-MySqlBinary "mysqldump.exe"
$PhpExe    = Find-MySqlBinary "php.exe"

$DbMetaJson = & $PhpExe -r "require '$($ProjectRoot -replace '\\','/')/config/db.php'; \$e=Database::loadEnv(); echo json_encode(['h'=>\$e['db_host'],'p'=>\$e['db_port'],'d'=>\$e['db_name'],'u'=>\$e['db_user']]);"
$DbMeta = $DbMetaJson | ConvertFrom-Json

$Timestamp  = Get-Date -Format "yyyyMMdd_HHmmss"
$BackupFile = Join-Path $BackupDir "$($DbMeta.d)_$Timestamp.sql"

$SecurePass = Read-Host "Enter MySQL password for backup (user: root or $($DbMeta.u))" -AsSecureString
$UserInput  = Read-Host "MySQL username to run mysqldump [root]"
if ([string]::IsNullOrWhiteSpace($UserInput)) { $UserInput = "root" }

$Bstr = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($SecurePass)
try {
    $env:MYSQL_PWD = [Runtime.InteropServices.Marshal]::PtrToStringAuto($Bstr)
    $dumpOut = & $Mysqldump "--host=$($DbMeta.h)" "--port=$($DbMeta.p)" "--user=$UserInput" --single-transaction --no-tablespaces --routines --triggers --events --hex-blob "$($DbMeta.d)"
    if ($LASTEXITCODE -ne 0) { throw "mysqldump failed with exit code $LASTEXITCODE" }
    [System.IO.File]::WriteAllLines($BackupFile, $dumpOut, [System.Text.UTF8Encoding]::new($false))
    Write-Host "[OK] Backup saved to $BackupFile" -ForegroundColor Green
} finally {
    $env:MYSQL_PWD = $null
    Remove-Item Env:\MYSQL_PWD -ErrorAction SilentlyContinue
    if ($Bstr -ne [IntPtr]::Zero) { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($Bstr) }
}
