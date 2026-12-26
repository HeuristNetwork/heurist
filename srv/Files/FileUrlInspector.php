<?php
/**
* FileUrlInspector.php - What an external file URL is (port of legacy registerURL)
*
* Finds the registered file type and the extension (MIME type) of an external
* resource: YouTube, Vimeo and SoundCloud by their address, IIIF manifests and
* image services (canonical info.json), otherwise the Content-Type of a HEAD
* request or the extension in the address. Wikimedia and Nakala details of the
* legacy code are not ported yet (they use the HEAD request).
* Also checks local JSON files for IIIF (isIiif).
*
* @project     Heurist academic knowledge management system
* @package     Files
* @link        https://HeuristNetwork.org
* @copyright   (C) 2026 Heurist Network Association. All rights reserved.
* @license     https://www.gnu.org/licenses/gpl-3.0.txt GNU License 3.0
* @author      Artem Osmakov   <osmakov@gmail.com>
* @author      Ian Johnson     <ian.johnson.heurist@gmail.com>
* @since       8.0
*/

declare(strict_types=1);

namespace Heurist\Files;

/** Inspects external URLs and JSON content. */
final class FileUrlInspector
{
    /** Largest body read from a remote JSON (bytes). */
    private const MAX_BODY = 2097152;

    /** @var array<string,string> Known extension => MIME type. */
    private array $mimeTypes;

    /** @var callable(string,bool):array{status:int,type:string,body:string} */
    private $fetch;

    /**
     * @param array<string,string> $mimeTypes Known extension => MIME type (defFileExtToMimetype).
     * @param callable|null $fetch fn(url, headOnly) => {status, type, body}; null = curl.
     */
    public function __construct(array $mimeTypes, ?callable $fetch = null)
    {
        $this->mimeTypes = $mimeTypes;
        $this->fetch = $fetch ?? array(self::class, 'curlFetch');
    }

    /**
     * Registered file type and extension of a URL.
     *
     * @return array{url:string,source:string,ext:string,name:string,guessed:bool} source: external, iiif or
     *         iiif_image; name: the legacy ulf_OrigFileName of remote files (_remote, _iiif, _iiif_image);
     *         guessed: neither the address nor the server gave a known file type (ext is bin, 2026-10-27).
     */
    public function inspect(string $url): array
    {
        $url = trim($url);
        $lower = strtolower($url);
        foreach(array('youtube' => array('youtube.com/', 'youtu.be/'), 'vimeo' => array('vimeo.com/'),
            'soundcloud' => array('soundcloud.com/')) as $service => $hosts){
            foreach($hosts as $host){
                if(strpos($lower, $host) !== false){ return $this->result($url, 'external', $this->known($service)); }
            }
        }
        // an IIIF Image API request (.../full/!100,100/0/default.jpg): its image service, when it answers (2026-11-03)
        $service = self::iiifImageService($url);
        if($service !== null){
            $iiif = $this->remoteIiif($service.'/info.json');
            if($iiif !== null && $iiif['source'] === 'iiif_image'){ return $iiif; }
        }
        $ext = self::urlExtension($url);
        if($ext === 'json' || substr($lower, -10) === '/info.json'){
            $iiif = $this->remoteIiif($url);
            if($iiif !== null){ return $iiif; }
        }elseif(!in_array($ext, array('jpg', 'jpeg', 'png', 'gif', 'tif', 'tiff', 'pdf', 'zip'), true)
            && strpos($lower, '/full/') === false){
            // an IIIF image service given without info.json
            $iiif = $this->remoteIiif(rtrim($url, '/').'/info.json');
            if($iiif !== null && $iiif['source'] === 'iiif_image'){ return $iiif; }
        }
        $head = $this->call($url, true);
        $type = strtolower(trim(explode(';', $head['type'])[0]));
        if($type !== ''){
            if(in_array($type, array('application/json', 'application/ld+json'), true)){
                $iiif = $this->remoteIiif($url);
                if($iiif !== null){ return $iiif; }
                return $this->result($url, 'external', $this->known('json'));
            }
            $byType = array_keys($this->mimeTypes, $type, true);
            if(!empty($byType) && ($ext === '' || ($this->mimeTypes[$ext] ?? '') !== $type)){
                // image/jpeg: "jpeg" rather than the first of jpe, jpeg, jpg
                $subtype = substr($type, strpos($type, '/') + 1);
                return $this->result($url, 'external', in_array($subtype, $byType, true) ? $subtype : (string)$byType[0]);
            }
        }
        if(isset($this->mimeTypes[$ext])){ return $this->result($url, 'external', $ext); }
        return array('guessed' => true) + $this->result($url, 'external', $this->known('bin'));
    }

