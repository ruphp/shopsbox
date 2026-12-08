<?php
declare(strict_types=1);
putenv('SHOPSBOX_EXPECTED_MIGRATIONS=55');
require __DIR__.'/verify-product-panel.php';
$file=dirname($argv[1]).'/browser.json';$fixture=json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
foreach ($fixture['publicPages'] as $page) {
    foreach (['sitewidget.ru/static','window.SiteWidget','sitewidget-embed.js','yaContextCb','Ya.Context.AdvManager','yandex.ru/ads/','card-variant-label'] as $needle) {
        if (str_contains($page['html'],$needle)) throw new RuntimeException('Unexpected storefront dependency: '.$needle);
    }
}
foreach ($fixture['pages'] as $page) if (str_contains($page['html'],'yandex.ru/ads/')||str_contains($page['html'],'yaContextCb')||str_contains($page['html'],'Ya.Context.AdvManager')) throw new RuntimeException('Ads remain on platform page');
if (!str_contains($fixture['pages']['public']['html'],'sitewidget.ru/static/lib.js')) throw new RuntimeException('Platform support removed unexpectedly');
echo 'PASS storefront without SiteWidget/ads/extra variant label; platform ads disabled; owner support preserved'."\n";
