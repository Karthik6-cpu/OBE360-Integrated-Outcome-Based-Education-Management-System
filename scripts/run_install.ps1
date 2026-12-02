# OBE360 Secure Interactive Installer + Verification Runner
# Prompts for MySQL admin password securely (masked), runs install_db.php, then verify_phase2.php.

$ErrorActionPreference = 'Stop'
$ProjectRoot = Split-Path -Parent $PSScriptRoot

$DbHost      = Read-Host "MySQL Host [127.0.0.1]"
if ([string]::IsNullOrWhiteSpace($DbHost)) { $DbHost = "127.0.0.1" }

$DbPort      = Read-Host "MySQL Port [3306]"
if ([string]::IsNullOrWhiteSpace($DbPort)) { $DbPort = "3306" }

$DbName      = Read-Host "Database Name [obe360]"
if ([string]::IsNullOrWhiteSpace($DbName)) { $DbName = "obe360" }

$AdminUser   = Read-Host "Installer Admin DB Username [root]"
if ([string]::IsNullOrWhiteSpace($AdminUser)) { $AdminUser = "root" }

$SecurePass  = Read-Host "Installer Admin DB Password (masked)" -AsSecureString
$Bstr        = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($SecurePass)

$PhpExe = (Get-Command php -ErrorAction SilentlyContinue | Select-Object -ExpandProperty Source -First 1)
if (-not $PhpExe) {
    foreach ($candidate in @('C:\xam\php\php.exe', 'C:\xampp\php\php.exe', 'C:\php\php.exe')) {
        if (Test-Path $candidate) { $PhpExe = $candidate; break }
    }
}
if (-not $PhpExe) { throw "php.exe not found in PATH or standard directories." }

try {
    $PlainPass = [Runtime.InteropServices.Marshal]::PtrToStringAuto($Bstr)
    $env:OBE360_INSTALL_PASS = $PlainPass

    & $PhpExe (Join-Path $PSScriptRoot "install_db.php") $DbHost $DbPort $DbName $AdminUser "obe360_app" "1"
    if ($LASTEXITCODE -ne 0) { throw "Database installation failed." }

    Write-Host "`nRunning Phase 2 Verification Suite..." -ForegroundColor Cyan
    & $PhpExe (Join-Path $PSScriptRoot "verify_phase2.php")
    if ($LASTEXITCODE -ne 0) { throw "Phase 2 verification reported failures." }
} finally {
    $env:OBE360_INSTALL_PASS = $null
    Remove-Item Env:\OBE360_INSTALL_PASS -ErrorAction SilentlyContinue
    if ($Bstr -ne [IntPtr]::Zero) { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($Bstr) }
    $PlainPass = $null
}
