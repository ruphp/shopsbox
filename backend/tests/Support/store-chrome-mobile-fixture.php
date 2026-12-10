<?php

declare(strict_types=1);

require_once __DIR__.'/store-chrome-layout-fixture.php';

$output = [];
foreach (['compact', 'centered', 'search', 'minimal', 'utility'] as $mobileLayout) {
    $fields = ['mobile_layout' => $mobileLayout, 'tool_style' => $mobileLayout === 'compact' ? 'soft' : 'plain', 'brand_layout' => $mobileLayout === 'centered' ? 'stacked' : 'text'];
    $output[$mobileLayout] = storeChromeLayoutFixture('', $fields)['inline'];
    $output[$mobileLayout.'-preview'] = storeChromeLayoutFixture('', $fields, true)['inline'];
    $output[$mobileLayout.'-no-contacts'] = storeChromeLayoutFixture('', $fields + ['mobile_show_contacts' => false])['inline'];
    $output[$mobileLayout.'-no-tools'] = storeChromeLayoutFixture('', $fields + ['show_cart' => false, 'links' => [], 'show_phone' => false, 'show_email' => false], true, false, false)['inline'];
}
echo json_encode($output, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
