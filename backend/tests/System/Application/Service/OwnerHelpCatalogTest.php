<?php

declare(strict_types=1);

namespace App\Tests\System\Application\Service;

use App\System\Application\Service\OwnerHelpCatalog;
use App\System\Application\Service\OwnerHelpPages;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OwnerHelpCatalogTest extends TestCase
{
    public static function payload(string $path = '/owner'): array
    {
        $name = OwnerHelpPages::TARGETS[$path][0];
        return ['version' => 1, 'pathname' => $path,
            'categories' => [['id' => 1, 'title' => 'Первые шаги']],
            'articles' => [['id' => 2, 'categoryId' => 1, 'title' => 'Запуск магазина', 'html' => '<p>Сохраните <strong>черновик</strong>.</p>']],
            'hints' => [['id' => 3, 'title' => 'Подсказка', 'text' => 'Откройте нужный раздел.', 'selector' => '[data-help="'.$name.'"]', 'articleId' => 2]],
            'tours' => [['id' => 4, 'title' => 'Обзор', 'screen' => $path === '/owner/store/appearance' ? 'home' : null, 'steps' => [['id' => 5, 'text' => 'Настройте магазин.', 'selector' => '[data-help="'.$name.'"]', 'position' => 2]]]],
        ];
    }

    #[DataProvider('paths')]
    public function testKnownPageAndInertUnicodeContentAreAccepted(string $path): void
    {
        $payload = self::payload($path);
        self::assertSame($payload, (new OwnerHelpCatalog())->parse(json_encode($payload, JSON_THROW_ON_ERROR), $path));
    }

    public static function paths(): iterable
    {
        foreach (array_keys(OwnerHelpPages::TARGETS) as $path) yield [$path];
    }

    #[DataProvider('reviewedFiles')]
    public function testReviewedSiteWidgetContentMatchesOurStrictGateway(string $file): void
    {
        $json = file_get_contents($file);
        $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        $result = (new OwnerHelpCatalog())->parse($json, $data['pathname']);
        self::assertSame($data['tours'], $result['tours']);
        self::assertSame($data['hints'], $result['hints']);
        self::assertCount(count($data['articles']), $result['articles']);
    }

    public static function reviewedFiles(): iterable
    {
        foreach (glob(dirname(__DIR__, 3).'/Support/owner-help-catalogs/owner*.json') as $file) yield basename($file) => [$file];
    }

    #[DataProvider('unsafeHtml')]
    public function testActiveOrUnboundedMarkupIsRejected(string $html): void
    {
        $payload = self::payload(); $payload['articles'][0]['html'] = $html;
        $this->expectException(InvalidArgumentException::class);
        (new OwnerHelpCatalog())->parse(json_encode($payload, JSON_THROW_ON_ERROR), '/owner');
    }

    public static function unsafeHtml(): iterable
    {
        foreach (['<script>alert(1)</script>', '<img src="https://bad.test">', '<a href="/owner">Link</a>', '<p onclick="alert(1)">Text</p>', '<p style="color:red">Text</p>', '<svg><script>alert(1)</script></svg>', '<iframe srcdoc="x"></iframe>', '<form><input></form>', '<!-- hidden -->', '<body onload="alert(1)">Text', '<style>body{display:none}</style>', str_repeat('<p>x</p>', 5000), str_repeat('<blockquote>', 34).'text'.str_repeat('</blockquote>', 34)] as $html) yield [$html];
    }

    #[DataProvider('invalidPayloads')]
    public function testSchemaAndPageSpecificSelectorsFailClosed(array $payload): void
    {
        $this->expectException(\Throwable::class);
        (new OwnerHelpCatalog())->parse(json_encode($payload, JSON_THROW_ON_ERROR), '/owner');
    }

    public static function invalidPayloads(): iterable
    {
        $p = self::payload(); $p['unexpected'] = 'x'; yield [$p];
        $p = self::payload(); $p['pathname'] = '/owner?secret=x'; yield [$p];
        $p = self::payload(); $p['articles'][0]['categoryId'] = '1'; yield [$p];
        $p = self::payload(); $p['hints'][0]['articleId'] = 7; yield [$p];
        $p = self::payload(); $p['categories'][] = $p['categories'][0]; yield [$p];
        $p = self::payload(); $p['tours'][0]['steps'][0]['selector'] = 'input[name=password]'; yield [$p];
        $p = self::payload(); $p['tours'][0]['steps'][0]['selector'] = '[data-help="editor.tools"]'; yield [$p];
        $p = self::payload(); $p['tours'][0]['steps'][0]['selector'] .= ',body'; yield [$p];
        $p = self::payload(); $p['tours'][0]['steps'][0]['position'] = '2'; yield [$p];
        $p = self::payload(); $p['tours'][0]['steps'] = []; yield [$p];
        $p = self::payload(); $p['tours'][0]['steps'] = array_fill(0, 17, $p['tours'][0]['steps'][0]); yield [$p];
        $p = self::payload(); $p['tours'][0]['screen'] = 'home'; yield [$p];
        $p = self::payload(); $p['articles'][0]['title'] = str_repeat('Я', 256); yield [$p];
        $p = self::payload(); $p['articles'][0]['id'] = 2.5; yield [$p];
        $p = self::payload(); $p['categories'] = (object) []; yield [$p];
        $p = self::payload(); $p['hints'][0]['text'] = str_repeat('x', 2001); yield [$p];
    }

    public function testDisabledConfigurationAndCanonicalRoutesNeverContainUserValues(): void
    {
        $pages = new OwnerHelpPages();
        self::assertFalse($pages->enabled());
        self::assertSame('/owner/products/edit', $pages->context('owner_product_edit'));
        foreach (['auth_code_form', 'owner_service', 'owner_store_appearance_canvas', 'owner_page_editor_canvas', 'storefront_product', '/owner/products/private-id'] as $route) self::assertNull($pages->context($route));
        $this->expectException(InvalidArgumentException::class);
        (new OwnerHelpCatalog())->parse(str_repeat(' ', OwnerHelpCatalog::MAX_BYTES + 1), '/owner');
    }
}
