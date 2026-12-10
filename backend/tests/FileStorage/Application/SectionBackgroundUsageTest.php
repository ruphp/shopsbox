<?php
declare(strict_types=1);

namespace App\Tests\FileStorage\Application;

use App\FileStorage\Infrastructure\Persistence\Doctrine\Repository\DoctrineStoreMediaLibraryRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

final class SectionBackgroundUsageTest extends TestCase
{
    public function testSectionBackgroundIsProtectedAlongsideElementImages(): void
    {
        $repository = new DoctrineStoreMediaLibraryRepository($this->createStub(EntityManagerInterface::class));
        $method = new \ReflectionMethod($repository, 'themeUsageLabels');
        $theme = ['layout_document' => ['sections' => [[
            'label' => 'Главная фотография', 'background_image_id' => 'photo',
            'rows' => [['columns' => [['elements' => [['type' => 'image', 'image_id' => 'photo']]]]]],
        ]]]];
        self::assertSame(['Фон секции: Главная фотография', 'Свободная секция: Главная фотография'], $method->invoke($repository, 'photo', $theme));
        self::assertSame(['Черновик: Фон секции: Главная фотография', 'Черновик: Свободная секция: Главная фотография'], $method->invoke($repository, 'photo', $theme, 'Черновик: '));
        self::assertSame([], $method->invoke($repository, 'another-photo', $theme));
        $theme['layout_document']['sections'][0]['rows'][0]['columns'][0]['background_image_id'] = 'column-photo';
        self::assertSame(['Фон колонки: Главная фотография'], $method->invoke($repository, 'column-photo', $theme));
        $theme['layout_document']['sections'][0]['mobile_background_image_id']='mobile-photo';
        self::assertSame(['Мобильный фон секции: Главная фотография'],$method->invoke($repository,'mobile-photo',$theme));
        $theme['layout_document']['sections'][0]['rows'][0]['columns'][0]['elements'][]=['type'=>'panel','image_id'=>'panel-photo'];
        $theme['layout_document']['sections'][0]['rows'][0]['columns'][0]['elements'][]=['type'=>'gallery','items'=>[['image_id'=>'gallery-photo']]];
        self::assertSame(['Свободная секция: Главная фотография'],$method->invoke($repository,'panel-photo',$theme));
        self::assertSame(['Галерея или сетка: Главная фотография'],$method->invoke($repository,'gallery-photo',$theme));
        $theme['layout_document']['sections'][0]['rows'][0]['columns'][0]['elements'][0]['mobile_image_id']='mobile-element-photo';
        self::assertSame(['Мобильное изображение: Главная фотография'],$method->invoke($repository,'mobile-element-photo',$theme));
    }
}
