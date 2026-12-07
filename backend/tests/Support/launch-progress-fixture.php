<?php

declare(strict_types=1);

use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\Product;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

foreach (['SHOPSBOX_HELP_PUBLIC_KEY' => '14', 'SHOPSBOX_HELP_INTRO_TOUR_ID' => '5'] as $key => $value) {
    $_SERVER[$key] = $_ENV[$key] = $value;
    putenv($key.'='.$value);
}
ob_start();
require __DIR__.'/checkout-fixture.php';
$owners = json_decode(ob_get_clean(), true, flags: JSON_THROW_ON_ERROR);
$db = $em->getConnection();
$assert = static function (bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
};
$pages = [];
$render = static function (string $path, array $expected, string $stage) use ($kernel, $owners, $assert, &$pages): void {
    $request = Request::create('https://shopsbox.ru'.$path);
    $session = new Session(new MockArraySessionStorage());
    $session->set('shopsbox_auth_email', $owners['a']['email']);
    $request->setSession($session);
    $response = $kernel->handle($request);
    $assert($response->getStatusCode() === 200, 'Owner page failed: '.$path.' status='.$response->getStatusCode().' location='.$response->headers->get('Location', ''));
    $html = $response->getContent();
    $dom = new DOMDocument();
    @$dom->loadHTML($html);
    $xpath = new DOMXPath($dom);
    $nodes = $xpath->query('//*[@data-onboarding="store-launch"]');
    $assert($nodes->length === 1, 'Exactly one state holder required: '.$path);
    $node = $nodes->item(0);
    foreach ($expected as $key => $value) $assert($node->getAttribute('data-launch-'.$key) === $value, 'Incorrect '.$key.' state at '.$stage.' '.$path);
    $assert((bool) preg_match('/^[a-f0-9]{64}$/', $node->getAttribute('data-onboarding-context')), 'Opaque context required');
    $assert($node->hasAttribute('hidden') && $node->textContent === '', 'State holder is not inert');
    $pages[$stage][$path] = ['html' => $html, 'csp' => $response->headers->get('Content-Security-Policy', '')];
    $kernel->terminate($request, $response);
};
$pending = ['details' => 'pending', 'products' => 'pending', 'appearance' => 'pending', 'publication' => 'pending'];
$db->beginTransaction();
try {
    $db->executeStatement('UPDATE users SET phone_verified_at=CURRENT_TIMESTAMP, verified_phone=? WHERE id=?', ['+700'.random_int(10000000, 99999999), $owners['a']['actor']]);
    $db->executeStatement('DELETE FROM product_variants WHERE store_id = ?', [$owners['a']['store']]);
    $db->executeStatement('DELETE FROM products WHERE store_id = ?', [$owners['a']['store']]);
    $db->executeStatement("UPDATE stores SET public_description=NULL, contact_email=NULL, contact_phone=NULL, theme_settings='{}', publication_status='draft' WHERE id=?", [$owners['a']['store']]);
    $em->clear();
    foreach (['/owner', '/owner/store/settings', '/owner/products', '/owner/products/new', '/owner/store/appearance', '/owner/store/publication'] as $path) $render($path, $pending, 'empty');
    $assert($em->getRepository(Product::class)->countByStore($owners['a']['store']) === 0, 'Another store product leaked into count');
    $assert($em->getRepository(Product::class)->countByStore($owners['b']['store']) === 1, 'Other store fixture missing');
} finally {
    $db->rollBack();
    $em->clear();
}
$db->beginTransaction();
try {
    $db->executeStatement('UPDATE users SET phone_verified_at=CURRENT_TIMESTAMP, verified_phone=? WHERE id=?', ['+700'.random_int(10000000, 99999999), $owners['a']['actor']]);
    $db->executeStatement("UPDATE stores SET public_description='Saved description', contact_email='saved@example.test', contact_phone='+70000000000', theme_settings='{}', publication_status='draft' WHERE id=?", [$owners['a']['store']]);
    foreach (['draft', 'archived'] as $status) {
        $db->executeStatement('UPDATE products SET status=? WHERE store_id=?', [$status, $owners['a']['store']]);
        $em->clear();
        $assert($em->getRepository(Product::class)->countByStore($owners['a']['store']) === 1, 'Product status changed launch count');
    }
    $state = array_replace($pending, ['details' => 'done']);
    $render('/owner', $state, 'catalog');
    $render('/owner/products/'.$owners['a']['product'], $state, 'catalog');
    $db->executeStatement("UPDATE products SET status='active',publication_status='published' WHERE store_id=?", [$owners['a']['store']]);
    $em->clear();
    $state['products'] = 'done';
    $db->executeStatement("UPDATE stores SET theme_settings=? WHERE id=?", [json_encode(['appearance_draft' => ['configured' => true, 'hero_title' => 'Unsaved draft']], JSON_THROW_ON_ERROR), $owners['a']['store']]);
    $em->clear();
    $render('/owner/store/appearance', $state, 'draft');
    $db->executeStatement("UPDATE stores SET theme_settings=?, publication_status='pending_review' WHERE id=?", [json_encode(['configured' => true], JSON_THROW_ON_ERROR), $owners['a']['store']]);
    $em->clear();
    $state['appearance'] = 'done';
    $state['publication'] = 'done';
    $render('/owner', $state, 'review');
    $render('/owner/store/publication', $state, 'review');
    $db->executeStatement("UPDATE stores SET publication_status='published' WHERE id=?", [$owners['a']['store']]);
    $em->clear();
    $state['publication'] = 'done';
    $render('/owner', $state, 'published');
} finally {
    $db->rollBack();
    $em->clear();
}
echo json_encode(['pages' => $pages, 'checked' => 12, 'changesRolledBack' => true], JSON_THROW_ON_ERROR);
