<?php
/**
 * USafeRemoteRequest.php - SSRF-resistant HTTP retrieval for user-supplied URLs.
 *
 * Only globally routable HTTP/HTTPS destinations are permitted. DNS answers are
 * validated and pinned for each request; redirects are handled and validated
 * one hop at a time.
 */
namespace hserv\utilities;

final class USafeRemoteRequest
{
    private const REDIRECT_CODES = array(301, 302, 303, 307, 308);

    /**
     * Fetch a public HTTP(S) URL.
     *
     * Options: head (bool), range (?string), timeout (int), headers (string[]),
     * max_bytes (?int), use_proxy (bool). Proxy use is rejected because a
     * proxy performs its own DNS resolution and defeats destination-IP pinning.
     *
     * @return array{data:string|false,type:string,status:int,error:string}
     */
    public static function fetch(string $url, array $options = array()): array
    {
        $head = !empty($options['head']);
        $range = $options['range'] ?? null;
        $timeout = max(1, intval($options['timeout'] ?? 10));
        $headers = is_array($options['headers'] ?? null) ? $options['headers'] : array();
        $maxBytes = isset($options['max_bytes']) ? max(1, intval($options['max_bytes'])) : null;

        if (!function_exists('curl_init')) {
            return self::failure('The cURL extension is unavailable');
        }
        if (!empty($options['use_proxy']) || (defined('HEURIST_HTTP_PROXY_ALWAYS_ACTIVE') && HEURIST_HTTP_PROXY_ALWAYS_ACTIVE)) {
            return self::failure('Safe remote URL retrieval cannot use an HTTP proxy without proxy-side SSRF protection');
        }

        $currentUrl = $url;
        for ($hop = 0; $hop <= 5; $hop++) {
            // Sanitize and validate the URL before it reaches cURL. Reject any input
            // changed by sanitization rather than silently changing the requested target.
            $sanitizedUrl = filter_var($currentUrl, FILTER_SANITIZE_URL);
            if (!is_string($sanitizedUrl) || $sanitizedUrl === '' || $sanitizedUrl !== $currentUrl) {
                return self::failure('URL contains invalid characters');
            }
            $currentUrl = $sanitizedUrl;
            $validatedUrl = filter_var($currentUrl, FILTER_VALIDATE_URL);
            if (!is_string($validatedUrl)) {
                return self::failure('URL is invalid');
            }
            $currentUrl = $validatedUrl;

            $parts = self::urlParts($currentUrl);
            if ($parts === null) {
                return self::failure('URL is invalid or does not use HTTP/HTTPS');
            }
            $addresses = self::resolvePublicAddresses($parts['host']);
            if (empty($addresses)) {
                return self::failure('Remote host does not resolve exclusively to public IP addresses');
            }

            $body = '';
            $location = '';
            $handle = curl_init($currentUrl);
            if ($handle === false) {
                return self::failure('Unable to initialise cURL');
            }

            $resolve = array();
            if (filter_var($parts['host'], FILTER_VALIDATE_IP) === false) {
                foreach ($addresses as $address) {
                    $resolveAddress = strpos($address, ':') !== false ? '[' . $address . ']' : $address;
                    $resolve[] = $parts['host'] . ':' . $parts['port'] . ':' . $resolveAddress;
                }
            }

            $curlOptions = array(
                CURLOPT_NOBODY => $head,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => min(5, $timeout),
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_USERAGENT => 'Heurist',
                CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_PROXY => '',
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_HEADERFUNCTION => static function($curl, string $header) use (&$location): int {
                    if (stripos($header, 'Location:') === 0) {
                        $location = trim(substr($header, 9));
                    }
                    return strlen($header);
                },
                CURLOPT_WRITEFUNCTION => static function($curl, string $chunk) use (&$body, $maxBytes): int {
                    if ($maxBytes !== null && strlen($body) + strlen($chunk) > $maxBytes) {
                        return 0;
                    }
                    $body .= $chunk;
                    return strlen($chunk);
                }
            );
            if (!empty($resolve)) {
                $curlOptions[CURLOPT_RESOLVE] = $resolve;
            }
            if ($range !== null && $range !== '') {
                $curlOptions[CURLOPT_RANGE] = $range;
            }
            if (!empty($headers)) {
                $curlOptions[CURLOPT_HTTPHEADER] = $headers;
            }
            if (!curl_setopt_array($handle, $curlOptions)) {
                curl_close($handle);
                return self::failure('Unable to configure secure cURL request');
            }
            curl_exec($handle);
            $curlError = curl_error($handle);
            $status = intval(curl_getinfo($handle, CURLINFO_RESPONSE_CODE));
            $type = (string)curl_getinfo($handle, CURLINFO_CONTENT_TYPE);
            curl_close($handle);

            if ($curlError !== '') {
                return self::failure($curlError, $status, $type);
            }

            if (!in_array($status, self::REDIRECT_CODES, true) || $location === '') {
                if ($status >= 400) {
                    return self::failure('HTTP response code: ' . $status, $status, $type);
                }
                return array('data' => $body, 'type' => $type, 'status' => $status, 'error' => '');
            }
            if ($hop === 5) {
                return self::failure('Too many redirects', $status, $type);
            }

            $nextUrl = self::resolveRedirect($currentUrl, $location);
            if ($nextUrl === null) {
                return self::failure('Invalid redirect URL', $status, $type);
            }
            // Never forward caller-supplied headers (which may contain credentials)
            // to a different origin.
            if (self::origin($currentUrl) !== self::origin($nextUrl)) {
                $headers = array();
            }
            $currentUrl = $nextUrl;
        }

        return self::failure('Too many redirects');
    }

