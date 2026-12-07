<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * The guest website and the admin/staff website run on different local addresses.
 * Port 8000 is the client site. Port 8001 is the admin and staff site.
 * Automated tests use another port and keep the older portal field.
 */
class PortalSites
{
    public const CLIENT = 'http://127.0.0.1:8000';

    public const STAFF = 'http://127.0.0.1:8001';

    public static function current(?Request $request = null): ?string
    {
        $request ??= request();
        $host = strtolower($request->getHost());

        // A public tunnel arrives on port 443, so the address itself decides the site.
        if ($host !== '' && $host === self::configuredHost('STAFF_URL')) {
            return 'staff';
        }
        if ($host !== '' && $host === self::configuredHost('CLIENT_URL')) {
            return 'client';
        }

        // Local split: 8001 = staff/admin, 8000 = guest site.
        // Do NOT treat HTTPS/443 as "client" by default — APP_URL may be a
        // Cloudflare tunnel for the staff site, and that would reject staff logins.
        return match ((int) $request->getPort()) {
            8001 => 'staff',
            8000 => 'client',
            default => null,
        };
    }

    public static function clientBase(): string
    {
        return self::publicBase('CLIENT_URL', self::CLIENT);
    }

    public static function staffBase(): string
    {
        return self::publicBase('STAFF_URL', self::STAFF);
    }

    public static function clientUrl(string $uri = '/'): string
    {
        return self::join(self::clientBase(), $uri);
    }

    public static function staffUrl(string $uri = '/'): string
    {
        return self::join(self::staffBase(), $uri);
    }

    /**
     * Base URL that a guest's mobile phone can actually reach when scanning a QR code
     * shown on the PC screen (even if the PC browser is currently on 127.0.0.1 / localhost).
     */
    public static function mobileScannableBase(?Request $request = null): string
    {
        $request ??= request();
        $host = strtolower((string) $request?->getHost());

        // If the browser is already opened on a public domain or LAN IP, use that origin.
        if ($host !== '' && ! in_array($host, ['127.0.0.1', 'localhost', '::1'], true)) {
            return rtrim($request->getSchemeAndHttpHost(), '/');
        }

        // Otherwise, prefer the public Cloudflare tunnel if configured in .env.
        $public = rtrim((string) (env('CLIENT_URL') ?: env('APP_URL') ?: ''), '/');
        $publicHost = strtolower((string) parse_url($public, PHP_URL_HOST));
        if ($public !== '' && $publicHost !== '' && ! in_array($publicHost, ['127.0.0.1', 'localhost', '::1'], true)) {
            return $public;
        }

        // Fall back to the PC's Wi-Fi / LAN IPv4 address.
        $lanIp = self::detectLanIp();
        $port = (int) ($request?->getPort() ?: 8000);
        if (! in_array($port, [8000, 8001], true)) {
            $port = 8000;
        }

        return 'http://'.$lanIp.':'.$port;
    }

    public static function detectLanIp(): string
    {
        $serverAddr = (string) ($_SERVER['SERVER_ADDR'] ?? '');
        if ($serverAddr !== '' && ! str_starts_with($serverAddr, '127.') && $serverAddr !== '::1') {
            return $serverAddr;
        }

        $hostname = @gethostname();
        if ($hostname) {
            $ips = @gethostbynamel($hostname) ?: [];
            foreach ($ips as $ip) {
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && ! str_starts_with($ip, '127.') && ! str_starts_with($ip, '169.254.')) {
                    return $ip;
                }
            }
        }

        return '127.0.0.1';
    }

    private static function configuredHost(string $key): string
    {
        $public = rtrim((string) env($key, ''), '/');
        if ($public === '') {
            return '';
        }

        return strtolower((string) parse_url($public, PHP_URL_HOST));
    }

    private static function publicBase(string $key, string $local): string
    {
        $host = request()?->getHost();
        $public = rtrim((string) env($key, ''), '/');
        if ($public !== '' && $host && ! in_array($host, ['127.0.0.1', 'localhost'], true)) {
            return $public;
        }

        return $local;
    }

    private static function join(string $base, string $uri): string
    {
        if ($uri === '' || $uri === '/') {
            return $base.'/';
        }

        return $base.'/'.ltrim($uri, '/');
    }
}
