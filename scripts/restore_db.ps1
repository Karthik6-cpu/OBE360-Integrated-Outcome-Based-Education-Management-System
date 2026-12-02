# OBE360 Portable MySQL Restore Script
param(
    [Parameter(Mandatory = $true)]
    [string]$BackupFile
)

$ErrorActionPreference = 'Stop'
if (-not (Test-Path $BackupFile)) { throw "Backup file not found: $BackupFile" }

$ProjectRoot = Split-Path -Parent $PSScriptRoot

function Find-MySqlBinary([string]$ExeName) {
    $inPath = Get-Command $ExeName -ErrorAction SilentlyContinue | Select-Object -ExpandProperty Source -First 1
    if ($inPath) { return $inPath }
    foreach ($c in @("C:\Program Files\MySQL\MySQL Server 8.0\bin\$ExeName", "C:\xampp\mysql\bin\$ExeName", "C:\xam\mysql\bin\$ExeName")) {
        if (Test-Path $c) { return $c }
    }
    throw "Could not locate $ExeName."
}

$MysqlExe = Find-MySqlBinary "mysql.exe"
$DbName   = Read-Host "Target Database Name [obe360]"
if ([string]::IsNullOrWhiteSpace($DbName)) { $DbName = "obe360" }
$UserName = Read-Host "Privileged MySQL Username [root]"
if ([string]::IsNullOrWhiteSpace($UserName)) { $UserName = "root" }
$SecurePass = Read-Host "MySQL Password (masked)" -AsSecureString
$Bstr = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($SecurePass)

try {
    $env:MYSQL_PWD = [Runtime.InteropServices.Marshal]::PtrToStringAuto($Bstr)
    Get-Content $BackupFile -Raw | & $MysqlExe "--host=127.0.0.1" "--port=3306" "--user=$UserName" $DbName
    if ($LASTEXITCODE -ne 0) { throw "Restore failed with exit code $LASTEXITCODE" }
    Write-Host "[OK] Restored $BackupFile into $DbName" -ForegroundColor Green
} finally {
    $env:MYSQL_PWD = $null
    Remove-Item Env:\MYSQL_PWD -ErrorAction SilentlyContinue
    if ($Bstr -ne [IntPtr]::Zero) { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($Bstr) }
}