    private static function failure(string $error, int $status = 0, string $type = ''): array
    {
        return array('data' => false, 'type' => $type, 'status' => $status, 'error' => $error);
    }

    /** @return array{scheme:string,host:string,port:int}|null */
    private static function urlParts(string $url): ?array
    {
        $parts = parse_url($url);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])
            || !in_array(strtolower($parts['scheme']), array('http', 'https'), true)
            || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }
        $host = trim((string)$parts['host'], '[]');
        if ($host === '' || strlen($host) > 253) {
            return null;
        }
        if (filter_var($host, FILTER_VALIDATE_IP) === false) {
            // Reject legacy numeric IPv4 forms and malformed DNS names.
            if (preg_match('/^(?:0x[0-9a-f]+|[0-9]+)(?:\\.(?:0x[0-9a-f]+|[0-9]+))*$/i', $host)
                || !preg_match('/^(?=.{1,253}$)[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*\\.?$/i', $host)) {
                return null;
            }
        }
        $scheme = strtolower($parts['scheme']);
        $port = intval($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
        if ($port < 1) {
            return null;
        }
        return array('scheme' => $scheme, 'host' => $host, 'port' => $port);
    }

    /** @return string[] */
    private static function resolvePublicAddresses(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return self::isPublicIp($host) ? array($host) : array();
        }
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        if (!is_array($records) || empty($records)) {
            return array();
        }
        $addresses = array();
        foreach ($records as $record) {
            $address = (string)($record['ip'] ?? $record['ipv6'] ?? '');
            if ($address === '') {
                continue;
            }
            if (!self::isPublicIp($address)) {
                return array();
            }
            $addresses[] = $address;
        }
        return array_values(array_unique($addresses));
    }

    /** True only for globally routable unicast addresses. */
    public static function isPublicIp(string $address): bool
    {
        $flags = FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE;
        if (filter_var($address, FILTER_VALIDATE_IP, $flags) === false) {
            return false;
        }
        $packed = @inet_pton($address);
        if ($packed === false) {
            return false;
        }
        if (strlen($packed) === 4) {
            $a = ord($packed[0]);
            $b = ord($packed[1]);
            $c = ord($packed[2]);

            // Non-global, shared, documentation, benchmarking and special-purpose IPv4 ranges.
            if ($a === 0 || $a === 10 || $a === 127 || $a >= 224
                || ($a === 100 && $b >= 64 && $b <= 127)
                || ($a === 169 && $b === 254)
                || ($a === 172 && $b >= 16 && $b <= 31)
                || ($a === 192 && (($b === 0 && ($c === 0 || $c === 2))
                    || ($b === 88 && $c === 99) || $b === 168))
                || ($a === 198 && ($b === 18 || $b === 19 || ($b === 51 && $c === 100)))
                || ($a === 203 && $b === 0 && $c === 113)) {
                return false;
            }
        } elseif (strlen($packed) === 16) {
            $first = ord($packed[0]);
            if ($first < 0x20 || $first > 0x3f) {
                return false;
            }
            // Exclude documentation, transition/tunnelling and special-purpose IPv6 ranges.
            if (substr($packed, 0, 2) === "\x20\x02" // 6to4
                || (substr($packed, 0, 2) === "\x20\x01" && ord($packed[2]) <= 0x01) // IETF special-purpose 2001::/23, including Teredo
                || substr($packed, 0, 4) === "\x20\x01\x0d\xb8" // documentation
                || (ord($packed[0]) === 0x3f && (ord($packed[1]) & 0xf0) === 0xf0) // 3fff::/20 documentation
                || substr($packed, 0, 12) === "\x00\x64\xff\x9b\x00\x00\x00\x00\x00\x00\x00\x00") {
                return false;
            }
        }
        return true;
    }

    private static function origin(string $url): string
    {
        $parts = self::urlParts($url);
        return $parts === null ? '' : $parts['scheme'] . '://' . strtolower($parts['host']) . ':' . $parts['port'];
    }

    private static function resolveRedirect(string $baseUrl, string $location): ?string
    {
        $location = trim($location);
        if ($location === '' || preg_match('/[\\r\\n]/', $location)) {
            return null;
        }
        if (preg_match('#^https?://#i', $location)) {
            return $location;
        }
        $base = parse_url($baseUrl);
        if (!is_array($base) || empty($base['scheme']) || empty($base['host'])) {
            return null;
        }
        $origin = strtolower($base['scheme']) . '://' . $base['host'];
        if (isset($base['port'])) {
            $origin .= ':' . $base['port'];
        }
        if (strpos($location, '//') === 0) {
            return strtolower($base['scheme']) . ':' . $location;
        }
        if (strpos($location, '#') === 0) {
            return $origin . (string)($base['path'] ?? '/') . (isset($base['query']) ? '?' . $base['query'] : '');
        }
        if (strpos($location, '?') === 0) {
            return $origin . (string)($base['path'] ?? '/') . $location;
        }
        $path = strpos($location, '/') === 0 ? $location : (
            substr((string)($base['path'] ?? '/'), 0, strrpos((string)($base['path'] ?? '/'), '/') === false
                ? 0 : strrpos((string)($base['path'] ?? '/'), '/') + 1) . $location
        );
        $query = '';
        $queryAt = strpos($path, '?');
        if ($queryAt !== false) {
            $query = substr($path, $queryAt);
            $path = substr($path, 0, $queryAt);
        }
        $segments = array();
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if ($segment === '..') {
                array_pop($segments);
            } else {
                $segments[] = $segment;
            }
        }
        return $origin . '/' . implode('/', $segments) . $query;
    }
}
