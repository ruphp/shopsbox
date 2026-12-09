<?php
declare(strict_types=1);
namespace App\Tests\Tenant\Presentation\Twig;
use App\Tenant\Presentation\Twig\StoreBrandingExtension;
use App\FileStorage\Application\SystemMediaCatalog;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
final class StoreBrandingExtensionTest extends TestCase
{
    public function testCreditFollowsPersistedEffectivePlan(): void
    {
        foreach ([['free',null,true],['trial','2099-01-01',true],['start',null,false],['business','2099-01-01',false],['start','2000-01-01',true],['unknown',null,true]] as [$plan,$expiry,$expected]) {
            $db=$this->createMock(Connection::class);$db->expects(self::once())->method('fetchAssociative')->with('SELECT plan,plan_expires_at FROM stores WHERE id=?',['store'])->willReturn(['plan'=>$plan,'plan_expires_at'=>$expiry]);
            self::assertSame($expected,(new StoreBrandingExtension($db))->required('store'));
        }
    }
    public function testTwoFilesUseSameVectorAndOnlyValidatedColor(): void
    {
        $light=SystemMediaCatalog::brandIcon('system-logo:flowers','logo','#306b4d');$favicon=SystemMediaCatalog::brandIcon('system-logo:flowers','favicon','#306b4d');self::assertSame($light,$favicon);self::assertStringContainsString('stroke="#306b4d"',rawurldecode($light));
        self::assertStringContainsString('#f2a9ce',rawurldecode(SystemMediaCatalog::brandIcon('system-logo:flowers','favicon','#f2a9ce')));
        self::assertNull(SystemMediaCatalog::brandIcon('unknown','logo','#306b4d'));self::assertNull(SystemMediaCatalog::brandIcon('system-logo:flowers','../logo','#306b4d'));self::assertNull(SystemMediaCatalog::brandIcon('system-logo:flowers','logo','red;script'));
    }
}
