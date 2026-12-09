<?php
declare(strict_types=1);
namespace App\Commerce\Leads;

final class QuizDefinition
{
    public static function normalize(array $input): array
    {
        $definition=LeadFormDefinition::normalize(array_replace($input,['kind'=>'inquiry']));
        $questions=$input['questions'] ?? [];
        if(!is_array($questions) || !array_is_list($questions) || count($questions)<1 || count($questions)>6) throw new \DomainException('В квизе должно быть от 1 до 6 вопросов.');
        $result=[];$seen=[];
        foreach($questions as $question) {
            if(!is_array($question)) throw new \DomainException('Проверьте вопрос квиза.');
            $id=self::id($question['id'] ?? null);
            if(isset($seen[$id])) throw new \DomainException('Вопросы квиза должны иметь разные идентификаторы.');
            $seen[$id]=true;$options=$question['options'] ?? [];
            if(!is_array($options) || !array_is_list($options) || count($options)<2 || count($options)>6) throw new \DomainException('В вопросе должно быть от 2 до 6 ответов.');
            $values=[];$optionIds=[];
            foreach($options as $option) {
                if(!is_array($option)) throw new \DomainException('Проверьте ответ квиза.');
                $optionId=self::id($option['id'] ?? null);
                if(isset($optionIds[$optionId])) throw new \DomainException('Ответы вопроса должны иметь разные идентификаторы.');
                $optionIds[$optionId]=true;$values[]=['id'=>$optionId,'label'=>self::text($option['label'] ?? null,120)];
            }
            $result[]=['id'=>$id,'title'=>self::text($question['title'] ?? null,160),'options'=>$values];
        }
        return array_merge($definition,['questions'=>$result]);
    }
    public static function hash(array $definition): string {return hash('sha256',json_encode($definition,JSON_THROW_ON_ERROR));}
    public static function answers(mixed $input,array $questions): array
    {
        if(!is_array($input) || count($input)!==count($questions)) throw new \DomainException('Ответьте на все вопросы квиза.');
        $snapshot=[];
        foreach($questions as $question) {
            $selected=$input[$question['id']] ?? null;
            if(!is_string($selected)) throw new \DomainException('Выберите один ответ на каждый вопрос.');
            $match=null;
            foreach($question['options'] as $option) if($option['id']===$selected) $match=$option;
            if($match===null) throw new \DomainException('Ответы квиза изменились. Обновите страницу.');
            $snapshot[]=['question_id'=>$question['id'],'question'=>$question['title'],'answer_id'=>$match['id'],'answer'=>$match['label']];
        }
        return $snapshot;
    }
    public static function frozenQuestions(array $snapshot): array
    {
        return array_map(static fn(array $answer):array=>['id'=>$answer['question_id'],'title'=>$answer['question'],'options'=>[['id'=>$answer['answer_id'],'label'=>$answer['answer']]]],$snapshot);
    }
    private static function id(mixed $id): string
    {
        if(!is_string($id) || !preg_match('/^[a-z][a-z0-9-]{0,39}$/D',$id)) throw new \DomainException('Проверьте идентификаторы квиза.');
        return $id;
    }
    private static function text(mixed $text,int $limit): string
    {
        if(!is_string($text) || trim($text)==='' || mb_strlen($text)>$limit || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f]/',$text)) throw new \DomainException('Заполните тексты вопросов и ответов квиза.');
        return trim($text);
    }
}
