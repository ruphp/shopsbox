<?php

declare(strict_types=1);

namespace App\Tests\System\Presentation\Http\Controller;

use App\System\Application\Service\ServiceTariffs;
use App\System\Presentation\Http\Controller\SiteController;
use PHPUnit\Framework\TestCase;
use Twig\Environment;

final class SitePolicyTest extends TestCase
{
    public function testFreeHasNoExpiryOrMandatoryUpgrade(): void
    {
        $twig = $this->createMock(Environment::class);
        $twig->expects(self::once())->method('render')->with('site/pricing_plan.html.twig', self::callback(static function (array $context): bool {
            $plan = $context['plan'];
            self::assertSame('Free', $plan['title']);
            self::assertSame('0 ₽', $plan['price']);
            self::assertSame('без ограничения срока', $plan['period']);
            self::assertFalse($plan['checkout']);
            self::assertStringNotContainsString('10 дней', json_encode($plan, JSON_UNESCAPED_UNICODE));
            self::assertStringContainsString('не обязывает', $plan['description']);
            return true;
        }))->willReturn('Free');
        self::assertSame(200, (new SiteController($twig))->pricingPlan('free')->getStatusCode());
        $private = (new ServiceTariffs())->all()['free'];
        self::assertSame('Free', $private['title']);
        self::assertSame('без ограничения срока', $private['period']);
    }

    public function testPaymentsDoNotPromiseAutomaticChargesOrBlanketNoRefunds(): void
    {
        $twig = $this->createMock(Environment::class);
        $twig->expects(self::once())->method('render')->with('site/static.html.twig', self::callback(static function (array $context): bool {
            $text = implode("\n", $context['page']['paragraphs']);
            self::assertStringContainsString('без ограничения срока', $text);
            self::assertStringContainsString('автоматические списания пока не подключены', $text);
            self::assertStringContainsString('расчет и обоснование', $text);
            self::assertStringContainsString('Возврат не ограничивается', $text);
            self::assertStringContainsString('не применяется задним числом', $text);
            self::assertStringContainsString('продавцу', $text);
            self::assertStringNotContainsString('10 дней', $text);
            self::assertStringNotContainsString('В остальных случаях возврат не предусмотрен', $text);
            return true;
        }))->willReturn('Payments');
        self::assertSame(200, (new SiteController($twig))->staticPage('payments')->getStatusCode());
    }

    public function testModerationDoesNotAutomaticallyForfeitRefundRights(): void
    {
        $twig = $this->createMock(Environment::class);
        $twig->expects(self::once())->method('render')->with('site/static.html.twig', self::callback(static function (array $context): bool {
            $text = implode("\n", $context['page']['paragraphs']);
            self::assertStringContainsString('не отменяет обязательные права', $text);
            self::assertStringNotContainsString('Возврат средств при блокировке не производится', $text);
            return true;
        }))->willReturn('Terms');
        self::assertSame(200, (new SiteController($twig))->staticPage('terms')->getStatusCode());
    }
}
