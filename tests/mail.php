<?php
require __DIR__ . '/bootstrap.php';

use Custom\Component\UpdateMonitor\Administrator\Service\{Notifier};
$n=(new \ReflectionClass(Notifier::class))->newInstanceWithoutConstructor();
$tbl=new \ReflectionMethod(Notifier::class,'table'); $tbl->setAccessible(true);
$ftbl=new \ReflectionMethod(Notifier::class,'findingsTable'); $ftbl->setAccessible(true);
$evil=(object)['name'=>'<script>alert(1)</script>"><img src=x onerror=alert(2)>','type_label'=>'<b>Plugin</b>','installed_version'=>'1"><svg onload=x>','available_version'=>'2<i>','severity'=>'high','infourl'=>'javascript:alert(3)','security_info'=>json_encode([['text'=>'<script>steal()</script> critical','severity'=>'high']])];
$html=$tbl->invoke($n,[['row'=>$evil,'note'=>'<u>note</u>']],true);
$t('mail table: no raw <script>', stripos($html,'<script')===false);
$t('mail table: no raw <img/<svg/<i>/<u>/<b>', !preg_match('/<(img|svg|i|u|b)[ >]/i',$html));
$t('mail table: no javascript: link', stripos($html,'javascript:')===false);
$t('mail table: no unescaped quote injection', stripos($html,'onerror=alert')===false || strpos($html,'&quot;')!==false);
$f=['key'=>'k','kind'=>'vel','severity'=>'high','title'=>'<script>x</script>','detail'=>'"><img src=x>','url'=>'javascript:alert(1)'];
$h2=$ftbl->invoke($n,[$f]);
$t('findings table: no raw <script>/<img>', stripos($h2,'<script')===false && stripos($h2,'<img')===false);
$t('findings table: no javascript: link', stripos($h2,'javascript:')===false);

echo "\n" . ($bad ? "$bad FAILED" : 'all passed') . "\n";
exit($bad ? 1 : 0);
