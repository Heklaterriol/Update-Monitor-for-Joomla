<?php
require __DIR__ . '/bootstrap.php';

use Custom\Component\UpdateMonitor\Administrator\Service\Severity;
use Joomla\CMS\Http\{HttpFactory,FakeResponse};
$U='https://8.8.8.8/changelog.xml';
$xml=function(string $items,string $ver='1.2.3'){return '<?xml version="1.0"?><changelogs><changelog><element>x</element><version>'.$ver.'</version><security>'.$items.'</security></changelog><changelog><version>1.0.0</version><security><item severity="critical">old</item></security></changelog></changelogs>';};

HttpFactory::$queue=[new FakeResponse(200,$xml('<item severity="high">SQL injection fixed</item><item>XSS (medium risk)</item>'))];
$r=Severity::fetch($U,'1.2.3');
$t('parses security items for the matching version only', $r && count($r['items'])===2 && $r['severity']==='high');
$t('detects level from text', $r && $r['items'][1]['severity']==='medium');

HttpFactory::$queue=[new FakeResponse(200,$xml('<item>no level given</item>'))];
$r=Severity::fetch($U,'1.2.3'); $t('security item without level -> unknown', $r && $r['severity']==='unknown');

HttpFactory::$queue=[new FakeResponse(200,$xml(''))]; $r=Severity::fetch($U,'1.2.3'); $t('no security section -> empty severity', $r && $r['severity']==='' && !$r['items']);

HttpFactory::$queue=[new FakeResponse(200,'<?xml version="1.0"?><!DOCTYPE x [<!ENTITY a "aaaa">]><changelogs><changelog><version>1.2.3</version><security><item>&a;</item></security></changelog></changelogs>')];
$t('DOCTYPE/ENTITY document rejected', Severity::fetch($U,'1.2.3')===null);

HttpFactory::$queue=[new FakeResponse(200,$xml(str_repeat('<item>spam</item>',100)))]; $r=Severity::fetch($U,'1.2.3'); $t('item count capped at 20', $r && count($r['items'])===20);
HttpFactory::$queue=[new FakeResponse(200,$xml('<item>'.str_repeat('x',5000).'</item>'))]; $r=Severity::fetch($U,'1.2.3'); $t('item text capped at 500 chars', $r && mb_strlen($r['items'][0]['text'])===500);
HttpFactory::$queue=[new FakeResponse(200,$xml("<item>line1\nline2 \u{202E}rtl</item>"))]; $r=Severity::fetch($U,'1.2.3'); $t('control/bidi characters removed from item text', $r && strpos($r['items'][0]['text'],"\n")===false && strpos($r['items'][0]['text'],"\u{202E}")===false);

HttpFactory::$queue=[new FakeResponse(200,str_repeat('a',1048577))]; $t('response over 1 MB rejected', Severity::fetch($U,'1.2.3')===null);
HttpFactory::$queue=[new FakeResponse(500,'x')]; $t('HTTP 500 -> null', Severity::fetch($U,'1.2.3')===null);

// redirect to internal address must NOT be followed
HttpFactory::$calls=[]; HttpFactory::$queue=[new FakeResponse(302,'',['Location'=>'http://169.254.169.254/latest/meta-data/']), new FakeResponse(200,$xml('<item>leak</item>'))];
$r=Severity::fetch($U,'1.2.3'); $t('redirect to 169.254.169.254 blocked', $r===null && count(HttpFactory::$calls)===1);
HttpFactory::$calls=[]; HttpFactory::$queue=[new FakeResponse(302,'',['Location'=>'http://[::ffff:127.0.0.1]/']), new FakeResponse(200,$xml('<item>leak</item>'))];
$r=Severity::fetch($U,'1.2.3'); $t('redirect to IPv4-mapped loopback blocked', $r===null && count(HttpFactory::$calls)===1);
HttpFactory::$calls=[]; HttpFactory::$queue=[new FakeResponse(302,'',['Location'=>'javascript:alert(1)']), new FakeResponse(200,$xml('<item>x</item>'))];
$t('redirect to javascript: blocked', Severity::fetch($U,'1.2.3')===null);
// legitimate redirect to another public host is followed
HttpFactory::$calls=[]; HttpFactory::$queue=[new FakeResponse(301,'',['Location'=>'https://1.1.1.1/c.xml']), new FakeResponse(200,$xml('<item severity="low">ok</item>'))];
$r=Severity::fetch($U,'1.2.3'); $t('redirect to public host followed (2 requests)', $r && $r['severity']==='low' && count(HttpFactory::$calls)===2);
// redirect loop capped
HttpFactory::$calls=[]; HttpFactory::$queue=array_fill(0,10,new FakeResponse(302,'',['Location'=>'https://1.1.1.1/loop']));
$t('redirect loop capped at 4 requests', Severity::fetch($U,'1.2.3')===null && count(HttpFactory::$calls)<=4);
// private target at the start
HttpFactory::$calls=[]; $t('private start URL never requested', Severity::fetch('http://127.0.0.1/x.xml','1.2.3')===null && count(HttpFactory::$calls)===0);

echo "\n" . ($bad ? "$bad FAILED" : 'all passed') . "\n";
exit($bad ? 1 : 0);
