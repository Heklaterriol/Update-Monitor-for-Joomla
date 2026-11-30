<?php

namespace Custom\Component\UpdateMonitor\Administrator\Service;

\defined('_JEXEC') or die;

use Joomla\CMS\Http\HttpFactory;
use Joomla\CMS\Language\Text;

/**
 * Security metadata handling.
 * Source: <security><item> entries (optionally with a severity attribute) in the extension's changelog XML.
 * "unknown" = security update without a severity level.
 */
final class Severity
{
    private const RANK = ['' => 0, 'unknown' => 1, 'low' => 2, 'medium' => 3, 'high' => 4, 'critical' => 5];

    private const COLORS = ['critical' => '#b00020', 'high' => '#e65100', 'medium' => '#f9a825', 'low' => '#607d8b', 'unknown' => '#424242'];

    public static function rank(string $s): int
    {
        return self::RANK[$s] ?? 0;
    }

    public static function max(string $a, string $b): string
    {
        return self::rank($a) >= self::rank($b) ? $a : $b;
    }

    public static function normalize(string $raw): string
    {
        $map = [
            'critical' => 'critical', 'kritisch' => 'critical',
            'high' => 'high', 'hoch' => 'high', 'important' => 'high',
            'medium' => 'medium', 'moderate' => 'medium', 'mittel' => 'medium',
            'low' => 'low', 'niedrig' => 'low', 'gering' => 'low',
        ];

        return $map[strtolower(trim($raw))] ?? '';
    }

    public static function label(string $s): string
    {
        return $s === '' ? '–' : Text::_('COM_UPDATEMONITOR_SEVERITY_' . strtoupper($s));
    }

    public static function badge(string $s): string
    {
        $cls = ['critical' => 'bg-danger', 'high' => 'bg-warning text-dark', 'medium' => 'bg-info text-dark', 'low' => 'bg-secondary', 'unknown' => 'bg-dark'];

        if ($s === '') {
            return '<span class="text-muted">–</span>';
        }

        return '<span class="badge ' . ($cls[$s] ?? 'bg-secondary') . '">' . htmlspecialchars(self::label($s), ENT_QUOTES, 'UTF-8') . '</span>';
    }

    public static function emailBadge(string $s): string
    {
        if ($s === '') {
            return '–';
        }

        return '<span style="background:' . (self::COLORS[$s] ?? '#607d8b') . ';color:#fff;padding:2px 8px;border-radius:10px;font-size:12px">'
            . htmlspecialchars(self::label($s), ENT_QUOTES, 'UTF-8') . '</span>';
    }

    /** Deadline (unix time) after which no more changelogs are fetched in this run; 0 = unlimited. */
    public static int $deadline = 0;

    /**
     * Only plain http(s) URLs are accepted: no other schemes (javascript:, data:, file: ...), no user info
     * (user:pass@ / spoofed hosts), no control characters, at most 1024 characters.
     */
    public static function safeUrl(string $url): string
    {
        $url = trim($url);

        if ($url === '' || \strlen($url) > 1024 || !preg_match('#^https?://#i', $url) || !filter_var($url, FILTER_VALIDATE_URL)) {
            return '';
        }

        // characters that could break out of an HTML attribute or a script context are never valid here
        if (preg_match('/["\'<>`\\\\\s]/', $url)) {
            return '';
        }

        $parts = parse_url($url);

        if ($parts === false || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return '';
        }

        return $url;
    }

    /** Removes control and bidirectional-override characters from remote text and limits its length. */
    public static function cleanText(string $text, int $max = 255): string
    {
        $text = preg_replace('/[\x00-\x1F\x7F\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{FEFF}]+/u', ' ', $text) ?? '';
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');

        return mb_substr($text, 0, $max);
    }

    /** True only for globally routable addresses. Also rejects IPv4-in-IPv6 forms, NAT64, 6to4, Teredo and shared/test ranges. */
    public static function isPublicIp(string $ip): bool
    {
        $packed = @inet_pton($ip);

        if ($packed === false) {
            return false;
        }

        if (\strlen($packed) === 16) {
            $hex = bin2hex($packed);

            // ::/96 (incl. ::1), ::ffff:0:0/96 (IPv4-mapped), 64:ff9b::/96 (NAT64), 2002::/16 (6to4), 2001::/32 (Teredo)
            foreach (['000000000000000000000000', '00000000000000000000ffff', '0064ff9b', '2002', '20010000'] as $prefix) {
                if (str_starts_with($hex, $prefix)) {
                    return false;
                }
            }
        } else {
            $long = ip2long($ip);

            if ($long === false) {
                return false;
            }

            // shared address space (carrier-grade NAT, some cloud metadata), IETF protocol, benchmarking, documentation ranges
            foreach ([['100.64.0.0', 10], ['192.0.0.0', 24], ['192.0.2.0', 24], ['198.18.0.0', 15], ['198.51.100.0', 24], ['203.0.113.0', 24]] as [$net, $bits]) {
                $mask = ~((1 << (32 - $bits)) - 1) & 0xFFFFFFFF;

                if (($long & $mask) === (ip2long($net) & $mask)) {
                    return false;
                }
            }
        }

        return (bool) filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
    }

