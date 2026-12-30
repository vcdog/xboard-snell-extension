<?php
// Xboard_test only. Run from the test container's /www with the companion
// wrapper. No admin token, no database writes, no host networking changes.
require '/www/vendor/autoload.php';
$app=require '/www/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI!=='cli'||getenv('XSE_TEST_LEASE_FAULT')!=='scope4-503'||
    config('app.url')!=='https://cloud-test.ijeko.com'||
    DB::connection()->getDatabaseName()!=='xboard_test'||
    DB::connection()->getConfig('host')!=='mariadb114-test'||
    !($app->maintenanceMode() instanceof Illuminate\Foundation\FileBasedMaintenanceMode)||
    storage_path('framework/down')!=='/www/storage/framework/down')exit(2);
$s=DB::table('xse_native_scopes')->where('id',4)->where('native_machine_id',15)->sole();
$build=App\SnellExtension\NativeBuildVersion::view(4)['actual'];
if (!$s->enabled||!$s->machine_admission_enabled||time()-$s->last_seen>18||
    ($build['node']??'')!=='b00ed2a796a2428647c13c90e570fac770f351cd')exit(3);
$path=storage_path('framework/down');
$marker=getenv('XSE_TEST_FAULT_MARKER');
if (!is_string($marker)||!preg_match('/^[0-9a-f]{32}$/D',$marker)||file_exists($path))exit(4);
$body=json_encode(['status'=>503,'retry'=>60,'template'=>'XSE test maintenance','xse_marker'=>$marker],JSON_THROW_ON_ERROR);
$tmp=$path.'.'.$marker;
$fp=fopen($tmp,'x');
if(!$fp)exit(5);
try {
    if(fwrite($fp,$body)!==strlen($body)||!fflush($fp))throw new RuntimeException("write failed");
    fclose($fp);
    chmod($tmp,0644);
    if(!link($tmp,$path))throw new RuntimeException('maintenance state changed');
    echo '503 start ',time(),PHP_EOL;
    sleep(18);
} finally {
    if(is_file($path)&&file_get_contents($path)===$body)unlink($path);
    if(is_file($tmp))unlink($tmp);
}
if(file_exists($path))exit(7);
echo '503 end ',time(),PHP_EOL;
