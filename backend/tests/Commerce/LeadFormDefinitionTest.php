<?php
declare(strict_types=1);
namespace App\Tests\Commerce;
use App\Commerce\Leads\LeadFormDefinition;
use App\Tenant\Application\Service\LayoutDocumentNormalizer;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class LeadFormDefinitionTest extends TestCase
{
    public function testDefaultsAndSeparateDocuments(): void
    {
        $form=LeadFormDefinition::normalize([]);
        self::assertSame('inquiry',$form['kind']);
        self::assertSame('privacy',$form['privacy_slug']);
        self::assertSame('',$form['consent_slug']);
        self::assertTrue($form['enabled']);
        self::assertSame('inline',$form['display']);
        self::assertSame('Оставить заявку',$form['trigger_label']);
    }
    #[DataProvider('invalidDefinitions')]
    public function testInvalidDefinitions(array $input): void
    {
        $this->expectException(\DomainException::class);
        LeadFormDefinition::normalize($input);
    }
    public static function invalidDefinitions(): iterable
    {
        yield [['kind'=>'payment']]; yield [['title'=>'']]; yield [['title'=>['x']]];
        yield [['enabled'=>'yes']]; yield [['privacy_slug'=>'https://evil.test']];
        yield [['consent_slug'=>'privacy']]; yield [['submit_label'=>str_repeat('x',61)]];
        yield [['description'=>"hello\0world"]];
        yield [['display'=>'auto-open']]; yield [['trigger_label'=>'']];
    }
    public function testPhoneCallbackAndEmailQuestion(): void
    {
        $callback=LeadFormDefinition::submission(['contact'=>'+7 (999) 123-45-67','consent'=>'1','preferred_time'=>'После 15:00'],'callback');
        self::assertSame('После 15:00',$callback['preferred_time']);
        $question=LeadFormDefinition::submission(['contact'=>'buyer@example.test','message'=>'Есть в наличии?','consent'=>'1','preferred_time'=>'not for questions'],'question');
        self::assertSame('',$question['preferred_time']);
    }
    #[DataProvider('invalidSubmissions')]
    public function testInvalidSubmission(array $input,string $kind): void
    {
        $this->expectException(\DomainException::class);
        LeadFormDefinition::submission($input,$kind);
    }
    public static function invalidSubmissions(): iterable
    {
        yield [['contact'=>'buyer@example.test','consent'=>'1'],'callback'];
        yield [['contact'=>'buyer@example.test','consent'=>'1'],'question'];
        yield [['contact'=>'+79991234567','message'=>'Hi'],'inquiry'];
        yield [['contact'=>['bad'],'consent'=>'1'],'callback'];
        yield [['contact'=>'123','consent'=>'1'],'callback'];
        yield [['contact'=>'+79991234567','consent'=>'1','website'=>'spam'],'callback'];
    }
    public function testNativeLayoutRoundTrip(): void
    {
        $form=['id'=>'form-contact','type'=>'form','kind'=>'callback','title'=>'Жду звонка','consent_slug'=>'data-consent','enabled'=>false];
        $document=['version'=>1,'sections'=>[['id'=>'section-contact','rows'=>[['id'=>'row-contact','columns'=>[['id'=>'column-contact','span'=>12,'elements'=>[$form]]]]]]]];
        $normalizer=new LayoutDocumentNormalizer();
        $result=$normalizer->normalize($document,[],[]);
        self::assertSame($result,$normalizer->normalize($result,[],[]));
        self::assertFalse($result['sections'][0]['rows'][0]['columns'][0]['elements'][0]['enabled']);
    }
}
