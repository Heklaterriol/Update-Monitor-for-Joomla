<?php

namespace Custom\Component\UpdateMonitor\Administrator\Service;

\defined('_JEXEC') or die;

use Joomla\CMS\Extension\ExtensionHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\Database\ParameterType;
use Joomla\Registry\Registry;

/**
 * Security findings that do not depend on a pending update:
 *  - vel       installed extensions listed in the Joomla Vulnerable Extensions List (VEL)
 *  - eol       PHP, database server and Joomla versions at or near end of life
 *  - disabled  disabled extensions that have a pending update
 *  - nosrc / srvoff / stale   extensions Joomla cannot check for updates ("blind spots")
 *
 * Each finding: key, kind, severity, title, detail, url.
 */
final class Findings
{
    private const VEL_URL       = 'https://extensions.joomla.org/index.php?option=com_vel&format=json';
    private const VEL_RECHECK   = 21600;   // 6 hours
    private const EOL_RECHECK   = 86400;   // 24 hours
    private const CORE_ID_LIMIT = 10000;   // Joomla core extensions have ids below 10000

    private ?array $installed = null;

    public function __construct(private Store $store, private Registry $params)
    {
    }

    /** Kinds that are information about update sources, not security warnings. */
    public static function isInfoKind(string $kind): bool
    {
        return \in_array($kind, ['nosrc', 'srvoff', 'stale'], true);
    }

    /** @return array<int,array<string,string>> */
    public function collect(): array
    {
        $all   = [];
        $steps = [
            'check_vel'        => 'vel',
            'check_platform'   => 'platform',
            'check_blindspots' => 'blindSpots',
            'check_disabled'   => 'disabledOutdated',
        ];

        foreach ($steps as $option => $method) {
            if (!$this->params->get($option, 1)) {
                continue;
            }

            try {
                $all = array_merge($all, $this->$method());
            } catch (\Throwable $e) {
                $this->store->log('security', sprintf("Security check '%s' failed: %s", $method, $e->getMessage()), 'warning');
            }
        }

        usort($all, static fn ($a, $b) => Severity::rank($b['severity']) <=> Severity::rank($a['severity']));

        return $all;
    }

    private function f(string $key, string $kind, string $severity, string $title, string $detail, string $url = ''): array
    {
        return [
            'key'      => $key,
            'kind'     => $kind,
            'severity' => $severity,
            'title'    => $title,
            'detail'   => $detail,
            'url'      => Severity::safeUrl($url),
        ];
    }

    private function norm(string $s): string
    {
        return (string) preg_replace('/[^a-z0-9]+/', '', strtolower($s));
    }

    // ------------------------------------------------------------------ installed extensions

    /** Third-party extensions (id >= 10000). Extensions inside a package are skipped by the callers that need that. */
    private function installed(): array
    {
        if ($this->installed !== null) {
            return $this->installed;
        }

        $db = $this->store->db;
        $q  = $db->getQuery(true)
            ->select($db->quoteName(['extension_id', 'name', 'type', 'element', 'folder', 'client_id', 'protected', 'enabled', 'package_id', 'manifest_cache']))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('extension_id') . ' >= ' . self::CORE_ID_LIMIT)
            ->whereIn($db->quoteName('type'), ['component', 'module', 'plugin', 'template', 'library', 'package'], ParameterType::STRING);

        $this->installed = [];

        foreach ($db->setQuery($q)->loadAssocList() as $r) {
            $m = json_decode((string) $r['manifest_cache'], true) ?: [];

            // Joomla adds core extensions with ids above 10000 in later releases, so the id alone is not enough
            if ($this->isCore($r, $m)) {
                continue;
            }

            $element = (string) $r['element'];

            $this->installed[] = [
                'extension_id' => (int) $r['extension_id'],
                'name'         => (string) ($m['name'] ?? $r['name']),
                'type'         => (string) $r['type'],
                'element'      => $element,
                'folder'       => (string) $r['folder'],
                'enabled'      => (int) $r['enabled'],
                'package_id'   => (int) $r['package_id'],
                'author'       => (string) ($m['author'] ?? ''),
                'version'      => (string) ($m['version'] ?? ''),
                'elementNorm'  => $this->norm((string) preg_replace('/^(com|mod|plg|tpl|lib|pkg)_/', '', $element)),
            ];
        }

