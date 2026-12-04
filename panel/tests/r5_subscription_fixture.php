<?php
declare(strict_types=1);
if(getenv('GITHUB_ACTIONS')!=='true')throw new RuntimeException('CI only');
require __DIR__.'/../files/app/SnellExtension/NativePSKPreview.php';
require __DIR__.'/../files/app/SnellExtension/R5SubscriptionPreview.php';
$v=json_decode(stream_get_contents(STDIN,4096),true,16,JSON_THROW_ON_ERROR);
if(!is_array($v)||count($v)!==10||!array_is_list($v))throw new RuntimeException('Invalid fixture');
echo json_encode(\App\SnellExtension\R5SubscriptionPreview::mihomo(...$v),JSON_THROW_ON_ERROR);
