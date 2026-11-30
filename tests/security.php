<?php
require __DIR__ . '/bootstrap.php';

use Custom\Component\UpdateMonitor\Administrator\Service\Severity;

$check = $t;

// safeUrl
foreach (['javascript:alert(1)','data:text/html,x','file:///etc/passwd','//evil.example/','https://user:pw@example.com/','http://good.example@evil.example/','https://example.com/"onmouseover="x','https://'.str_repeat('a',1100).'.com/'] as $u) $check("safeUrl rejects ".substr($u,0,40), Severity::safeUrl($u)==='');
foreach (['https://example.com/a?b=1&c=2','http://example.com:8080/x#f'] as $u) $check("safeUrl accepts $u", Severity::safeUrl($u)===$u);

// SSRF: every one of these must be blocked
foreach (['http://127.0.0.1/','http://localhost/','http://10.1.2.3/','http://172.16.0.1/','http://192.168.0.1/','http://169.254.169.254/','http://100.64.0.1/','http://100.100.100.200/','http://198.18.0.1/','http://[::1]/','http://[::ffff:127.0.0.1]/','http://[::ffff:7f00:1]/','http://[::ffff:a00:1]/','http://[64:ff9b::7f00:1]/','http://[2002:7f00:1::1]/','http://[fe80::1]/','http://[fc00::1]/','http://[fd12::1]/','http://0.0.0.0/','http://2130706433/','http://0x7f000001/','http://127.1/','http://[::]/'] as $u) $check("blocked $u", !Severity::isPublicHost($u));
// public must still work
foreach (['http://8.8.8.8/','http://1.1.1.1/','http://[2001:4860:4860::8888]/','http://[2606:4700:4700::1111]/'] as $u) $check("allowed $u", Severity::isPublicHost($u));

// cleanText: control chars, bidi overrides, newlines, length
$check('cleanText strips newlines', Severity::cleanText("a\r\nb\tc")==='a b c');
$check('cleanText strips RTL override', Severity::cleanText("evil\u{202E}gpj.exe")==='evil gpj.exe');
$check('cleanText limits length', mb_strlen(Severity::cleanText(str_repeat('ä',600),500))===500);

// channel line sanitiser (same expression as Channels::sanitize)
$line = static fn ($l): string => str_replace(['](', '[', ']'], ['] (', '(', ')'], Severity::cleanText((string) $l, 400));
$out = $line("Nice Plugin [click here](https://evil.example)\n• FAKE LINE: critical");
$check('channel line: no markdown link, no forged line', strpos($out,'](')===false && strpos($out,"\n")===false && strpos($out,'[')===false);

echo "\n" . ($bad ? "$bad FAILED" : 'all passed') . "\n";
exit($bad ? 1 : 0);
