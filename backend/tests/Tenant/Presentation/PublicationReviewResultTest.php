<?php
declare(strict_types=1);
namespace App\Tests\Tenant\Presentation;

use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

final class PublicationReviewResultTest extends TestCase
{
    public function testLastResultHasClearHeadingAndEscapesModeratorText(): void
    {
        $twig = new Environment(new FilesystemLoader(dirname(__DIR__, 3).'/templates'), ['autoescape'=>'html']);
        $html = $twig->render('tenant/_publication_review_result.html.twig', ['settings'=>['publicationReviewReason'=>'Нет товаров <script>unsafe</script>']]);
        self::assertStringContainsString('<h2>Результат прошлой проверки</h2>', $html);
        self::assertStringContainsString('publication-review-result', $html);
        self::assertStringContainsString('Комментарий модератора:', $html);
        self::assertStringNotContainsString('<script>', $html);
        self::assertStringNotContainsString('История заявок', $html);
        self::assertSame('', trim($twig->render('tenant/_publication_review_result.html.twig', ['settings'=>['publicationReviewReason'=>null]])));
    }
}
