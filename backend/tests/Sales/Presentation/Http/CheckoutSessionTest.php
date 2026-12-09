<?php

declare(strict_types=1);

namespace App\Tests\Sales\Presentation\Http;

use App\Sales\Presentation\Http\CheckoutSession;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

final class CheckoutSessionTest extends TestCase
{
    public function testCouponSelectionIsBoundToIssuedFormAndSurvivesCompletion(): void
    {
        $tokens=new CheckoutSession();$session=new Session(new MockArraySessionStorage());
        $a=$tokens->issue($session,'a','signature','SALE','base');
        self::assertSame('base',$tokens->baseSignature($session,'a',$a));
        self::assertSame('SALE',$tokens->coupon($session,'a',$a));self::assertSame('',$tokens->coupon($session,'b',$a));
        $b=$tokens->issue($session,'a','signature','OTHER');self::assertNotSame($a,$b);
        $tokens->remember($session,'a','order',$a);self::assertSame('SALE',$tokens->coupon($session,'a',$a));
        self::assertSame('OTHER',$tokens->coupon($session,'a',$b));
        for($i=0;$i<21;$i++) $tokens->issue($session,'a',(string)$i,'NEW');
        self::assertSame('',$tokens->coupon($session,'a',$a));
    }
    public function testIssuedKeyIsBoundToSessionStoreAndReviewedCart(): void
    {
        $tokens = new CheckoutSession();
        $session = new Session(new MockArraySessionStorage());
        $key = $tokens->issue($session, 'one', 'signature');

        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $key);
        self::assertSame($key, $tokens->issue($session, 'one', 'signature'));
        self::assertSame('signature', $tokens->signature($session, 'one', $key));
        self::assertNull($tokens->signature($session, 'two', $key));
        self::assertNull($tokens->signature(new Session(new MockArraySessionStorage()), 'one', $key));
        self::assertNotSame($key, $tokens->issue($session, 'one', 'changed'));
    }

    public function testCompletionKeepsRetryKeyAndReceiptButStartsNewCartKey(): void
    {
        $tokens = new CheckoutSession();
        $session = new Session(new MockArraySessionStorage());
        $key = $tokens->issue($session, 'one', 'signature');
        $tokens->remember($session, 'one', 'order', $key);

        self::assertSame('signature', $tokens->signature($session, 'one', $key));
        self::assertSame($key, $tokens->receiptKey($session, 'one', 'order'));
        self::assertNull($tokens->receiptKey($session, 'two', 'order'));
        self::assertNotSame($key, $tokens->issue($session, 'one', 'signature'));
    }

    public function testPendingFormsAndReceiptsAreBounded(): void
    {
        $tokens = new CheckoutSession();
        $session = new Session(new MockArraySessionStorage());
        $first = $tokens->issue($session, 'one', 'first');
        $tokens->remember($session, 'one', 'first-order', $first);
        for ($i = 0; $i < 21; ++$i) {
            $key = $tokens->issue($session, 'one', (string) $i);
            $tokens->remember($session, 'one', 'order-' . $i, $key);
        }
        self::assertNull($tokens->signature($session, 'one', $first));
        self::assertNull($tokens->receiptKey($session, 'one', 'first-order'));
        self::assertSame($key, $tokens->receiptKey($session, 'one', 'order-20'));
    }
}
