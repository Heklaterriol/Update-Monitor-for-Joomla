<?php
require __DIR__ . '/bootstrap.php';

use Custom\Component\UpdateMonitor\Administrator\Service\{ExtensionName,Findings,Monitor,Notifier,Stats};

// --- VEL: is the installed version affected? (private velVerdict) ---
$rm = new \ReflectionMethod(Findings::class, 'velVerdict'); $rm->setAccessible(true);
$f  = (new \ReflectionClass(Findings::class))->newInstanceWithoutConstructor();
$vd = fn (int $st, string $inst, string $start, string $vuln, string $patch) => $rm->invoke($f, $st, $inst, $start, $vuln, $patch);
$t('verdict: live, installed <= vulnerable -> affected',          $vd(1, '2.3.0', '', '2.3.0', '') === 'affected');
$t('verdict: live, installed > vulnerable -> clear',              $vd(1, '3.0.7', '', '2.9.99.4', '') === 'clear');
$t('verdict: live without any version range -> unclear (not "all versions")', $vd(1, '3.0.7', '', '', '') === 'unclear');
$t('verdict: live, range not a plain version -> unclear',         $vd(1, '1.0', '', 'pre version 12.00', '') === 'unclear');
$t('verdict: below start_version -> clear',                       $vd(1, '1.0.0', '2.0.0', '2.3.0', '') === 'clear');
$t('verdict: patch known, installed older -> affected',           $vd(2, '2.3.9', '', '2.3.9', '2.4.0') === 'affected');
$t('verdict: patch known, installed older, no vulnerable version -> affected', $vd(1, '2.0', '', '', '2.4.0') === 'affected');
$t('verdict: patch known, installed at patch -> clear',           $vd(2, '2.4.0', '', '', '2.4.0') === 'clear');
$t('verdict: patch known, installed newer -> clear',              $vd(1, '2.4.1', '', '2.3.0', '2.4.0') === 'clear');
$t('verdict: resolved without patch version -> clear',            $vd(2, '1.0', '', '', '') === 'clear');
$t('verdict: unreadable installed version -> unclear',            $vd(1, '', '', '2.0', '') === 'unclear' && $vd(1, '1.0-beta', '', '2.0', '') === 'unclear');

// --- VEL matching: the cases from a real mail (private matchVel) ---
$mv = new \ReflectionMethod(Findings::class, 'matchVel'); $mv->setAccessible(true);
$ext = fn (int $id, string $name, string $type, string $element, string $folder, string $ver, int $pkg = 0, string $author = '') => [
    'extension_id' => $id, 'name' => $name, 'type' => $type, 'element' => $element, 'folder' => $folder, 'enabled' => 1,
    'package_id' => $pkg, 'author' => $author, 'version' => $ver, 'elementNorm' => preg_replace('/[^a-z0-9]+/', '', strtolower(preg_replace('/^(com|mod|plg|tpl|lib|pkg)_/', '', $element))),
];
$match = fn (array $items, array $installed) => $mv->invoke($f, $items, $installed);