    /**
     * IIIF type of decoded JSON: iiif (manifest), iiif_image (image information) or null.
     */
    public static function iiifType(?array $json): ?string
    {
        if(!is_array($json)){ return null; }
        $type = (string)($json['@type'] ?? $json['type'] ?? '');
        if($type === 'sc:Manifest' || $type === 'Manifest'){ return 'iiif'; }
        $context = (string)json_encode($json['@context'] ?? '', JSON_UNESCAPED_SLASHES);
        $profile = (string)json_encode($json['profile'] ?? '', JSON_UNESCAPED_SLASHES);
        $id = $json['@id'] ?? $json['id'] ?? null;
        $isImage = strpos($context, 'iiif.io/api/image') !== false
            || in_array($type, array('iiif:Image', 'ImageService2', 'ImageService3'), true)
            || strpos($profile, 'iiif.io/api/image') !== false;
        if($id !== null && isset($json['width'], $json['height']) && $isImage){ return 'iiif_image'; }
        return null;
    }

    /** Lower-case extension of the path of a URL ('' when none). */
    public static function urlExtension(string $url): string
    {
        $path = (string)parse_url($url, PHP_URL_PATH);
        $base = basename($path);
        $dot = strrpos($base, '.');
        return $dot === false ? '' : strtolower(substr($base, $dot + 1));
    }

    /**
     * The image service of an IIIF Image API request URL ({service}/{region}/{size}/{rotation}/{quality}.{format}),
     * or null when the URL is not one.
     */
    public static function iiifImageService(string $url): ?string
    {
        $path = rawurldecode((string)preg_replace('/[?#].*$/', '', $url));
        $pattern = '~^(https?://.+?)/(?:full|square|\d+,\d+,\d+,\d+|pct:[\d.]+,[\d.]+,[\d.]+,[\d.]+)'
            .'/(?:full|max|\^?!?\d*,\d*|\^?!?\d+,|\^?pct:[\d.]+|\^?max)/!?\d+(?:\.\d+)?'
            .'/(?:default|color|gray|bitonal|native)\.(?:jpe?g|png|gif|tiff?|webp|jp2)$~i';
        return preg_match($pattern, $path, $match) ? $match[1] : null;
    }

    /** Result for a remote IIIF manifest or image service, or null. */
    private function remoteIiif(string $url): ?array
    {
        $response = $this->call($url, false);
        if($response['status'] < 200 || $response['status'] >= 300){ return null; }
        $json = json_decode($response['body'], true);
        $type = self::iiifType(is_array($json) ? $json : null);
        if($type === null){ return null; }
        if($type === 'iiif_image'){
            $id = rtrim((string)($json['@id'] ?? $json['id']), '/');
            return $this->result($id.'/info.json', 'iiif_image', $this->known('json'));
        }
        return $this->result($url, 'iiif', $this->known('json'));
    }

    private function result(string $url, string $source, string $ext): array
    {
        $names = array('external' => '_remote', 'iiif' => '_iiif', 'iiif_image' => '_iiif_image');
        return array('url' => $url, 'source' => $source, 'ext' => $ext, 'name' => $names[$source], 'guessed' => false);
    }

    /** The extension when this database knows it, else bin (or the first known extension). */
    private function known(string $ext): string
    {
        if(isset($this->mimeTypes[$ext])){ return $ext; }
        return isset($this->mimeTypes['bin']) ? 'bin' : (string)(array_key_first($this->mimeTypes) ?? $ext);
    }

