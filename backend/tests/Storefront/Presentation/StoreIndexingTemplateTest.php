<?php
declare(strict_types=1);
namespace App\Tests\Storefront\Presentation;

use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

final class StoreIndexingTemplateTest extends TestCase
{
    public function testPublicPagesRespectTheSharedIndexingGateAndDemoRules(): void
    {
        $twig=new Environment(new FilesystemLoader(dirname(__DIR__,3).'/templates'));
        // Other blocks are compiled but not rendered by this metadata-only check.
        $twig->registerUndefinedFunctionCallback(static fn(string $name)=>new \Twig\TwigFunction($name,static fn()=>''));
        $twig->registerUndefinedFilterCallback(static fn(string $name)=>new \Twig\TwigFilter($name,static fn($value)=>$value));
        foreach (['home','products','product'] as $page) {
            $template=$twig->load('storefront/'.$page.'.html.twig');
            $context=['store'=>['slug'=>'my-shop','themeSettings'=>['launch_setup'=>['version'=>3]]],'view'=>['criteria'=>['isDefault'=>true]]];
            self::assertSame('noindex, follow',trim($template->renderBlock('meta_robots',$context)),$page);
            $context['store']['themeSettings']['indexing']=['status'=>'approved'];
            self::assertSame('index, follow',trim($template->renderBlock('meta_robots',$context)),$page);
            $context['templateDemo']=true;
            self::assertSame('noindex, follow',trim($template->renderBlock('meta_robots',$context)),$page);
        }
    }
}
