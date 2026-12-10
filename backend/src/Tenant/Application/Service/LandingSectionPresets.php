<?php
declare(strict_types=1);
namespace App\Tenant\Application\Service;

final class LandingSectionPresets
{
    private static array $nativePages = [];

    public static function catalog(): array
    {
        $items = [];
        foreach (self::all() as $recipe) $items[] = $recipe + ['theme'=>'common', 'style'=>'', 'style_name'=>'Универсальный', 'archived'=>false];
        $allStyles=[];
        foreach (StorefrontKitCatalog::THEMES as $themeId=>$themeName) {
            $activeStyles=StorefrontKitCatalog::styles($themeId);
            $kit=json_decode(file_get_contents(dirname(__DIR__,4).'/resources/storefront-kits/'.$themeId.'/kit.json'),true,32,JSON_THROW_ON_ERROR);
            foreach (StorefrontKitCatalog::styles($themeId, includeArchived: true) as $styleId=>$style) {
                $archived=($style['archived'] ?? !isset($activeStyles[$styleId])) === true;
                $allStyles[$themeId.':'.$styleId]=['id'=>$styleId,'theme'=>$themeId,'name'=>$style['name'],'archived'=>$archived];
                if ($themeId === 'flowers' && !$archived) {
                    $cacheKey=hash('sha256',json_encode([$themeId,$styleId,$kit,$style],JSON_THROW_ON_ERROR));
                    $page=self::$nativePages[$cacheKey] ??= StorefrontKitBlueprint::build([],$kit['name'],$themeId,$styleId);
                    if (($page['home_layout'] ?? '') === 'free') {
                        $sections=array_column($page['layout_document']['sections'],'id');
                        $nativeSections=array_combine($sections,$page['layout_document']['sections']);
                        foreach ($page['sections'] as $key) {
                            if (!str_starts_with($key,'layout:') || !isset($nativeSections[substr($key,7)])) continue;
                            $section=$nativeSections[substr($key,7)];
                            foreach ($section['rows'] as &$row) foreach ($row['columns'] as &$column) foreach ($column['elements'] as &$element) {
                                if ($element['type'] === 'products') $element['block_id']='@first';
                            }
                            unset($row,$column,$element);
                            $items[]=['id'=>$themeId.'-'.$styleId.'-native-'.$section['id'],'title'=>$section['label'],'icon'=>'layers',
                                'theme'=>$themeId,'style'=>$styleId,'style_name'=>$style['name'],'archived'=>false,'native'=>true,'section'=>$section,
                                'preview'=>['url'=>'/templates/demo/'.$themeId.'--'.$styleId,'section_id'=>$section['id']]];
                        }
                        continue;
                    }
                }
                $recipes=self::all();
                if($themeId==='gifts'){
                    $corporate=array_values(array_filter($recipes,static fn(array $item):bool=>$item['id']==='inquiry'))[0];
                    $corporate['id']='corporate';$corporate['title']=$corporate['section']['label']='Корпоративные подарки';$recipes[]=$corporate;
                }
                if($themeId==='cosmetics'){
                    $guide=array_values(array_filter($recipes,static fn(array $item):bool=>$item['id']==='materials'))[0];
                    $guide['id']='guide';$guide['title']=$guide['section']['label']='Перед выбором';$recipes[]=$guide;
                }
                foreach ($recipes as $recipe) {
                    $corporate=$recipe['id']==='corporate';$guide=$recipe['id']==='guide';
                    $recipe['id'] = $themeId.'-'.$styleId.'-'.$recipe['id'];
                    $recipe += ['theme'=>$themeId,'style'=>$styleId,'style_name'=>$style['name'],'archived'=>$archived];
                    $photo = 0;
                    foreach ($recipe['section']['rows'] as &$row) {
                        if (in_array($styleId,['powder','garden','ribbon','bluehour'],true)) $row['columns'] = array_reverse($row['columns']);
                        foreach ($row['columns'] as &$column) foreach ($column['elements'] as &$element) {
                            if ($element['type'] === 'image') {
                                $name = $style['images'][$photo++ % count($style['images'])];
                                $element['image_id'] = 'system-kit:'.$themeId.':'.$name;
                                $element['image_url'] = '/assets/demo/'.$themeId.'/'.$name;
                                $element['alt'] = $themeName;
                            }
                            if($corporate){
                                if($element['type']==='heading')$element['text']='Подарки для команды и партнёров';
                                if($element['type']==='text')$element['text']='Укажите повод, количество наборов, бюджет и желаемую дату. Состав и сроки подтверждаются отдельно.';
                                if($element['type']==='form')$element['title']='Обсудить подарочную партию';
                            }elseif($guide){
                                if($element['type']==='heading')$element['text']=$kit['guide_title'];
                                if($element['type']==='text')$element['text']=$kit['guide_text'];
                            }else{
                                if ($element['type'] === 'heading' && $element['text'] === 'Найдите свою вещь') $element['text'] = $kit['library_heading'] ?? ($themeId==='flowers'?'Цветы для ваших людей':'Подарки с вниманием к деталям');
                                if ($element['type'] === 'form' && $element['kind'] === 'inquiry') $element['title'] = $kit['library_inquiry_title'] ?? ($themeId==='flowers'?'Поможем выбрать букет':'Поможем подобрать подарок');
                            }
                        }
                        unset($column,$element);
                    }
                    unset($row);
                    $items[] = $recipe;
                }
            }
        }
        return ['version'=>1,'themes'=>[['id'=>'common','name'=>'Универсальные'],...array_map(static fn(string $id,string $name):array=>['id'=>$id,'name'=>$name],array_keys(StorefrontKitCatalog::THEMES),array_values(StorefrontKitCatalog::THEMES))], 'styles'=>array_values($allStyles), 'items'=>$items];
    }