// JCE: component, package and plugins share the element name "jce"
$jce = [
    $ext(1, 'JCE Editor', 'component', 'com_jce', '', '3.0.7'),
    $ext(2, 'JCE Pro Extension Package', 'package', 'pkg_jce', '', '3.0.7'),
    $ext(3, 'System - JCE', 'plugin', 'jce', 'system', '3.0.7', 2),
    $ext(4, 'Editor - JCE', 'plugin', 'jce', 'editors', '3.0.7', 2),
    $ext(5, 'Content - JCE', 'plugin', 'jce', 'content', '3.0.7', 0),
];
$r = $match([['id' => 10, 'status' => 1, 'title' => 'JCE', 'vulnerable_version' => '', 'patch_version' => '']], $jce);
$t('JCE: one finding for one list entry (not one per plugin)', count($r) === 1);
$t('JCE: no clear version range -> "possible match", never an alert', ($r[0]['kind'] ?? '') === 'velmaybe' && ($r[0]['risk'] ?? '') === 'low');
$t('JCE: reported for the component, package named as "also"', ($r[0]['ext_id'] ?? 0) === 1 && in_array('JCE Pro Extension Package', $r[0]['also'] ?? [], true));
$r = $match([['id' => 11, 'status' => 1, 'title' => 'JCE', 'vulnerable_version' => '2.9.99.4', 'patch_version' => '']], $jce);
$t('JCE: installed 3.0.7 is newer than the last vulnerable 2.9.99.4 -> no finding', $r === []);
$r = $match([['id' => 12, 'status' => 1, 'title' => 'JCE Editor, 3.0.7', 'vulnerable_version' => '3.0.7', 'patch_version' => '']], $jce);
$t('JCE: entry named like the component and really vulnerable -> one alert', count($r) === 1 && $r[0]['kind'] === 'vel' && $r[0]['ext_id'] === 1);
$t('the matched list entry is recorded so that it can be verified', ($r[0]['entry'] ?? '') === 'JCE Editor, 3.0.7');
$r = $match([['id' => 13, 'status' => 1, 'title' => 'JCE Editor', 'vulnerable_version' => '', 'patch_version' => '']], $jce);
$t('entry without version range -> only a "possible match", marked low', count($r) === 1 && $r[0]['kind'] === 'velmaybe' && $r[0]['risk'] === 'low');

// a product whose component and package share a name is reported once
$suite = [$ext(80, 'Foo Suite', 'component', 'com_foo', '', '1.0'), $ext(81, 'Foo Suite', 'package', 'pkg_foo', '', '1.0')];
$r = $match([['id' => 14, 'status' => 1, 'title' => 'Foo Suite, 1.0', 'vulnerable_version' => '1.0', 'patch_version' => '']], $suite);
$t('component and package with the same name: one finding for the component, the package as "also"', count($r) === 1 && $r[0]['ext_id'] === 80 && ($r[0]['also'] ?? []) === ['Foo Suite']);

// Convert Forms: only the component's version counts, not the 1.0 of its plugins
$cf = [
    $ext(20, 'Convert Forms', 'component', 'com_convertforms', '', '4.4.5'),
    $ext(21, 'System - Convert Forms', 'plugin', 'convertforms', 'system', '1.0'),
    $ext(22, 'PLG_EDITORS-XTD_CONVERTFORMS', 'plugin', 'convertforms', 'editors-xtd', '1.0'),
    $ext(23, 'Convert Forms - Apps - AcyMailing', 'plugin', 'acymailing', 'convertformsapps', '1.0'),
];
$item = ['id' => 30, 'status' => 2, 'title' => 'Convert Forms, 4.4.10, XSS (Cross Site Scripting)', 'vulnerable_version' => '4.4.9', 'patch_version' => '4.4.10'];
$r = $match([$item], $cf);
$t('Convert Forms: outdated component -> one alert', count($r) === 1 && $r[0]['kind'] === 'vel' && $r[0]['ext_id'] === 20 && $r[0]['installed'] === '4.4.5');
$cf[0]['version'] = '4.4.10';
$t('Convert Forms: patched component -> nothing, plugins with version 1.0 are not compared', $match([$item], $cf) === []);

// AcyMailing: a plugin of another product must not match the product's name
$acy = ['id' => 31, 'status' => 2, 'title' => 'AcyMailing, 5.9.6, SQL Injection', 'vulnerable_version' => '5.9.5', 'patch_version' => '5.9.6'];
$t('AcyMailing: unrelated plugin with the same element name does not match', $match([$acy], $cf) === []);
$real = [$ext(40, 'AcyMailing', 'component', 'com_acymailing', '', '5.9.0')];
$r = $match([$acy], $real);
$t('AcyMailing: the real component matches', count($r) === 1 && $r[0]['kind'] === 'vel');

// strong match through installation data
$strong = ['id' => 50, 'status' => 1, 'title' => 'Foo Bar, 1.5', 'vulnerable_version' => '1.5', 'patch_version' => '',
    'install_data' => json_encode(['name' => 'Foo Bar', 'type' => 'component', 'author' => 'ACME'])];
