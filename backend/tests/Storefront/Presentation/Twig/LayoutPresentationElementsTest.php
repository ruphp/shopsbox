<?php

declare(strict_types=1);

namespace App\Tests\Storefront\Presentation\Twig;

use App\Tenant\Application\Service\LayoutDocumentNormalizer;
use Symfony\Bridge\Twig\Extension\HtmlSanitizerExtension;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;

final class LayoutPresentationElementsTest extends KernelTestCase
{
    protected static function getKernelClass(): string { return \App\Kernel::class; }

    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel(['environment'=>'test', 'debug'=>false]);
    }

    public function testHtmlTextUsesTheRealHeroSanitizerWhilePlainTextStaysEscaped(): void
    {
        $source = '<p onclick="bad()"><strong>Allowed</strong><em>Italic</em><a href="/products?x=1&amp;y=2" title="Catalog">Catalog</a><script>bad()</script><img src="x" onerror="bad()"><span style="position:fixed" onmouseover="bad()">Text</span><a href="javascript:bad()">Unsafe</a><a href="java&#x73;cript:bad()">Encoded unsafe</a></p>';
        $html = $this->render(['type'=>'text', 'format'=>'html', 'font_weight'=>400, 'text'=>$source]);
        foreach (['<strong>Allowed</strong>', '<em>Italic</em>', 'font-weight:400;'] as $allowed) self::assertStringContainsString($allowed, $html);
        $decoded = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        self::assertStringContainsString('href="/products?x=1&y=2"', $decoded);
        self::assertDoesNotMatchRegularExpression('/<(script|img|iframe|svg)\b|\son[a-z]+=|javascript:|position:fixed/i', $decoded);
        foreach ([[], ['format'=>'plain']] as $format) {
            $plain = $this->render(['type'=>'text', 'text'=>'<strong>Plain & escaped</strong>'] + $format);
            self::assertStringContainsString('&lt;strong&gt;Plain &amp; escaped&lt;/strong&gt;', $plain);
            self::assertStringNotContainsString('<strong>', $plain);
        }
    }

    public function testCleanEmptyTypesAndIncompleteItemsAreHidden(): void
    {
        foreach ([['type' => 'list'], ['type' => 'quotation', 'author' => 'Author only'], ['type' => 'alert'], ['type' => 'code', 'code' => "\n  "], ['type' => 'icon', 'icon' => ''], ['type' => 'description_list', 'items' => [['id' => 'item-one', 'title' => 'Draft']]], ['type' => 'table', 'columns' => [['id' => 'column-one', 'title' => 'Title']]]] as $element) {
            $html = $this->render($element);
            self::assertStringContainsString('data-layout-empty="1"', $html);
            foreach (['<ul', '<figure', '<pre', '<table', '<dl', '<li'] as $tag) self::assertStringNotContainsString($tag, $html);
        }
    }

    public function testListAndDescriptionsEscapeTextAndSkipDraftItems(): void
    {
        $html = $this->render(['type' => 'list', 'style' => 'numbered', 'items' => [['id' => 'item-one', 'text' => "<b>Plain</b>\nNext", 'url' => '/page?a=1&b=2'], ['id' => 'item-empty', 'text' => '']]]);
        self::assertStringContainsString('<ol class="layout-list style-numbered">', $html);
        self::assertSame(1, substr_count($html, '<li>'));
        self::assertStringContainsString('href="/page?a=1&amp;b=2"', $html);
        self::assertStringContainsString('&lt;b&gt;Plain&lt;/b&gt;<br', $html);
        $description = $this->render(['type' => 'description_list', 'layout' => 'horizontal', 'items' => [['id' => 'item-one', 'title' => '<Title>', 'text' => "Answer\nLine"], ['id' => 'item-empty', 'title' => 'Draft', 'text' => '']]]);
        self::assertStringContainsString('layout-horizontal', $description);
        self::assertStringContainsString('<dt>&lt;Title&gt;</dt>', $description);
        self::assertStringNotContainsString('Draft', $description);
    }

    public function testQuotationAlertAndCodeArePlainEscapedContent(): void
    {
        $quote = $this->render(['type' => 'quotation', 'text' => '<script>quoted</script>', 'author' => '<Author>']);
        self::assertStringContainsString('<blockquote>&lt;script&gt;quoted&lt;/script&gt;</blockquote>', $quote);
        self::assertStringContainsString('<figcaption>&lt;Author&gt;</figcaption>', $quote);
        $alert = $this->render(['type' => 'alert', 'tone' => 'danger', 'text' => '<img onerror=alert(1)>']);
        self::assertStringContainsString('layout-alert tone-danger', $alert);
        self::assertStringContainsString('&lt;img onerror=alert(1)&gt;', $alert);
        $code = "\n    <script>alert('plain')</script>\n\t";
        $html = $this->render(['type' => 'code', 'code' => $code, 'language' => 'javascript']);
        self::assertStringContainsString('<code>'.htmlspecialchars($code, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</code>', $html);
        self::assertStringNotContainsString('<script>', $html); self::assertStringNotContainsString('<iframe', $html);
    }

    public function testIconUsesOnlyLocalMaskAndAccessibleLink(): void
    {
        $html = $this->render(['type' => 'icon', 'icon' => 'shopping-cart', 'size' => 48, 'color' => '#ABCDEF', 'url' => '/cart?a=1&b=2']);
        foreach (["url('/assets/editor-icons/shopping-cart.svg')", '--layout-icon-size:48px;', 'color:#abcdef;', 'href="/cart?a=1&amp;b=2"', 'aria-label="shopping cart"', 'aria-hidden="true"'] as $expected) self::assertStringContainsString($expected, $html);
        self::assertStringContainsString('role="img"', $this->render(['type' => 'icon']));
    }

    public function testTableEscapesCellsPadsShortRowsAndOmitsBlankRows(): void
    {
        $html = $this->render(['type' => 'table', 'columns' => [['id' => 'column-one', 'title' => '<Name>'], ['id' => 'column-two', 'title' => 'Value']],
            'rows' => [['id' => 'row-one', 'cells' => ['<script>plain</script>']], ['id' => 'row-empty', 'cells' => ['', '']]], 'striped' => true]);
        self::assertStringContainsString('layout-table is-striped', $html);
        self::assertStringContainsString('<th scope="col">&lt;Name&gt;</th>', $html);
        self::assertSame(2, substr_count($html, '<td>'));
        self::assertStringContainsString('<td>&lt;script&gt;plain&lt;/script&gt;</td><td></td>', $html);
        self::assertStringNotContainsString('<script>', $html);
        self::assertStringContainsString('tabindex="0" role="region"', $html);
    }

    public function testZeroTextIsNotTreatedAsEmpty(): void
    {
        foreach (['quotation', 'alert'] as $type) {
            $html = $this->render(['type' => $type, 'text' => '0', 'author' => '0']);
            self::assertStringContainsString('data-layout-empty="0"', $html);
            self::assertStringContainsString('>0</', $html);
            if ($type === 'quotation') self::assertStringContainsString('<figcaption>0</figcaption>', $html);
        }
    }

    private function render(array $element): string
    {
        $document = ['version' => 1, 'sections' => [['id' => 'section-one', 'rows' => [['id' => 'row-one', 'columns' => [['id' => 'column-one', 'span' => 12, 'elements' => [['id' => 'element-one'] + $element]]]]]]]];
        $section = (new LayoutDocumentNormalizer())->normalize($document, [], [])['sections'][0];
        $twig = new Environment(new FilesystemLoader(dirname(__DIR__, 4).'/templates'), ['autoescape' => 'html', 'strict_variables' => true]);
        $twig->addExtension(self::getContainer()->get('twig')->getExtension(HtmlSanitizerExtension::class));
        foreach (['path', 'store_lead_form', 'store_promotion'] as $name) $twig->addFunction(new TwigFunction($name, static fn (): string => ''));
        return $twig->render('storefront/_layout_section.html.twig', ['layoutSection' => $section]);
    }
}
