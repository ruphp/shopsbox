<?php
declare(strict_types=1);
require __DIR__.'/verify-owner-support-user.php';
$fixture=json_decode(file_get_contents(dirname($argv[1]).'/browser.json'),true,512,JSON_THROW_ON_ERROR);
$checked=0;
foreach ($fixture['pages'] as $page) {
    if ($page['profile']===null) continue;
    if (str_contains($page['html'],'data-save-variants')) throw new RuntimeException('Batch save button remains');
    $dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$page['html']);$xp=new DOMXPath($dom);
    foreach ($xp->query('//details[@data-existing-variant]') as $row) {
        $button=$xp->query('./summary/button[@data-variant-active-toggle]',$row)->item(0);
        if (!$button||$button->getAttribute('type')!=='button'||!str_ends_with($button->getAttribute('data-visibility-url'),'/visibility')) throw new RuntimeException('Visibility button absent');
        if ($xp->query('./summary//input[@type="checkbox"]',$row)->length!==0) throw new RuntimeException('Summary checkbox remains');
        $field=$xp->query('./form[@data-variant-id]//input[@name="active"]',$row)->item(0);
        if (!$field||$button->getAttribute('aria-pressed')!==($field->hasAttribute('checked')?'true':'false')) throw new RuntimeException('Visibility does not match persisted state');
        $checked++;
    }
}
if ($checked===0) throw new RuntimeException('No actual variant rows checked');
echo "PASS $checked actual variant eye controls, persisted published/hidden state, no selection checkbox or batch button; read-only, no visibility writes\n";