$t('install data: name, type and author equal -> alert, strong', ($m1 = $match([$strong], [$ext(60, 'Foo Bar', 'component', 'com_foobar', '', '1.0', 0, 'ACME')]))[0]['tier'] === 'strong' && $m1[0]['kind'] === 'vel');
$t('install data: author differs -> no match', $match([$strong], [$ext(61, 'Foo Bar', 'component', 'com_foobar', '', '1.0', 0, 'Someone Else')]) === []);
$t('install data: type differs -> no match by install data', $match([$strong], [$ext(62, 'Foo Bar', 'plugin', 'foobar', 'system', '1.0', 0, 'ACME')])[0]['tier'] ?? '' !== 'strong');

// risk fallback and ordering
$r = $match([['id' => 70, 'status' => 1, 'title' => 'Foo Bar', 'vulnerable_version' => '2.0', 'patch_version' => '']], [$ext(63, 'Foo Bar', 'component', 'com_foobar', '', '1.0')]);
$t('risk: live entry without level counts as high', $r[0]['risk'] === 'high');
$r = $match([['id' => 71, 'status' => 2, 'title' => 'Foo Bar', 'vulnerable_version' => '0.9', 'patch_version' => '2.0']], [$ext(63, 'Foo Bar', 'component', 'com_foobar', '', '1.0')]);
$t('risk: resolved entry without level counts as medium', $r[0]['risk'] === 'medium');

// --- Joomla core extensions are never third party (private isCore) ---
$ic = new \ReflectionMethod(Findings::class, 'isCore'); $ic->setAccessible(true);
$t('core: protected flag', $ic->invoke($f, ['protected' => 1, 'type' => 'plugin', 'element' => 'x', 'folder' => 'system'], []) === true);
$t('core: author Joomla! Project', $ic->invoke($f, ['protected' => 0, 'type' => 'template', 'element' => 'cassiopeia'], ['author' => 'Joomla! Project']) === true);
$t('core: third-party extension is not core', $ic->invoke($f, ['protected' => 0, 'type' => 'component', 'element' => 'com_jce'], ['author' => 'Ryan Demmer']) === false);

// --- update sources are information, plugins of a product are not listed (private coveredByProduct) ---
$cov = new \ReflectionMethod(Findings::class, 'coveredByProduct'); $cov->setAccessible(true);
$products = [['elementNorm' => 'convertforms', 'labelNorm' => 'convertforms'], ['elementNorm' => 'osmap', 'labelNorm' => 'osmap']];
$covered = fn (array $e) => $cov->invoke($f, $e, $products);
$t('covered: plugin of Convert Forms (name contains the product)', $covered($ext(90, 'System - Convert Forms', 'plugin', 'convertforms', 'system', '1.0')) === true);
$t('covered: plugin with language-key name', $covered($ext(91, 'PLG_EDITORS-XTD_CONVERTFORMS', 'plugin', 'convertforms', 'editors-xtd', '1.0')) === true);
$t('covered: plugin in the group named like the component (osmap)', $covered($ext(92, 'OSMap - Joomla Content', 'plugin', 'joomla', 'osmap', '1.0')) === true);
$t('not covered: unrelated plugin', $covered($ext(93, 'Override Joomla mailing system', 'plugin', 'mailoverride', 'system', '1.0')) === false);
$t('not covered: custom template', $covered($ext(94, 'tantramassage-lernen', 'template', 'tantramassage', '', '1.0')) === false);
$t('not covered: library (is its own product)', $covered($ext(95, 'F0F (NEW) DO NOT REMOVE', 'library', 'fof40', '', '1.0')) === false);
$t('information kinds are not risks', Findings::isInfoKind('nosrc') && Findings::isInfoKind('srvoff') && Findings::isInfoKind('stale') && !Findings::isInfoKind('vel') && !Findings::isInfoKind('eol') && !Findings::isInfoKind('disabled') && !Findings::isInfoKind('velmaybe'));