    public static function all(): array
    {
        $counter=0;
        $element=static function(string $type,array $values=[]) use (&$counter):array { return ['id'=>'preset-element-'.++$counter,'type'=>$type,'align'=>'left']+$values; };
        $heading=static fn(string $text,int $level=2):array=>$element('heading',['text'=>$text,'level'=>$level]);
        $text=static fn(string $copy):array=>$element('text',['text'=>$copy]);
        $image=static fn():array=>$element('image',['image_id'=>'','alt'=>'','ratio'=>'landscape','fit'=>'cover']);
        $button=static fn(string $label):array=>$element('button',['label'=>$label,'url'=>'','style'=>'primary']);
        $form=static fn(string $kind,string $title,string $display='inline'):array=>$element('form',['kind'=>$kind,'title'=>$title,'description'=>'','display'=>$display,'trigger_label'=>$title,'submit_label'=>$kind==='callback'?'Жду звонка':'Отправить','privacy_slug'=>'privacy','consent_slug'=>'','enabled'=>true]);
        $section=static function(string $key,string $title,string $icon,array $columns) use (&$counter):array {
            $values=[];foreach($columns as $elements)$values[]=['id'=>'preset-column-'.++$counter,'span'=>(int)(12/count($columns)),'align'=>'top','elements'=>$elements];
            return ['id'=>$key,'title'=>$title,'icon'=>$icon,'section'=>['id'=>'preset-section-'.++$counter,'label'=>$title,'rows'=>[['id'=>'preset-row-'.++$counter,'gap'=>24,'responsive'=>['mobile'=>['columns'=>1]],'columns'=>$values]]]];
        };
        return [
            $section('cta','Призыв к действию','mouse-pointer-2',[[$heading('Найдите свою вещь'),$text('Посмотрите коллекцию и выберите то, что подходит именно вам.'),$button('Перейти в каталог')]]),
            $section('story','Текст и фотография','image',[[$image()],[$heading('Внимание к деталям'),$text('Познакомьтесь с составом, материалами и особенностями коллекции. Если остались вопросы, обсудите их с магазином до заказа.'),$button('Смотреть коллекцию')]]),
            $section('gallery','Фотогалерея','image',[[$heading('Детали крупным планом',3),$image()],[$image()],[$image()]]),
            $section('steps','Как заказать','layers',[
                [$heading('1. Выберите',3),$text('Найдите товар, выберите вариант и добавьте нужное количество в корзину.')],
                [$heading('2. Оформите',3),$text('Укажите контакты и выберите доступный способ получения.')],
                [$heading('3. Согласуйте',3),$text('Проверьте состав заказа и окончательные условия получения с магазином.')],
            ]),
            $section('delivery','Доставка и оплата','shopping-cart',[
                [$heading('Получение заказа'),$text('Доступные способы и стоимость получения показаны при оформлении. Для нестандартного адреса или времени свяжитесь с магазином.')],
                [$heading('Оплата и условия'),$text('Проверьте окончательную сумму и согласованные условия до оплаты. Вопросы о товаре можно задать заранее.')],
            ]),
            $section('materials','Материалы и документы','type',[[$heading('О составе и качестве'),$text('Подробности о составе и материалах смотрите в карточках товаров. Дополнительные документы можно запросить у магазина до покупки.')],[$image()]]),
            $section('brands','Бренды','image',[[$image()],[$image()],[$image()],[$image()]]),
            $section('inquiry','Заявка на подбор','message-circle',[[$heading('Подберём подходящее сочетание'),$text('Расскажите о пожеланиях, поводе и бюджете.')],[$form('inquiry','Обсудить выбор')]]),
            $section('callback','Обратный звонок','message-circle',[[$heading('Удобнее поговорить?'),$text('Оставьте контакт и удобное время для разговора.')],[$form('callback','Заказать обратный звонок')]]),
            $section('popup','Форма по кнопке','mouse-pointer-2',[[$heading('Остались вопросы?'),$text('Напишите магазину перед оформлением заказа.'),$form('question','Задать вопрос','popup')]]),
            $section('quiz','Квиз-подбор','layers',[[$element('quiz',['title'=>'Поможем с выбором','description'=>'Несколько вопросов помогут магазину понять ваши пожелания.','display'=>'inline','trigger_label'=>'Подобрать','submit_label'=>'Передать пожелания','privacy_slug'=>'privacy','consent_slug'=>'','enabled'=>true,'questions'=>[
                ['id'=>'purpose','title'=>'Для кого выбираете?','options'=>[['id'=>'self','label'=>'Для себя'],['id'=>'gift','label'=>'В подарок']]],
                ['id'=>'priority','title'=>'Что важнее?','options'=>[['id'=>'practical','label'=>'Практичность'],['id'=>'impression','label'=>'Впечатление'],['id'=>'both','label'=>'И то и другое']]],
                ['id'=>'budget','title'=>'Бюджет уже определён?','options'=>[['id'=>'known','label'=>'Да, укажу в комментарии'],['id'=>'discuss','label'=>'Нужна помощь с выбором']]],
            ]])]]),
            $section('promotion','Акция с промокодом','ticket-percent',[[$element('promotion',['title'=>'Специальное предложение','text'=>'Познакомьтесь с коллекцией и условиями предложения.','coupon_code'=>'','button_label'=>'Смотреть товары','show_timer'=>true])]]),
            $section('products','Товарная подборка','shopping-cart',[[$element('products',['block_id'=>'@first','columns'=>3,'layout'=>'grid'])]]),
        ];
    }
}