        return $this->installed;
    }

    /** Joomla's own extensions: protected flag, author "Joomla! Project", or Joomla's list of core extensions. */
    private function isCore(array $r, array $manifest): bool
    {
        if ((int) ($r['protected'] ?? 0) === 1) {
            return true;
        }

        $author = (string) ($manifest['author'] ?? '');

        if (stripos($author, 'Joomla! Project') !== false || stripos($author, 'Open Source Matters') !== false) {
            return true;
        }

        if (class_exists(ExtensionHelper::class) && method_exists(ExtensionHelper::class, 'checkIfCoreExtension')) {
            try {
                $type = (string) ($r['type'] ?? '');

                return (bool) ExtensionHelper::checkIfCoreExtension($type, (string) ($r['element'] ?? ''), (int) ($r['client_id'] ?? 0), $type === 'plugin' ? (string) ($r['folder'] ?? '') : null);
            } catch (\Throwable $e) {
                return false;
            }
        }

        return false;
    }

    /** Readable name (manifest names are often language keys). */
    private function label(array $e): string
    {
        return ExtensionName::label($e['name'], $e['type'], $e['element'], $e['folder'], 0);
    }

    // ------------------------------------------------------------------ 1. Vulnerable Extensions List

    /** Change when the matching rules change: cached results are then recomputed. */
    private const VEL_LOGIC = '2';

    /** Extension types that stand for a whole product. Plugins and modules of a package are covered by the package. */
    private const PRIMARY_TYPES = ['component', 'package', 'library', 'module', 'template'];

    private const TYPE_ORDER = ['component' => 0, 'package' => 1, 'library' => 2, 'module' => 3, 'template' => 4, 'plugin' => 5];

    private function vel(): array
    {
        $installed = $this->installed();
        $instHash  = sha1((string) json_encode([self::VEL_LOGIC, array_map(static fn ($r) => [$r['extension_id'], $r['version']], $installed)]));
        $cached    = json_decode($this->store->getState('vel_matches', 'null'), true);
        $last      = (int) $this->store->getState('vel_checked', '0');
        $instSame  = $this->store->getState('vel_inst') === $instHash;

        if ($cached === null || !$instSame || (time() - $last) > self::VEL_RECHECK) {
            $verify   = $this->velVerify();
            $feedSame = $verify !== '' && $verify === $this->store->getState('vel_hash');

            if ($cached === null || !$instSame || !$feedSame) {
                $feed = $this->velFeed();

                if ($feed !== null) {
                    $cached = $this->matchVel($feed, $installed);
                    $this->store->setState('vel_matches', (string) json_encode($cached, JSON_UNESCAPED_UNICODE));
                    $this->store->setState('vel_hash', $verify);
                    $this->store->setState('vel_inst', $instHash);
                } else {
                    $this->store->log('security', 'Vulnerable Extensions List could not be downloaded; using the last known result.', 'warning');
                }
            }

            $this->store->setState('vel_checked', (string) time());
        }

        $out = [];

        $showMaybe = (bool) $this->params->get('show_vel_maybe', 0);

        foreach ($cached ?: [] as $m) {
            // entries without a clear version range cannot be judged; listing them is optional to avoid false alarms
            if (($m['kind'] ?? 'vel') === 'velmaybe' && !$showMaybe) {
                continue;
            }

            $out[] = $this->velFinding($m);
        }

        return $out;
    }

    private function velVerify(): string
    {
        $body = Severity::download(self::VEL_URL . '&task=verify', 65536, 15);
        $json = $body !== null ? json_decode($body, true) : null;

        return \is_array($json) && \is_string($json['data'] ?? null) ? $json['data'] : '';
    }

    private function velFeed(): ?array
    {
        $body = Severity::download(self::VEL_URL, 8388608, 30);
        $json = $body !== null ? json_decode($body, true) : null;

        if (!\is_array($json)) {
            return null;
        }

        $items = $json['data']['items'] ?? $json['items'] ?? null;

        return \is_array($items) ? $items : null;
    }

    /** "3.0.7" or "v3.0.7" -> "3.0.7"; anything else ("<=2.1", "pre version 12.00", "") -> "". */
    private static function plain(string $v): string
    {
        $v = trim($v);

        return preg_match('/^v?\d+(?:\.\d+)*$/i', $v) ? ltrim($v, 'vV') : '';
    }

    /**
     * Is the installed version affected by a list entry?
     * "unclear" whenever the entry or the installed version does not allow a safe decision.
     *
     * @return string affected|clear|unclear
     */
    private function velVerdict(int $status, string $installed, string $start, string $vulnerable, string $patch): string
    {
        $inst = self::plain($installed);

        if ($inst === '') {
            return 'unclear';
        }

        $start      = trim($start);
        $vulnerable = trim($vulnerable);
        $patch      = trim($patch);

        if ($start !== '') {
            if (self::plain($start) === '') {
                return 'unclear';
            }

            if (version_compare($inst, self::plain($start), '<')) {
                return 'clear';
            }
        }

        // a patched version is known: everything older is affected, everything from there on is not
        if ($patch !== '') {
            return self::plain($patch) === '' ? 'unclear' : (version_compare($inst, self::plain($patch), '<') ? 'affected' : 'clear');
        }

        if ($status === 2) {
            return 'clear';
        }

        // live entry without patch: affected up to the most recent version known to be vulnerable
        if ($vulnerable === '' || self::plain($vulnerable) === '') {
            return 'unclear';
        }

        return version_compare($inst, self::plain($vulnerable), '<=') ? 'affected' : 'clear';
    }

    /**
     * One record per list entry. An entry that fits several installed extensions (a component and its package,
     * for example) is reported once, for the extension that stands for the product.
     *
     * @return array<int,array<string,mixed>>
     */
    private function matchVel(array $items, array $installed): array
    {
        $cands = [];

        foreach ($installed as $e) {
            // plugins and modules inside a package carry their own version numbers; the package represents them
            if ((int) $e['package_id'] > 0 && \in_array($e['type'], ['plugin', 'module'], true)) {
                continue;
            }

            $e['nameNorm']  = $this->norm($e['name']);
            $e['labelNorm'] = $this->norm($this->label($e));
            $cands[]        = $e;
        }

        $records = [];

        foreach ($items as $it) {
            $status = (int) ($it['status'] ?? 0);

            if ($status !== 1 && $status !== 2) {
                continue;
            }

            $inst = $it['install_data'] ?? [];

            if (\is_string($inst)) {
                $inst = json_decode($inst, true) ?: [];
            }

            $inst      = \is_array($inst) ? $inst : [];
            $fname     = $this->norm((string) ($inst['name'] ?? ''));
            $ftype     = strtolower((string) ($inst['type'] ?? ''));
            $ffile     = $this->norm((string) ($inst['filename'] ?? ''));
            $fgroup    = $this->norm((string) ($inst['group'] ?? ''));
            $fauthor   = $this->norm((string) ($inst['author'] ?? ''));
            $titleName = $this->norm(trim(explode(',', (string) ($it['title'] ?? ''))[0]));
            $start     = (string) ($it['start_version'] ?? '');
            $vulnerable = (string) ($it['vulnerable_version'] ?? '');
            $patch     = (string) ($it['patch_version'] ?? '');
            $hits      = [];

            foreach ($cands as $e) {
                $tier   = '';
                $typeOk = $ftype === '' || $ftype === $e['type'];
                $byName = $fname !== '' && ($fname === $e['nameNorm'] || $fname === $e['labelNorm']);
                $byFile = $ffile !== '' && $ffile === $e['elementNorm'] && ($fgroup === '' || $fgroup === $this->norm($e['folder']));

                if ($typeOk && ($byName || $byFile)) {
                    $eauthor = $this->norm($e['author']);

                    if ($fauthor !== '' && $eauthor !== '' && $fauthor !== $eauthor) {
                        continue;
                    }

                    $tier = 'strong';
                } elseif ($titleName !== '' && ($titleName === $e['nameNorm'] || $titleName === $e['labelNorm'])) {
                    $tier = 'name';
                } else {
                    continue;
                }

                $verdict = $this->velVerdict($status, $e['version'], $start, $vulnerable, $patch);

                if ($verdict === 'clear') {
                    continue;
                }

                $hits[] = ['e' => $e, 'tier' => $tier, 'verdict' => $verdict];
            }

            if (!$hits) {
                continue;
            }

            usort($hits, static fn ($a, $b) => [$a['verdict'] === 'affected' ? 0 : 1, ['strong' => 0, 'name' => 1][$a['tier']], self::TYPE_ORDER[$a['e']['type']] ?? 9]
                <=> [$b['verdict'] === 'affected' ? 0 : 1, ['strong' => 0, 'name' => 1][$b['tier']], self::TYPE_ORDER[$b['e']['type']] ?? 9]);

            $best = $hits[0];
            $e    = $best['e'];
            $kind = $best['verdict'] === 'affected' ? 'vel' : 'velmaybe';
            $risk = Severity::normalize((string) ($it['risk_level'] ?? $it['risk'] ?? ''));

            if ($kind === 'velmaybe') {
                $risk = 'low';
            } elseif ($risk === '') {
                $risk = $status === 1 ? 'high' : 'medium';
            }

            $records[] = [
                'id'         => (string) ($it['id'] ?? ''),
                'ext_id'     => $e['extension_id'],
                'name'       => $this->label($e),
                'installed'  => $e['version'],
                'status'     => $status,
                'kind'       => $kind,
                'risk'       => $risk,
                'tier'       => $best['tier'],
                'entry'      => Severity::cleanText((string) ($it['title'] ?? ''), 200),
                'patch'      => trim($patch),
                'vulnerable' => trim($vulnerable),
                'cve'        => Severity::cleanText((string) ($it['cve_id'] ?? ''), 120),
                'url'        => (string) (($it['update_notice'] ?? '') ?: ($it['jed'] ?? '')),
                'also'       => array_values(array_unique(array_map(fn ($h) => $this->label($h['e']), \array_slice($hits, 1, 3)))),
            ];
        }

        return $records;
    }

    private function velFinding(array $m): array
    {
        $kind = $m['kind'] ?? 'vel';

        if ($kind === 'velmaybe') {
            $detail = Text::_('COM_UPDATEMONITOR_F_VEL_MAYBE');
        } elseif ($m['status'] === 2 || $m['patch'] !== '') {
            $detail = Text::sprintf('COM_UPDATEMONITOR_F_VEL_RESOLVED', $m['patch']);
        } else {
            $detail = Text::_('COM_UPDATEMONITOR_F_VEL_LIVE_NOPATCH');
        }

        if (($m['entry'] ?? '') !== '') {
            $detail .= ' ' . Text::sprintf('COM_UPDATEMONITOR_F_VEL_ENTRY', $m['entry']);
        }

        if ($m['cve'] !== '') {
            $detail .= ' ' . Text::sprintf('COM_UPDATEMONITOR_F_VEL_CVE', $m['cve']);
        }

        if (($m['tier'] ?? 'strong') !== 'strong') {
            $detail .= ' ' . Text::_('COM_UPDATEMONITOR_F_VEL_BYNAME');
        }

        if (!empty($m['also'])) {
            $detail .= ' ' . Text::sprintf('COM_UPDATEMONITOR_F_VEL_ALSO', implode(', ', $m['also']));
        }

        return $this->f(
            $kind . ':' . $m['id'] . ':' . $m['ext_id'],
            $kind,
            $m['risk'],
            Text::sprintf($kind === 'velmaybe' ? 'COM_UPDATEMONITOR_F_VELMAYBE_TITLE' : 'COM_UPDATEMONITOR_F_VEL_TITLE', $m['name'], $m['installed']),
            $detail,
            $m['url'] !== '' ? $m['url'] : 'https://extensions.joomla.org/vulnerable-extensions/vulnerable'
        );
    }

    // ------------------------------------------------------------------ 2. End of life: PHP, database, Joomla

    private function platform(): array
    {
        $db     = $this->store->db;
        $dbType = (string) $db->getServerType();
        $dbVer  = preg_match('/\d+(\.\d+)*/', (string) $db->getVersion(), $m) ? $m[0] : '';

        $targets = [
            ['php', PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION, 'PHP', PHP_VERSION],
            ['joomla', implode('.', \array_slice(explode('.', JVERSION), 0, 2)), 'Joomla', JVERSION],
        ];

        if ($dbVer !== '') {
            $parts = explode('.', $dbVer);

            if ($dbType === 'postgresql') {
                $targets[] = ['postgresql', $parts[0], 'PostgreSQL', $dbVer];
            } elseif ($dbType === 'mariadb') {
                $targets[] = ['mariadb', $parts[0] . '.' . ($parts[1] ?? '0'), 'MariaDB', $dbVer];
            } else {
                $targets[] = ['mysql', $parts[0] . '.' . ($parts[1] ?? '0'), 'MySQL', $dbVer];
            }
        }

        $out   = [];
        $today = strtotime(gmdate('Y-m-d'));

        foreach ($targets as [$product, $cycle, $label, $full]) {
            $eol = $this->eolDate($product, $cycle);

            if ($eol === null) {
                continue;
            }

            $ts   = strtotime($eol);
            $days = (int) floor(($ts - $today) / 86400);
            $url  = 'https://endoflife.date/' . $product;

            if ($days <= 0) {
                $out[] = $this->f('eol:' . $product . ':' . $cycle, 'eol', 'high',
                    Text::sprintf('COM_UPDATEMONITOR_F_EOL_REACHED', $label, $full, $eol),
                    Text::_('COM_UPDATEMONITOR_F_EOL_ADVICE'), $url);
            } elseif ($days <= 180) {
                $out[] = $this->f('eol:' . $product . ':' . $cycle, 'eol', $days <= 90 ? 'medium' : 'low',
                    Text::sprintf('COM_UPDATEMONITOR_F_EOL_SOON', $label, $full, $eol, $days),
                    Text::_('COM_UPDATEMONITOR_F_EOL_ADVICE'), $url);
            }
        }

        return $out;
    }

    /** End-of-life date (Y-m-d) of a product cycle, null if unknown or still open-ended. Cached for 24 hours. */
    private function eolDate(string $product, string $cycle): ?string
    {
        $cache = json_decode($this->store->getState('eol_cache', '{}'), true) ?: [];
        $key   = $product . '|' . $cycle;

        if (isset($cache[$key]) && (time() - (int) $cache[$key]['t']) < self::EOL_RECHECK) {
            return $cache[$key]['eol'];
        }

        $eol = null;
        $ok  = false;

        // endoflife.date API v1, then the older flat format as fallback
        $body = Severity::download('https://endoflife.date/api/v1/products/' . rawurlencode($product) . '/', 1048576, 15)
            ?? Severity::download('https://endoflife.date/api/' . rawurlencode($product) . '.json', 1048576, 15);
        $json = $body !== null ? json_decode($body, true) : null;

        if (\is_array($json)) {
            $ok       = true;
            $releases = $json['result']['releases'] ?? (array_is_list($json) ? $json : []);
            $major    = explode('.', $cycle)[0];

            foreach ([$cycle, $major] as $wanted) {
                foreach ($releases as $r) {
                    if ((string) ($r['name'] ?? $r['cycle'] ?? '') !== $wanted) {
                        continue;
                    }

                    $raw = $r['eolFrom'] ?? $r['eol'] ?? null;

                    if (\is_string($raw) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
                        $eol = $raw;
                    } elseif ($raw === true) {
                        $eol = gmdate('Y-m-d');
                    }

                    break 2;
                }
            }
        }

        if ($ok) {
            $cache[$key] = ['t' => time(), 'eol' => $eol];
            $this->store->setState('eol_cache', (string) json_encode($cache));
        } else {
            $this->store->log('security', 'End-of-life data for ' . $product . ' could not be downloaded.', 'warning');

            return $cache[$key]['eol'] ?? null;
        }

        return $eol;
    }

    // ------------------------------------------------------------------ 3. Blind spots

    private function blindSpots(): array
    {
        $db   = $this->store->db;
        $days = max(1, (int) $this->params->get('stale_server_days', 7));
        $q    = $db->getQuery(true)
            ->select($db->quoteName(['se.extension_id', 's.update_site_id', 's.enabled', 's.last_check_timestamp']))
            ->from($db->quoteName('#__update_sites_extensions', 'se'))
            ->join('INNER', $db->quoteName('#__update_sites', 's') . ' ON ' . $db->quoteName('s.update_site_id') . ' = ' . $db->quoteName('se.update_site_id'));

        $sites = [];

        foreach ($db->setQuery($q)->loadAssocList() as $r) {
            $sites[(int) $r['extension_id']][] = $r;
        }

        $none = $off = $stale = [];
        $cut  = time() - $days * 86400;

        // products (components, packages) that Joomla can check; their plugins and modules are updated with them
        $products = [];

        foreach ($this->installed() as $e) {
            if (\in_array($e['type'], ['component', 'package'], true) && array_filter($sites[$e['extension_id']] ?? [], static fn ($s) => (int) $s['enabled'] === 1)) {
                $products[] = ['elementNorm' => $e['elementNorm'], 'labelNorm' => $this->norm($this->label($e))];
            }
        }

        foreach ($this->installed() as $e) {
            if ($e['package_id'] > 0) {
                continue; // updates come through the package
            }

            $list = $sites[$e['extension_id']] ?? [];

            if (!$list) {
                if (!$this->coveredByProduct($e, $products)) {
                $none[] = $this->label($e);
                }

                continue;
            }

            $active = array_filter($list, static fn ($s) => (int) $s['enabled'] === 1);

            if (!$active) {
                $off[] = $this->label($e);
            } elseif (!array_filter($active, static fn ($s) => (int) $s['last_check_timestamp'] >= $cut)) {
                $stale[] = $this->label($e);
            }
        }

        $out = [];
        $fmt = static fn (array $names): string => implode(', ', \array_slice($names, 0, 25)) . (\count($names) > 25 ? ' …' : '');

        if ($none) {
            $out[] = $this->f('nosrc', 'nosrc', '', Text::sprintf('COM_UPDATEMONITOR_F_NOSRC_TITLE', \count($none)),
                $fmt($none) . '. ' . Text::_('COM_UPDATEMONITOR_F_NOSRC_ADVICE'));
        }

        if ($off) {
            $out[] = $this->f('srvoff', 'srvoff', '', Text::sprintf('COM_UPDATEMONITOR_F_SRVOFF_TITLE', \count($off)),
                $fmt($off) . '. ' . Text::_('COM_UPDATEMONITOR_F_SRVOFF_ADVICE'));
        }

        if ($stale) {
            $out[] = $this->f('stale', 'stale', '', Text::sprintf('COM_UPDATEMONITOR_F_STALE_TITLE', \count($stale), $days),
                $fmt($stale) . '. ' . Text::_('COM_UPDATEMONITOR_F_STALE_ADVICE'));
        }

        return $out;
    }

    /**
     * A plugin or module is updated together with its component or package when they share a name:
     * the plugin group is named like the component ("osmap"), or the name contains the product name ("Convert Forms").
     *
     * @param array<int,array{elementNorm:string,labelNorm:string}> $products
     */
    private function coveredByProduct(array $e, array $products): bool
    {
        if (!\in_array($e['type'], ['plugin', 'module'], true)) {
            return false;
        }

        $folder = $this->norm($e['folder']);
        $el     = $e['elementNorm'];
        $name   = $this->norm($e['name']);
        $label  = $this->norm($this->label($e));

        foreach ($products as $p) {
            $pe = $p['elementNorm'];
            $pl = $p['labelNorm'];

            if (\strlen($pe) >= 3 && ($folder === $pe || $el === $pe)) {
                return true;
            }

            foreach ([$pe, $pl] as $needle) {
                if (\strlen($needle) >= 4 && (str_contains($el, $needle) || str_contains($name, $needle) || str_contains($label, $needle))) {
                    return true;
                }
            }
        }

        return false;
    }

    // ------------------------------------------------------------------ 4. Disabled but outdated

    private function disabledOutdated(): array
    {
        $db = $this->store->db;
        $q  = $db->getQuery(true)
            ->select($db->quoteName(['u.name', 'u.extension_id', 'u.installed_version', 'u.available_version', 'u.severity', 'u.infourl']))
            ->from($db->quoteName('#__updatemonitor_updates', 'u'))
            ->join('INNER', $db->quoteName('#__extensions', 'e') . ' ON ' . $db->quoteName('e.extension_id') . ' = ' . $db->quoteName('u.extension_id'))
            ->where($db->quoteName('u.status') . ' = ' . $db->quote('pending'))
            ->where($db->quoteName('u.ignored') . ' = 0')
            ->where($db->quoteName('e.enabled') . ' = 0')
            ->where($db->quoteName('u.type_label') . ' <> ' . $db->quote('Joomla Core'));

        $out = [];

        foreach ($db->setQuery($q)->loadAssocList() as $r) {
            $out[] = $this->f(
                'disabled:' . $r['extension_id'] . ':' . $r['available_version'],
                'disabled',
                $r['severity'] !== '' ? $r['severity'] : 'low',
                Text::sprintf('COM_UPDATEMONITOR_F_DISABLED_TITLE', $r['name']),
                Text::sprintf('COM_UPDATEMONITOR_F_DISABLED_DETAIL', $r['installed_version'], $r['available_version']),
                (string) $r['infourl']
            );
        }

        return $out;
    }
}
