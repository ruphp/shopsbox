<?php
declare(strict_types=1);
namespace App\Tests\Tenant\Presentation;
use App\Tenant\Presentation\Http\TemplateChoiceSession;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

final class TemplateChoiceSessionTest extends TestCase
{
    public function testValidChoiceIsConsumedOnlyOnceWithoutChangingStoreData(): void
    {
        $session = new Session(new MockArraySessionStorage());
        $session->set('shopsbox_template_choice', ['slug' => 'gifts--workshop', 'time' => time()]);
        self::assertSame('/owner/store/appearance?kit=gifts&kit_style=workshop', TemplateChoiceSession::consume($session));
        self::assertNull(TemplateChoiceSession::consume($session));
    }
    public function testInvalidAndExpiredChoicesHaveNoRedirect(): void
    {
        foreach ([['slug'=>'gifts--missing','time'=>time()], ['slug'=>'gifts--workshop','time'=>time()-86401], ['slug'=>['invalid'],'time'=>time()]] as $choice) {
            $session = new Session(new MockArraySessionStorage()); $session->set('shopsbox_template_choice', $choice);
            self::assertNull(TemplateChoiceSession::consume($session));
        }
    }
}
