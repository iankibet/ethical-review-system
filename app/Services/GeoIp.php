<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class GeoIp
{
    /**
     * Country headers added by common CDNs / edge proxies. Clients can send these
     * too, so they are only trustworthy behind that proxy — fine for an audit-log
     * hint, never for access control.
     */
    private const COUNTRY_HEADERS = [
        'CF-IPCountry',
        'CloudFront-Viewer-Country',
        'X-Vercel-IP-Country',
        'X-Country-Code',
    ];

    /** Placeholder codes proxies use for unknown / Tor traffic. */
    private const UNKNOWN_CODES = ['XX', 'T1', 'ZZ'];

    public function fromRequest(?Request $request): ?string
    {
        if (! $request) {
            return null;
        }

        foreach (self::COUNTRY_HEADERS as $header) {
            if ($code = $this->normalize($request->header($header))) {
                return $code;
            }
        }

        return null;
    }

    /**
     * Opt-in lookup for IPs with no stored country. Disabled unless
     * GEOIP_LOOKUP_URL is set (e.g. "https://geo.example.com/{ip}"); the JSON
     * field holding the ISO code is GEOIP_COUNTRY_FIELD (dot notation).
     */
    public function lookup(?string $ip): ?string
    {
        $url = config('services.geoip.lookup_url');

        if (! $url || ! $this->isPublic($ip)) {
            return null;
        }

        return Cache::remember("geoip:{$ip}", now()->addDays(30), function () use ($url, $ip) {
            try {
                $response = Http::timeout(3)->acceptJson()->get(str_replace('{ip}', urlencode($ip), $url));
            } catch (ConnectionException) {
                return null;
            }

            return $response->successful()
                ? $this->normalize(data_get($response->json(), config('services.geoip.country_field')))
                : null;
        });
    }

    public function isPublic(?string $ip): bool
    {
        return $ip !== null
            && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }

    private function normalize(mixed $code): ?string
    {
        $code = strtoupper(trim((string) $code));

        return preg_match('/^[A-Z]{2}$/', $code) && ! in_array($code, self::UNKNOWN_CODES, true)
            ? $code
            : null;
    }
}
