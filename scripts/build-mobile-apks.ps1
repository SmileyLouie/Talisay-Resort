# Builds guest + housekeeping staff APKs into .\releases
# Usage (from CAPSTONE PROJECT root):
#   powershell -ExecutionPolicy Bypass -File .\scripts\build-mobile-apks.ps1
#   powershell -ExecutionPolicy Bypass -File .\scripts\build-mobile-apks.ps1 -ApiBase http://192.168.1.10:8000

param(
    [string]$ApiBase = "http://192.168.0.115:8000",
    [string]$BuildRoot = "C:\talisay-builds"
)

$ErrorActionPreference = "Stop"
$ProjectRoot = Split-Path -Parent $PSScriptRoot
$ReleaseDir = Join-Path $ProjectRoot "releases"
New-Item -ItemType Directory -Force -Path $ReleaseDir, "$BuildRoot\releases" | Out-Null
$env:GRADLE_USER_HOME = Join-Path $BuildRoot ".gradle"

function Sync-App($name) {
    $src = Join-Path $ProjectRoot $name
    $dst = Join-Path $BuildRoot $name
    if (Test-Path $dst) { Remove-Item -Recurse -Force $dst }
    robocopy $src $dst /E /XD build .dart_tool .idea .git /NFL /NDL /NJH /NJS /nc /ns /np | Out-Null
}

function Build-Apk($name, $outName) {
    $dir = Join-Path $BuildRoot $name
    Push-Location $dir
    try {
        flutter pub get
        flutter build apk --release --no-tree-shake-icons --dart-define=API_BASE=$ApiBase
        $apk = Join-Path $dir "build\app\outputs\flutter-apk\app-release.apk"
        Copy-Item -Force $apk (Join-Path $ReleaseDir $outName)
        Copy-Item -Force $apk (Join-Path "$BuildRoot\releases" $outName)
        Write-Host "Built $outName"
    } finally {
        Pop-Location
    }
}

Sync-App "talisay-client"
Sync-App "talisay-housekeeping"
Build-Apk "talisay-housekeeping" "talisay-housekeeping-staff.apk"
Build-Apk "talisay-client" "talisay-client-guest.apk"
Write-Host "APKs are in $ReleaseDir"
