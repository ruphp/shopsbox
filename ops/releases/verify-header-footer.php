<?php

declare(strict_types=1);

use App\Kernel;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = $argv[1] ?? '/var/www/shopsbox/backend';
require $root.'/vendor/autoload.php';
(new Dotenv())->bootEnv($root.'/.env');
$kernel = new Kernel($argv[2] ?? 'prod', false);
$kernel->boot();
$db = $kernel->getContainer()->get('doctrine')->getConnection();
$owner = $db->fetchAssociative("SELECT u.email,s.id FROM users u JOIN user_roles a ON a.user_id=u.id AND a.tenant_id=u.tenant_id JOIN roles r ON r.id=a.role_id JOIN stores s ON s.id=a.store_id AND s.tenant_id=a.tenant_id WHERE u.status='active' AND r.code='store_owner' AND r.scope='store' ORDER BY u.demo DESC LIMIT 1");
if ($owner === false) throw new RuntimeException('Owner required');
$check = static function (bool $condition, string $message): void { if (!$condition) throw new RuntimeException($message); };
$session = new Session(new MockArraySessionStorage());
$session->set('shopsbox_auth_email', $owner['email']);
$request = static function (string $path, string $method = 'GET', array $parameters = [], ?Session $actor = null) use ($kernel) {
    $request = Request::create('https://shopsbox.ru'.$path, $method, $parameters);
    $request->setSession($actor ?? new Session(new MockArraySessionStorage()));
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);
    return $response;
};
$snapshot = static fn (): array => [
    $db->fetchAllAssociative('SELECT id,theme_settings::text,updated_at::text FROM stores ORDER BY id'),
    $db->fetchAllAssociative('SELECT id,theme::text,action,created_at::text FROM store_appearance_revisions ORDER BY id'),
    $db->fetchAllAssociative('SELECT id,price_adjustment,gallery_settings::text,updated_at::text FROM product_variants ORDER BY id'),
    $db->fetchOne('SELECT count(*) FROM customer_orders'),
];
$before = $snapshot();
$path = '/owner/store/appearance/canvas';
foreach (['GET', 'POST'] as $method) $check($request($path, $method)->getStatusCode() === 401, 'Guest canvas allowed');
$unassigned = new Session(new MockArraySessionStorage());
$unassigned->set('shopsbox_auth_email', 'unassigned-chrome-qa@example.invalid');
$check($request($path, actor: $unassigned)->getStatusCode() === 403, 'Unassigned canvas allowed');
$editor = $request('/owner/store/appearance', actor: $session);
$check($editor->getStatusCode() === 200, 'Editor failed');
$check(str_contains($editor->getContent(), 'header-footer-editor.js') && str_contains($editor->getContent(), 'chrome[header][brand_text]') && str_contains($editor->getContent(), 'chrome[footer][copyright]'), 'Chrome controls missing');
$dom = new DOMDocument();
@$dom->loadHTML('<?xml encoding="utf-8" ?>'.$editor->getContent(), LIBXML_NONET);
$xpath = new DOMXPath($dom);
$pairs = [];
foreach ($xpath->query('//form[contains(@class,"appearance-layout")]//*[self::input or self::select or self::textarea][@name]') as $node) {
    $name = $node->getAttribute('name');
    if ($node->hasAttribute('disabled')) continue;
    $type = $node->getAttribute('type');
    if (in_array($type, ['submit', 'button'], true) || (in_array($type, ['checkbox', 'radio'], true) && !$node->hasAttribute('checked'))) continue;
    if ($node->nodeName === 'select') {
        $options = $xpath->query('.//option[@selected]', $node);
        if ($options->length === 0) $options = $xpath->query('.//option', $node);
        if ($options->length === 0) continue;
        $value = $options->item(0)->getAttribute('value');
    } else $value = $node->nodeName === 'textarea' ? $node->textContent : $node->getAttribute('value');
    $pairs[] = rawurlencode($name).'='.rawurlencode($value);
}
parse_str(implode('&', $pairs), $form);
$check(!empty($form['_token']), 'CSRF missing');
$check($request($path, 'POST', ['_token' => 'invalid'], $session)->getStatusCode() === 403, 'Bad CSRF accepted');
$form['chrome_present'] = '1';
$form['chrome'] = [
    'header' => ['brand_text' => 'Read-only chrome release QA', 'tagline' => 'Verified preview only', 'sticky' => '0', 'layout' => 'stacked', 'background' => '#163c32', 'text_color' => '#ffffff'],
    'footer' => ['text' => '<script>window.__chrome_release=1</script>', 'copyright' => 'Footer release QA', 'layout' => 'columns'],
];
$preview = $request($path, 'POST', $form, $session);
$check($preview->getStatusCode() === 200, 'Chrome preview failed');
$html = $preview->getContent();
foreach (['Verified preview only', 'Footer release QA', 'chrome-stacked', 'chrome-not-sticky', 'chrome-footer-columns', '--chrome-bg:#163c32', 'store-chrome.js', 'data-storefront-section="header"', 'data-storefront-section="footer"'] as $marker) $check(str_contains($html, $marker), 'Preview missing '.$marker);
$check(!str_contains($html, '<script>window.__chrome_release'), 'Chrome text not escaped');
$check(str_contains((string) $preview->headers->get('Cache-Control'), 'no-store') && str_contains((string) $preview->headers->get('X-Robots-Tag'), 'noindex'), 'Private canvas exposed');
foreach ([['page', 'nonexistent-release-page'], ['category', 'nonexistent-release-category'], ['url', 'javascript:alert(1)']] as [$type, $target]) {
    $form['chrome']['header']['links'] = [['label' => 'Invalid target', 'type' => $type, 'target' => $target]];
    $check($request($path, 'POST', $form, $session)->getStatusCode() === 422, 'Invalid menu target accepted');
}
$check($before === $snapshot(), 'Read-only chrome verification modified data');
echo "PASS production header/footer editor + real escaped preview; guest/role/CSRF and menu scope guards; themes/history/variants/orders unchanged\n";
