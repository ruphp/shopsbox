<?php
declare(strict_types=1);
namespace App\Tests\Commerce;
use App\Commerce\Leads\{QuizDefinition,LeadFormDefinition};
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
final class QuizDefinitionTest extends TestCase
{
    public static function definition(): array {return ['questions'=>[['id'=>'occasion','title'=>'Повод?','options'=>[['id'=>'birthday','label'=>'День рождения'],['id'=>'thanks','label'=>'Спасибо']]]]];}
    public function testAnswersUsePublishedLabelsAndRemainFrozen(): void
    {
        $definition=QuizDefinition::normalize(self::definition());self::assertSame('inquiry',$definition['kind']);
        $answers=QuizDefinition::answers(['occasion'=>'birthday'],$definition['questions']);
        self::assertSame([['question_id'=>'occasion','question'=>'Повод?','answer_id'=>'birthday','answer'=>'День рождения']],$answers);
        self::assertSame($answers,QuizDefinition::answers(['occasion'=>'birthday'],QuizDefinition::frozenQuestions($answers)));
        $changed=$definition['questions'];$changed[0]['title']='Новый вопрос';self::assertNotSame(QuizDefinition::hash($changed),QuizDefinition::hash($definition['questions']));
        $renamed=array_replace($definition,['title'=>'Другая цель']);self::assertNotSame(QuizDefinition::hash($definition),QuizDefinition::hash($renamed));
        self::assertSame('',LeadFormDefinition::submission(['contact'=>'a@example.test','consent'=>'1'],'inquiry',true)['message']);
    }
    #[DataProvider('badDefinitions')]
    public function testInvalidDefinitionsAreRejected(array $input): void {$this->expectException(\DomainException::class);QuizDefinition::normalize($input);}
    public static function badDefinitions(): iterable
    {
        yield [[]];yield [['questions'=>[]]];yield [['questions'=>array_fill(0,7,self::definition()['questions'][0])]];
        foreach(['id'=>'bad:id','title'=>'','options'=>[['id'=>'one','label'=>'One']]] as $key=>$value){$v=self::definition();$v['questions'][0][$key]=$value;yield [$v];}
        $v=self::definition();$v['questions'][0]['options'][1]['id']='birthday';yield [$v];
        $v=self::definition();$v['questions'][]=$v['questions'][0];yield [$v];
    }
    #[DataProvider('badAnswers')]
    public function testIncompleteUnknownOrMultipleAnswersAreRejected(mixed $input): void {$this->expectException(\DomainException::class);QuizDefinition::answers($input,QuizDefinition::normalize(self::definition())['questions']);}
    public static function badAnswers(): iterable {yield [null];yield [[]];yield [['occasion'=>'foreign']];yield [['occasion'=>['birthday','thanks']]];yield [['occasion'=>'birthday','extra'=>'yes']];}
}
