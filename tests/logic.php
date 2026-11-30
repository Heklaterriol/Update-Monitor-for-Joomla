<?php
require __DIR__ . '/bootstrap.php';

use Custom\Component\UpdateMonitor\Administrator\Service\{Findings,Notifier,Stats};

// --- VEL version logic (private velAffected) ---
$rm=new \ReflectionMethod(Findings::class,'velAffected'); $rm->setAccessible(true);
$f=(new \ReflectionClass(Findings::class))->newInstanceWithoutConstructor();
$aff=fn(int $st,string $inst,string $start,string $vuln,string $patch)=>$rm->invoke($f,$st,$inst,$start,$vuln,$patch);
$t('live, no versions given: affected (all versions)',  $aff(1,'1.0','','','')===true);
$t('live, installed <= vulnerable: affected',            $aff(1,'2.3.0','','2.3.0','')===true);
$t('live, installed > vulnerable: not affected',         $aff(1,'2.4.0','','2.3.0','')===false);
$t('live, below start_version: not affected',            $aff(1,'1.0.0','2.0.0','2.3.0','')===false);
$t('live with patch, installed >= patch: not affected',  $aff(1,'2.4.0','','','2.4.0')===false);
$t('resolved, installed < patch: affected',              $aff(2,'2.3.9','','2.3.9','2.4.0')===true);
$t('resolved, installed >= patch: not affected',         $aff(2,'2.4.0','','2.3.9','2.4.0')===false);
$t('resolved without patch version: not affected',       $aff(2,'1.0','','','')===false);
$t('empty installed version: not affected',              $aff(1,'','','','')===false);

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

echo "\n" . ($bad ? "$bad FAILED" : 'all passed') . "\n";
exit($bad ? 1 : 0);