    private function call(string $url, bool $headOnly): array
    {
        if(!preg_match('#^https?://#i', $url)){ return array('status' => 0, 'type' => '', 'body' => ''); }
        try{
            $response = ($this->fetch)($url, $headOnly);
        }catch(\Throwable $e){
            return array('status' => 0, 'type' => '', 'body' => '');
        }
        return array('status' => intval($response['status'] ?? 0), 'type' => (string)($response['type'] ?? ''),
            'body' => (string)($response['body'] ?? ''));
    }

    /**
     * Default fetch: only public destinations, pinned DNS, and manually validated redirects.
     * Each redirect is resolved and checked independently; cURL never follows it itself.
     */
    public static function curlFetch(string $url, bool $headOnly): array
    {
        if(!function_exists('curl_init')){ return array('status' => 0, 'type' => '', 'body' => ''); }

        $currentUrl = $url;
        for($redirects = 0; $redirects <= 5; $redirects++){
            $parts = self::safeUrlParts($currentUrl);
            if($parts === null){ return array('status' => 0, 'type' => '', 'body' => ''); }

            $addresses = self::publicAddresses($parts['host']);
            if(empty($addresses)){ return array('status' => 0, 'type' => '', 'body' => ''); }

            $body = '';
            $location = '';
            $handle = curl_init($currentUrl);
            if($handle === false){ return array('status' => 0, 'type' => '', 'body' => ''); }

            $resolve = array();
            if(!filter_var($parts['host'], FILTER_VALIDATE_IP)){
                $address = $addresses[0];
                $resolveAddress = strpos($address, ':') !== false ? '['.$address.']' : $address;
                $resolve[] = $parts['host'].':'.$parts['port'].':'.$resolveAddress;
            }

            curl_setopt_array($handle, array(
                CURLOPT_NOBODY => $headOnly,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT => 10,
                CURLOPT_USERAGENT => 'Heurist',
                CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_PROXY => '',
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_RESOLVE => $resolve,
                CURLOPT_HEADERFUNCTION => static function($curl, string $header) use (&$location): int {
                    if(stripos($header, 'Location:') === 0){
                        $location = trim(substr($header, 9));
                    }
                    return strlen($header);
                },
                CURLOPT_WRITEFUNCTION => static function($curl, string $data) use (&$body): int {
                    if(strlen($body) + strlen($data) > self::MAX_BODY){ return 0; }
                    $body .= $data;
                    return strlen($data);
                }
            ));

            curl_exec($handle);
            $status = intval(curl_getinfo($handle, CURLINFO_RESPONSE_CODE));
            $type = (string)curl_getinfo($handle, CURLINFO_CONTENT_TYPE);
            unset($handle); // freed with the object (curl_close does nothing since PHP 8)

            if(!in_array($status, array(301, 302, 303, 307, 308), true) || $location === ''){
                return array('status' => $status, 'type' => $type, 'body' => $body);
            }
            if($redirects === 5){
                return array('status' => $status, 'type' => $type, 'body' => $body);
            }

            $nextUrl = self::redirectUrl($currentUrl, $location);
            if($nextUrl === null){ return array('status' => 0, 'type' => '', 'body' => ''); }
            $currentUrl = $nextUrl;
        }

        return array('status' => 0, 'type' => '', 'body' => '');
    }

    /**
     * Parse and constrain an HTTP URL before resolving or connecting to it.
     *
     * @return array{host:string,port:int}|null
     */
    private static function safeUrlParts(string $url): ?array
    {
        $parts = parse_url($url);
        if(!is_array($parts) || !isset($parts['scheme'], $parts['host'])
            || !in_array(strtolower($parts['scheme']), array('http', 'https'), true)
            || isset($parts['user']) || isset($parts['pass'])){
            return null;
        }

        $host = trim((string)$parts['host'], '[]');
        if($host === '' || strlen($host) > 253){ return null; }

        if(filter_var($host, FILTER_VALIDATE_IP) === false){
            // Reject non-canonical numeric IPv4 forms (integer, octal or hexadecimal hosts).
            if(preg_match('/^(?:0x[0-9a-f]+|[0-9]+)(?:\\.(?:0x[0-9a-f]+|[0-9]+))*$/i', $host)
                || !preg_match('/^(?=.{1,253}$)[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*\\.?$/i', $host)){
                return null;
            }
        }

        $port = intval($parts['port'] ?? (strtolower($parts['scheme']) === 'https' ? 443 : 80));
        if($port < 1 || $port > 65535){ return null; }
        return array('host' => $host, 'port' => $port);
    }