// --- thresholds (private passes) ---
$p=new \ReflectionMethod(Notifier::class,'passes'); $p->setAccessible(true);
$n=(new \ReflectionClass(Notifier::class))->newInstanceWithoutConstructor();
$pass=fn(string $sev,string $min)=>$p->invoke($n,$sev,$min);
$t("all: update without security passes", $pass('','all')===true);
$t("security: no security info blocked", $pass('','security')===false);
$t("security: unknown passes", $pass('unknown','security')===true);
$t("high: medium blocked", $pass('medium','high')===false);
$t("high: high passes", $pass('high','high')===true);
$t("high: critical passes", $pass('critical','high')===true);
$t("medium: unknown counts as medium (passes)", $pass('unknown','medium')===true);
$t("high: unknown counts as medium (blocked)", $pass('unknown','high')===false);
$t("critical: high blocked", $pass('high','critical')===false);
$t("low: no security info blocked", $pass('','low')===false);

// --- Stats helpers ---
$t('human(null)', Stats::human(null)==='–'); $t('human(60s)', Stats::human(60)==='< 1 h'); $t('human(5h)', Stats::human(18000)==='5 h'); $t('human(3d)', Stats::human(259200)==='3 d');
$m=new \ReflectionMethod(Stats::class,'median'); $m->setAccessible(true);
$t('median odd', $m->invoke(null,[5,1,3])===3); $t('median even', $m->invoke(null,[1,2,3,4])===3 /*2.5 rounded*/ ); $t('median empty', $m->invoke(null,[])===null);

// --- check result message: green / yellow / red, with ignored updates ---
$fl = fn (array $r) => Monitor::flash($r);
$t('flash: no updates -> green', $fl(['ok' => true, 'pending' => 0])[1] === 'message');
$t('flash: updates available -> yellow', $fl(['ok' => true, 'pending' => 2])[1] === 'warning');
[$txt, $type] = $fl(['ok' => true, 'pending' => 2, 'ignored' => 1]);
$t('flash: 2 available, 1 ignored -> yellow, mentions both numbers', $type === 'warning' && str_contains($txt, 'CHECK_DONE_IGNORED|2|1'));
[$txt, $type] = $fl(['ok' => true, 'pending' => 2, 'ignored' => 2]);
$t('flash: all available updates ignored -> green', $type === 'message' && str_contains($txt, 'CHECK_DONE_IGNORED|2|2'));
[$txt] = $fl(['ok' => true, 'pending' => 1, 'ignored' => 5]);
$t('flash: ignored count never exceeds available', str_contains($txt, '|1|1'));
$t('flash: errors -> red', $fl(['ok' => false, 'pending' => 0])[1] === 'error');
$t('flash: running check -> yellow', $fl(['ok' => false, 'pending' => 0, 'message' => 'locked'])[1] === 'warning');
$t('flash: no ignored key behaves like before', str_contains($fl(['ok' => true, 'pending' => 3])[0], 'CHECK_DONE|3'));

// --- readable extension names (update server list) ---
\Joomla\CMS\Language\Text::$map = ['PKG_CACHECLEANER' => 'Cache Cleaner'];
$t('name: language key is translated', ExtensionName::label('PKG_CACHECLEANER', 'package', 'pkg_cachecleaner') === 'Cache Cleaner');
$t('name: untranslated key gets a tidy fallback', ExtensionName::label('PKG_REGULARLABSMANAGER', 'package', 'pkg_regularlabsmanager') === 'Regularlabsmanager');
$t('name: plain element name gets a tidy fallback', ExtensionName::label('pkg_jem', 'package', 'pkg_jem') === 'Jem');
$t('name: core component element name', ExtensionName::label('com_joomlaupdate', 'component', 'com_joomlaupdate') === 'Joomlaupdate');
$t('name: readable name is kept', ExtensionName::label('Akeeba Backup', 'component', 'com_akeebabackup') === 'Akeeba Backup');
$t('name: single capitalised word is kept', ExtensionName::label('JCE', 'component', 'com_jce') === 'JCE');
$t('name: empty name falls back to the element', ExtensionName::label('', 'component', 'com_foo_bar') === 'Foo Bar');
$t('pretty: plugin key', ExtensionName::pretty('PLG_SYSTEM_UPDATENOTIFY') === 'System Updatenotify');

echo "\n" . ($bad ? "$bad FAILED" : 'all passed') . "\n";
exit($bad ? 1 : 0);
