# Puts Talisay Beach Resort online for free from this PC.
# Starts the guest site (port 8000) and the admin/staff site (port 8001) if they are not running,
# opens a free Cloudflare tunnel for each, and saves the new public addresses in .env and PUBLIC-ADDRESSES.txt.
# Free tunnel addresses change every time this script runs.

$ErrorActionPreference = 'Stop'
$root = $PSScriptRoot
$php = 'C:\php-8.5.1\php.exe'
$cloudflared = 'C:\php-8.5.1\cloudflared.exe'
$logDir = Join-Path $env:LOCALAPPDATA 'TalisayResort'
New-Item -ItemType Directory -Force -Path $logDir | Out-Null

function Test-Listening([int] $port) {
    [bool] (Get-NetTCPConnection -State Listen -LocalPort $port -ErrorAction SilentlyContinue)
}

foreach ($port in 8000, 8001) {
    if (-not (Test-Listening $port)) {
        # Bind all interfaces so phones on Wi‑Fi can use http://LAN:8000 as well as the tunnel.
        Start-Process -FilePath $php -ArgumentList 'artisan', 'serve', '--host=0.0.0.0', "--port=$port" -WorkingDirectory $root -WindowStyle Hidden
    }
}

Get-Process cloudflared -ErrorAction SilentlyContinue | Stop-Process -Force
Start-Sleep -Seconds 1

$sites = @(
    @{ Name = 'client'; Port = 8000; Key = 'CLIENT_URL' },
    @{ Name = 'staff'; Port = 8001; Key = 'STAFF_URL' }
)

foreach ($site in $sites) {
    $site.Log = Join-Path $logDir "tunnel-$($site.Name).log"
    $site.OutLog = Join-Path $logDir "tunnel-$($site.Name).out.log"
    $attempt = 0
    while (-not $site.Url -and $attempt -lt 6) {
        $attempt++
        Remove-Item -LiteralPath $site.Log -ErrorAction SilentlyContinue
        Remove-Item -LiteralPath $site.OutLog -ErrorAction SilentlyContinue
        $proc = Start-Process -FilePath $cloudflared -PassThru -WindowStyle Hidden -RedirectStandardError $site.Log -RedirectStandardOutput $site.OutLog -ArgumentList @(
            'tunnel', '--url', "http://127.0.0.1:$($site.Port)", '--protocol', 'http2', '--no-autoupdate'
        )
        $tryDeadline = (Get-Date).AddSeconds(30)
        while (-not $site.Url -and (Get-Date) -lt $tryDeadline) {
            Start-Sleep -Seconds 2
            if (Test-Path -LiteralPath $site.Log) {
                $fs = [IO.File]::Open($site.Log, [IO.FileMode]::Open, [IO.FileAccess]::Read, [IO.FileShare]::ReadWrite)
                try {
                    $sr = New-Object IO.StreamReader($fs)
                    $raw = $sr.ReadToEnd()
                } finally {
                    $fs.Dispose()
                }
                $m = [regex]::Match($raw, 'https://[a-z0-9-]+\.trycloudflare\.com')
                if ($m.Success) { $site.Url = $m.Value; break }
                if ($raw -match '429|Tunnelstore request failed') {
                    if (-not $proc.HasExited) { Stop-Process -Id $proc.Id -Force -ErrorAction SilentlyContinue }
                    Start-Sleep -Seconds (10 * $attempt)
                    break
                }
            }
        }
        if (-not $site.Url -and -not $proc.HasExited) {
            Stop-Process -Id $proc.Id -Force -ErrorAction SilentlyContinue
        }
    }
    if (-not $site.Url) {
        throw "The $($site.Name) tunnel did not get an address. Check your internet connection and run this again."
    }
    Start-Sleep -Seconds 12
}

$envFile = Join-Path $root '.env'
$values = @{ APP_URL = $sites[0].Url; CLIENT_URL = $sites[0].Url; STAFF_URL = $sites[1].Url }
$lines = [System.Collections.Generic.List[string]] [IO.File]::ReadAllLines($envFile)
foreach ($key in $values.Keys) {
    $index = $lines.FindIndex({ param($line) $line -match "^$key=" })
    if ($index -ge 0) { $lines[$index] = "$key=$($values[$key])" } else { $lines.Add("$key=$($values[$key])") }
}
[IO.File]::WriteAllLines($envFile, $lines, (New-Object Text.UTF8Encoding $false))

& $php (Join-Path $root 'artisan') config:clear | Out-Null

# Keep Flutter apps pointed at the live guest API + current LAN IP.
$lanIp = (
    Get-NetIPAddress -AddressFamily IPv4 |
    Where-Object { $_.IPAddress -notlike '127.*' -and $_.PrefixOrigin -ne 'WellKnown' -and $_.InterfaceAlias -match 'Wi-?Fi|Ethernet|WLAN' } |
    Select-Object -ExpandProperty IPAddress -First 1
)
if (-not $lanIp) {
    $lanIp = (
        Get-NetIPAddress -AddressFamily IPv4 |
        Where-Object { $_.IPAddress -notlike '127.*' -and $_.PrefixOrigin -ne 'WellKnown' } |
        Select-Object -ExpandProperty IPAddress -First 1
    )
}
if (-not $lanIp) { $lanIp = '127.0.0.1' }

$guestUrl = $sites[0].Url
$mobileConfigs = @(
    (Join-Path (Split-Path $root -Parent) 'talisay-client\lib\config.dart'),
    (Join-Path (Split-Path $root -Parent) 'talisay-housekeeping\lib\config.dart')
)
foreach ($configPath in $mobileConfigs) {
    if (-not (Test-Path -LiteralPath $configPath)) { continue }
    $dart = [IO.File]::ReadAllText($configPath)
    $dart = [regex]::Replace($dart, "static const lanHost = '[^']*';", "static const lanHost = '$lanIp';")
    $dart = [regex]::Replace(
        $dart,
        "defaultValue: 'https://[a-z0-9-]+\.trycloudflare\.com'",
        "defaultValue: '$guestUrl'"
    )
    [IO.File]::WriteAllText($configPath, $dart, (New-Object Text.UTF8Encoding $false))
}

$summary = @(
    'Talisay Beach Resort is online.',
    '',
    "Guest website:        $($sites[0].Url)",
    "Admin / staff site:   $($sites[1].Url)",
    "Mobile API (guest):   $($sites[0].Url)",
    "Mobile LAN fallback:  http://${lanIp}:8000",
    "Database:             SQLite (same as website - rooms, bookings, users, payments)",
    '',
    'Phone apps: Account/Settings -> Server address -> paste the Mobile API URL if needed.',
    '',
    "Started $(Get-Date -Format 'MMM d, yyyy h:mm tt'). These free addresses change when the PC restarts",
    'or when start-public.ps1 runs again. Keep this PC on and connected for the sites to stay up.'
)
$summary | Set-Content -LiteralPath (Join-Path $root 'PUBLIC-ADDRESSES.txt') -Encoding UTF8
$summary | Write-Output