    /**
     * Resolve every address and fail closed if any answer is not globally routable.
     * The selected address is subsequently pinned with CURLOPT_RESOLVE to prevent DNS rebinding.
     *
     * @return string[] Public IPv4/IPv6 addresses, or an empty array on any failure.
     */
    private static function publicAddresses(string $host): array
    {
        if(filter_var($host, FILTER_VALIDATE_IP) !== false){
            return self::isPublicIp($host) ? array($host) : array();
        }

        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        if(!is_array($records) || empty($records)){ return array(); }

        $addresses = array();
        foreach($records as $record){
            $address = (string)($record['ip'] ?? $record['ipv6'] ?? '');
            if($address === ''){ continue; }
            if(!self::isPublicIp($address)){ return array(); }
            $addresses[] = $address;
        }
        return array_values(array_unique($addresses));
    }

    /** True only for globally routable unicast addresses. */
    public static function isPublicIp(string $address): bool
    {
        $flags = FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE;
        if(filter_var($address, FILTER_VALIDATE_IP, $flags) === false){ return false; }

        $packed = @inet_pton($address);
        if($packed === false){ return false; }
        if(strlen($packed) === 16){
            // Global unicast IPv6 is currently within 2000::/3. Exclude transition
            // mechanisms that can encode or tunnel to otherwise blocked IPv4 ranges.
            $first = ord($packed[0]);
            if($first < 0x20 || $first > 0x3f){ return false; }
            if(substr($packed, 0, 2) === "\x20\x02" // 6to4
                || substr($packed, 0, 4) === "\x20\x01\x00\x00" // Teredo
                || substr($packed, 0, 12) === "\x00\x64\xff\x9b\x00\x00\x00\x00\x00\x00\x00\x00"){
                return false;
            }
        }
        return true;
    }

    /** Resolve an HTTP Location header, including relative references, against the current URL. */
    private static function redirectUrl(string $baseUrl, string $location): ?string
    {
        $location = trim($location);
        if($location === '' || preg_match('/[\\r\\n]/', $location)){ return null; }
        if(preg_match('#^https?://#i', $location)){ return $location; }

        $base = parse_url($baseUrl);
        if(!is_array($base) || empty($base['scheme']) || empty($base['host'])){ return null; }
        $origin = strtolower($base['scheme']).'://'.$base['host'];
        if(isset($base['port'])){ $origin .= ':'.$base['port']; }
        if(strpos($location, '//') === 0){ return strtolower($base['scheme']).':'.$location; }
        if(strpos($location, '#') === 0){
            $path = (string)($base['path'] ?? '/');
            $query = isset($base['query']) ? '?'.$base['query'] : '';
            return $origin.$path.$query;
        }
        if(strpos($location, '?') === 0){
            return $origin.(string)($base['path'] ?? '/').$location;
        }
        if(strpos($location, '/') === 0){
            $path = $location;
        }else{
            $basePath = (string)($base['path'] ?? '/');
            $directory = substr($basePath, 0, strrpos($basePath, '/') === false ? 0 : strrpos($basePath, '/') + 1);
            $path = $directory.$location;
        }

        // Remove dot segments without decoding path bytes or changing the query string.
        $query = '';
        $queryAt = strpos($path, '?');
        if($queryAt !== false){ $query = substr($path, $queryAt); $path = substr($path, 0, $queryAt); }
        $segments = array();
        foreach(explode('/', $path) as $segment){
            if($segment === '' || $segment === '.'){ continue; }
            if($segment === '..'){ array_pop($segments); }
            else{ $segments[] = $segment; }
        }
        return $origin.'/'.implode('/', $segments).$query;
    }
}
