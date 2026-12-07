<?php
declare(strict_types=1);
namespace App\Tests\Tenant\Application\Service;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class HeroHtmlTest extends KernelTestCase
{
    protected static function getKernelClass(): string { return \App\Kernel::class; }

    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel(['environment'=>'test', 'debug'=>false]);
    }

    public function testAllowedFormattingAndLinksRenderWithoutEscaping(): void
    {
        $twig=self::getContainer()->get('twig');
        $html=$twig->createTemplate("{{ value|sanitize_html('app.hero') }}")->render(['value'=>'<p><strong>Текст</strong><br><em>Курсив</em> <a href="/products" title="Каталог">Каталог</a></p>']);
        self::assertStringContainsString('<strong>Текст</strong>',$html);
        self::assertStringContainsString('<em>Курсив</em>',$html);
        self::assertStringContainsString('href="/products"',$html);
        self::assertSame('#101518',$twig->createTemplate("{{ store_contrast_text('#ffffff') }}")->render());
        self::assertSame('#ffffff',$twig->createTemplate("{{ store_contrast_text('#111111') }}")->render());
    }

    public function testExecutableMarkupAndStyleCannotEscapeTheHero(): void
    {
        $twig=self::getContainer()->get('twig');
        foreach(['<script>alert(1)</script>','<svg onload="alert(1)"><script>alert(1)</script></svg>','<iframe src="https://example.test"></iframe>','<form action="/cart"><input name="x"></form>','<img src="x" onerror="alert(1)">','<a href="javascript:alert(1)" onclick="alert(1)">Link</a>','<a href="java&#x73;cript:alert(1)">Link</a>','<span style="position:fixed;inset:0" onmouseover="alert(1)">Text</span>','<math><mtext><img src="x" onerror="alert(1)"></mtext></math>'] as $input){
            $html=$twig->createTemplate("{{ value|sanitize_html('app.hero') }}")->render(['value'=>$input]);
            self::assertDoesNotMatchRegularExpression('/<(script|svg|iframe|form|input|img|math)\b|\son[a-z]+=|\sstyle=|javascript:/i',$html);
        }
    }
}