    /** SSRF guard: the host must resolve to public addresses only. */
    public static function isPublicHost(string $url): bool
    {
        $host = trim((string) parse_url($url, PHP_URL_HOST), '[]');

        if ($host === '') {
            return false;
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $ips = [$host];
        } else {
            $ips = gethostbynamel($host) ?: [];

            foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $rec) {
                $ips[] = $rec['ipv6'] ?? '';
            }
        }

        $ips = array_filter($ips);

        if (!$ips) {
            return false;
        }

        foreach ($ips as $ip) {
            if (!self::isPublicIp((string) $ip)) {
                return false;
            }
        }

        return true;
    }

    /** GET with manual redirect handling so that every hop is validated (max 3 redirects, size and time limited). */
    public static function download(string $url, int $maxBytes = 1048576, int $timeout = 10): ?string
    {
        $http = HttpFactory::getHttp(['follow_location' => false]);

        for ($hop = 0; $hop <= 3; $hop++) {
            $url = self::safeUrl($url);

            if ($url === '' || !self::isPublicHost($url)) {
                return null;
            }

            $response = $http->get($url, [], $timeout);
            $code     = $response->getStatusCode();

            if (\in_array($code, [301, 302, 303, 307, 308], true)) {
                $next = trim($response->getHeaderLine('Location'));

                if ($next !== '' && $next[0] === '/') {
                    $next = parse_url($url, PHP_URL_SCHEME) . '://' . parse_url($url, PHP_URL_HOST) . $next;
                }

                $url = $next;
                continue;
            }

            $body = (string) $response->getBody();

            return ($code === 200 && $body !== '' && \strlen($body) <= $maxBytes) ? $body : null;
        }

        return null;
    }

    /**
     * @return array{severity:string, items:array<int,array{text:string,severity:string}>}|null  null = fetch/parse failed
     */
    public static function fetch(string $url, string $version): ?array
    {
        if (self::$deadline > 0 && time() > self::$deadline) {
            return null;
        }

        try {
            $body = self::download($url);

            // Changelogs never need a DTD: reject documents declaring one (entity expansion tricks)
            if ($body === null || stripos($body, '<!DOCTYPE') !== false || stripos($body, '<!ENTITY') !== false) {
                return null;
            }

            $prev = libxml_use_internal_errors(true);
            $xml  = simplexml_load_string($body, \SimpleXMLElement::class, LIBXML_NONET);
            libxml_clear_errors();
            libxml_use_internal_errors($prev);

            if (!$xml) {
                return null;
            }

            $items = [];
            $max   = '';

            foreach ($xml->changelog as $entry) {
                if (trim((string) $entry->version) !== $version) {
                    continue;
                }

                foreach ($entry->security as $section) {
                    $sectionSev = self::normalize((string) ($section['severity'] ?? ''));
                    $nodes      = $section->item ? iterator_to_array($section->item, false) : [];

                    if (!$nodes && trim((string) $section) !== '') {
                        $nodes = [$section];
                    }

                    foreach ($nodes as $node) {
                        if (\count($items) >= 20) {
                            break;
                        }

                        $text = self::cleanText((string) $node, 500);
                        $sev  = self::normalize((string) ($node['severity'] ?? '')) ?: $sectionSev;

                        if ($sev === '' && preg_match('/\b(critical|high|medium|moderate|low|kritisch|hoch|mittel|niedrig)\b/i', $text, $m)) {
                            $sev = self::normalize($m[1]);
                        }

                        $items[] = ['text' => $text, 'severity' => $sev];
                        $max     = self::max($max, $sev !== '' ? $sev : 'unknown');
                    }
                }
            }

            return ['severity' => $max, 'items' => $items];
        } catch (\Throwable $e) {
            return null;
        }
    }
}
