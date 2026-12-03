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
$kernel = new Kernel($argv[2] ?? 'prod', false); $kernel->boot();
$db = $kernel->getContainer()->get('doctrine')->getConnection();
$owner = $db->fetchAssociative("SELECT u.email,s.id,s.slug FROM users u JOIN user_roles a ON a.user_id=u.id AND a.tenant_id=u.tenant_id JOIN roles r ON r.id=a.role_id JOIN stores s ON s.id=a.store_id AND s.tenant_id=a.tenant_id WHERE u.status='active' AND r.code='store_owner' AND r.scope='store' ORDER BY u.demo DESC LIMIT 1");
if ($owner === false) throw new RuntimeException('Owner required');
$check = static function (bool $condition, string $message): void { if (!$condition) throw new RuntimeException($message); };
$session = new Session(new MockArraySessionStorage()); $session->set('shopsbox_auth_email', $owner['email']);
$request = static function (string $path, string $method = 'GET', array $parameters = [], ?Session $actor = null, array $headers = []) use ($kernel) {
    $request = Request::create('https://shopsbox.ru'.$path, $method, $parameters);
    $request->setSession($actor ?? new Session(new MockArraySessionStorage()));
    foreach ($headers as $key => $value) $request->headers->set($key, $value);
    $response = $kernel->handle($request); $kernel->terminate($request, $response); return $response;
};
$snapshot = static fn (): array => [
    $db->fetchAllAssociative('SELECT id,theme_settings::text,updated_at::text FROM stores ORDER BY id'),
    $db->fetchAllAssociative('SELECT id,theme::text,action,created_at::text FROM store_appearance_revisions ORDER BY id'),
    $db->fetchAllAssociative('SELECT id,price_adjustment,gallery_settings::text,updated_at::text FROM product_variants ORDER BY id'),
    $db->fetchAllAssociative('SELECT id,price,view_count,updated_at::text FROM products ORDER BY id'),
    $db->fetchOne('SELECT count(*) FROM customer_orders'),
];
$before = $snapshot(); $path = '/owner/store/appearance/canvas';
foreach (['', '?surface=catalog', '?surface=product&product=test-product'] as $query) foreach (['GET', 'POST'] as $method) $check($request($path.$query, $method)->getStatusCode() === 401, 'Guest canvas allowed');
$unassigned = new Session(new MockArraySessionStorage()); $unassigned->set('shopsbox_auth_email', 'unassigned-template-qa@example.invalid');
$check($request($path.'?surface=catalog', actor: $unassigned)->getStatusCode() === 403, 'Unassigned canvas allowed');
$editor = $request('/owner/store/appearance', actor: $session); $check($editor->getStatusCode() === 200, 'Editor failed');
foreach (['data-preview-surface', 'data-preview-product', 'commerce_templates[catalog][per_page]', 'commerce_templates[product][layout]'] as $marker) $check(str_contains($editor->getContent(), $marker), 'Editor marker missing '.$marker);
$dom = new DOMDocument(); @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$editor->getContent(), LIBXML_NONET); $xpath = new DOMXPath($dom); $pairs = [];
foreach ($xpath->query('//form[contains(@class,"appearance-layout")]//*[self::input or self::select or self::textarea][@name]') as $node) {
    $name = $node->getAttribute('name'); if ($node->hasAttribute('disabled')) continue; $type = $node->getAttribute('type');
    if (in_array($type, ['submit', 'button'], true) || (in_array($type, ['checkbox', 'radio'], true) && !$node->hasAttribute('checked'))) continue;
    if ($node->nodeName === 'select') { $options = $xpath->query('.//option[@selected]', $node); if ($options->length === 0) $options = $xpath->query('.//option', $node); if ($options->length === 0) continue; $value = $options->item(0)->getAttribute('value'); }
    else $value = $node->nodeName === 'textarea' ? $node->textContent : $node->getAttribute('value');
    $pairs[] = rawurlencode($name).'='.rawurlencode($value);
}
parse_str(implode('&', $pairs), $form); $check(!empty($form['_token']), 'CSRF missing');
$check($request($path.'?surface=catalog', 'POST', ['_token' => 'invalid'], $session)->getStatusCode() === 403, 'Bad CSRF accepted');
$section = static fn (string $surface): array => [
    'id' => 'section-release-'.$surface, 'surface' => $surface, 'placement' => 'before', 'visibility' => 'first',
    'rows' => [[
        'id' => 'row-release-'.$surface,
        'columns' => [[
            'id' => 'column-release-'.$surface, 'span' => 12,
            'elements' => [
                ['id' => 'heading-release-'.$surface, 'type' => 'heading', 'text' => 'Read-only composed '.$surface],
                ['id' => 'html-release-'.$surface, 'type' => 'html', 'html' => '<p>Isolated release HTML</p><script>parent.__release=1</script>'],
            ],
        ]],
    ]],
];
$form['layout_document'] = json_encode(['version' => 1, 'sections' => [$section('catalog'), $section('product')]], JSON_THROW_ON_ERROR);
$form['enabled_sections'] = ['hero', 'layout:section-release-catalog', 'layout:section-release-product'];
$form['commerce_templates_present'] = '1'; $form['commerce_templates'] = ['catalog' => ['columns' => '3'], 'product' => ['layout' => 'reverse']];
$preview = $request($path.'?surface=catalog', 'POST', $form, $session); $check($preview->getStatusCode() === 200, 'Catalog preview failed');
$html = $preview->getContent();
foreach (['data-catalog-component', 'Read-only composed catalog', 'sandbox=""', 'catalog-columns-3'] as $marker) $check(str_contains($html, $marker), 'Catalog preview missing '.$marker);
$check(!str_contains($html, '<script>parent.__release'), 'HTML escaped sandbox boundary');
$check(str_contains((string) $preview->headers->get('Cache-Control'), 'no-store') && str_contains((string) $preview->headers->get('X-Robots-Tag'), 'noindex'), 'Canvas exposed');
$productSlug = $db->fetchOne("SELECT slug FROM products WHERE store_id=:id AND status='active' AND publication_status='published' LIMIT 1", ['id' => $owner['id']]);
if ($productSlug !== false) {
    $preview = $request($path.'?surface=product&product='.rawurlencode($productSlug), 'POST', $form, $session);
    $check($preview->getStatusCode() === 200 && str_contains($preview->getContent(), 'data-product-component') && str_contains($preview->getContent(), 'name="product_id"') && str_contains($preview->getContent(), 'Read-only composed product'), 'Product preview failed');
}
$check($request($path.'?surface=product&product=nonexistent-release-product', 'POST', $form, $session)->getStatusCode() === 404, 'Unknown product accepted');
$form['commerce_templates']['catalog']['per_page'] = '999';
$check($request($path.'?surface=catalog', 'POST', $form, $session)->getStatusCode() === 422, 'Unbounded page size accepted');
$public = '/s/'.rawurlencode($owner['slug']).'/products';
$full = $request($public); $check($full->getStatusCode() === 200 && str_contains($full->getContent(), 'data-catalog-component'), 'Public catalog missing');
$fragment = $request($public, headers: ['X-ShopsBox-Catalog' => '1']); $check($fragment->getStatusCode() === 200, 'Public fragment failed');
$payload = json_decode($fragment->getContent(), true, flags: JSON_THROW_ON_ERROR);
$check(str_contains($payload['html'], 'data-catalog-component') && !str_contains($payload['html'], 'storefront-header') && !str_contains($payload['html'], 'data-template-visibility'), 'Fragment contains surrounding page');
$check($request($public.'?page=0')->getStatusCode() === 404, 'Invalid page allowed');
$check($before === $snapshot(), 'Read-only template verification modified themes/history/products/variants/orders');
echo "PASS production mandatory composed catalog/product previews, isolated HTML, scoped access, bounded fragment pagination; all commerce data unchanged\n";
