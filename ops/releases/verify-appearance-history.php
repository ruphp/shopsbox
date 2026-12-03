<?php

declare(strict_types=1);

use App\Kernel;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = $argv[1] ?? '/var/www/shopsbox/backend';
require $root . '/vendor/autoload.php';
(new Dotenv())->bootEnv($root . '/.env');
$kernel = new Kernel($argv[2] ?? 'prod', false);
$kernel->boot();
$db = $kernel->getContainer()->get('doctrine')->getConnection();
$owner = $db->fetchAssociative("SELECT u.email,s.id FROM users u JOIN user_roles a ON a.user_id=u.id AND a.tenant_id=u.tenant_id JOIN roles r ON r.id=a.role_id JOIN stores s ON s.id=a.store_id AND s.tenant_id=a.tenant_id WHERE u.status='active' AND r.code='store_owner' AND r.scope='store' ORDER BY u.demo DESC LIMIT 1");
if ($owner === false) throw new RuntimeException('Owner required');
$check = static function (bool $condition, string $message): void { if (!$condition) throw new RuntimeException($message); };
$session = new Session(new MockArraySessionStorage());
$session->set('shopsbox_auth_email', $owner['email']);
$request = static function (string $path, string $method = 'GET', array $parameters = [], ?Session $actor = null) use ($kernel) {
    $request = Request::create('https://shopsbox.ru' . $path, $method, $parameters);
    $request->setSession($actor ?? new Session(new MockArraySessionStorage()));
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);
    return $response;
};
$path = '/owner/store/appearance/canvas';
foreach (['GET', 'POST'] as $method) $check($request($path, $method)->getStatusCode() === 401, 'Guest canvas allowed');
$check($request('/owner/store/appearance/history')->getStatusCode() === 401, 'Guest revision history allowed');
$check($request('/owner/store/appearance/draft', 'POST')->getStatusCode() === 401, 'Guest autosave allowed');
$unassigned = new Session(new MockArraySessionStorage());
$unassigned->set('shopsbox_auth_email', 'unassigned-layout-qa@example.invalid');
$check($request($path, actor: $unassigned)->getStatusCode() === 403, 'Unassigned canvas allowed');
$snapshot = static fn (): array => $db->fetchAllAssociative('SELECT id,theme_settings::text,updated_at::text FROM stores ORDER BY id');
$before = $snapshot();
$historyBefore = (int) $db->fetchOne('SELECT count(*) FROM store_appearance_revisions');
$orders = (int) $db->fetchOne('SELECT count(*) FROM customer_orders');
$variantsBefore = $db->fetchAllAssociative('SELECT id,name,sku,price_adjustment,active,gallery_settings::text,updated_at::text FROM product_variants ORDER BY id');
$editor = $request('/owner/store/appearance', actor: $session);
$check($editor->getStatusCode() === 200, 'Editor failed');
$check(str_contains($editor->getContent(), 'data-layout-document') && str_contains($editor->getContent(), 'sortable-1.15.7.min.js'), 'Layout editor missing');
$check(str_contains($editor->getContent(), 'data-design-navigation') && str_contains($editor->getContent(), 'appearance-design.js'), 'Design navigation missing');
$check(str_contains($editor->getContent(), 'data-history-undo') && str_contains($editor->getContent(), 'appearance-history.js') && str_contains($editor->getContent(), 'name="appearance_version"'), 'History/version controls missing');
$dom = new DOMDocument();
@$dom->loadHTML('<?xml encoding="utf-8" ?>' . $editor->getContent(), LIBXML_NONET);
$xpath = new DOMXPath($dom);
$pairs = [];
foreach ($xpath->query('//form[contains(@class,"appearance-layout")]//*[self::input or self::select or self::textarea][@name]') as $node) {
    $name = $node->getAttribute('name');
    if ($node->hasAttribute('disabled')) continue;
    $type = $node->getAttribute('type');
    if (in_array($type, ['submit', 'button'], true) || (in_array($type, ['checkbox', 'radio'], true) && !$node->hasAttribute('checked'))) continue;
    if ($node->nodeName === 'select') {
        $options = (new DOMXPath($dom))->query('.//option[@selected]', $node);
        if ($options->length === 0) $options = (new DOMXPath($dom))->query('.//option', $node);
        if ($options->length === 0) continue;
        $value = $options->item(0)->getAttribute('value');
    } else $value = $node->nodeName === 'textarea' ? $node->textContent : $node->getAttribute('value');
    $pairs[] = rawurlencode($name) . '=' . rawurlencode($value);
}
parse_str(implode('&', $pairs), $form);
$check(!empty($form['_token']), 'CSRF missing');
$check($request($path, 'POST', ['_token' => 'invalid'], $session)->getStatusCode() === 403, 'Bad CSRF accepted');
$document = ['version' => 1, 'sections' => [['id' => 'section-release-qa', 'rows' => [['id' => 'row-release-qa', 'columns' => [
    ['id' => 'column-release-one', 'span' => 8, 'elements' => [['id' => 'element-release-heading', 'type' => 'heading', 'text' => 'Read-only layout release QA'], ['id' => 'element-release-text', 'type' => 'text', 'text' => '<script>window.__layout_release=1</script>']]],
    ['id' => 'column-release-two', 'span' => 4, 'elements' => [['id' => 'element-release-button', 'type' => 'button', 'label' => 'Catalog', 'url' => '']]],
]]]]]];
$form['layout_document'] = json_encode($document, JSON_THROW_ON_ERROR);
$form['enabled_sections'][] = 'layout:section-release-qa';
$form['appearance_action'] = 'publish';
$form['design_tokens_present'] = '1';
$form['design_tokens'] = ['card_radius' => '24', 'section_space' => '64', 'heading_color' => '#186c51'];
$preview = $request($path, 'POST', $form, $session);
$check($preview->getStatusCode() === 200, 'Unsaved layout failed');
$check(str_contains($preview->getContent(), 'Read-only layout release QA'), 'Layout heading missing');
$check(str_contains($preview->getContent(), 'data-layout-column="column-release-two"'), 'Second column missing');
$check(str_contains($preview->getContent(), '--design-section-space:64px') && str_contains($preview->getContent(), 'design-card_radius') && str_contains($preview->getContent(), 'store-design.css'), 'Design overrides missing');
$check(!str_contains($preview->getContent(), '<script>window.__layout_release'), 'Layout text HTML not escaped');
$check(str_contains((string) $preview->headers->get('Cache-Control'), 'no-store'), 'Canvas cache allowed');
$check(str_contains((string) $preview->headers->get('X-Robots-Tag'), 'noindex'), 'Canvas indexing allowed');
$form['layout_document'] = '{';
$invalidDraft = $form;
$invalidDraft['layout_document'] = json_encode($document, JSON_THROW_ON_ERROR);
$invalidDraft['appearance_version'] = 'deliberately-stale-production-verification';
$check($request('/owner/store/appearance/draft', 'POST', ['_token' => 'invalid'], $session)->getStatusCode() === 403, 'Draft CSRF bypass');
$check($request('/owner/store/appearance/draft', 'POST', $invalidDraft, $session)->getStatusCode() === 409, 'Stale draft accepted');
$history = $request('/owner/store/appearance/history', actor: $session);
$check($history->getStatusCode() === 200 && isset(json_decode($history->getContent(), true)['items']), 'Private history unavailable');
$check($request('/owner/store/appearance?revision=00000000-0000-4000-8000-000000000000', actor: $session)->getStatusCode() === 404, 'Unknown revision accepted');
$check($request($path, 'POST', $form, $session)->getStatusCode() === 422, 'Malformed JSON accepted');
$productId = $db->fetchOne('SELECT p.id FROM products p JOIN product_variants v ON v.product_id=p.id WHERE p.store_id=:store ORDER BY p.id LIMIT 1', ['store' => $owner['id']]);
if ($productId !== false) {
    $productEditor = $request('/owner/products/'.$productId, actor: $session);
    $check($productEditor->getStatusCode() === 200 && str_contains($productEditor->getContent(), 'name="gallery_mode"') && str_contains($productEditor->getContent(), 'gallery_media_ids[]'), 'Variant photo editor failed');
}
$check($before === $snapshot(), 'Preview modified store themes or timestamps');
$check($historyBefore === (int) $db->fetchOne('SELECT count(*) FROM store_appearance_revisions'), 'Read-only verification created history');
$check($variantsBefore === $db->fetchAllAssociative('SELECT id,name,sku,price_adjustment,active,gallery_settings::text,updated_at::text FROM product_variants ORDER BY id'), 'Read-only verification changed variants');
$check((int) $db->fetchOne('SELECT count(*) FROM customer_orders') === $orders, 'Preview modified orders');
echo "PASS production undo/history/autosave controls and guest/role/CSRF guards; stale draft409; all themes/revisions/variants/prices/timestamps/orders unchanged\n";
