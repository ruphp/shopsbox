<?php

declare(strict_types=1);

ob_start();
require __DIR__.'/landing-builder-fixture.php';
$account = json_decode(ob_get_clean(), true, flags: JSON_THROW_ON_ERROR);
$theme['hero_slides'][] = [
    'title' => 'Второе предложение',
    'text' => '<p>Подборка для дома</p><script>window.untrustedLayoutScript=true</script>',
    'image_id' => $images[1]['id'], 'image_url' => $images[1]['url'],
    'mobile_image_id' => $images[2]['id'], 'mobile_image_url' => $images[2]['url'],
];
$theme['sections'] = [...$theme['sections'], 'benefits', 'reviews'];
$theme['benefits'] = [['title'=>'Проверка небольшого изображения','text'=>'Изображение не должно растягиваться на колонку.','image_id'=>$images[0]['id'],'image_url'=>$images[0]['url']]];
$theme['reviews'] = [['author'=>'Проверка аватара','text'=>'Фикстура размера изображения.','rating'=>5,'avatar_image_id'=>$images[1]['id'],'avatar_url'=>$images[1]['url']]];
$em->getConnection()->executeStatement('UPDATE stores SET theme_settings=:theme WHERE id=:id', [
    'theme' => json_encode($theme, JSON_THROW_ON_ERROR), 'id' => $account['store'],
]);
$account['desktopImage'] = $images[1]['url'];
$account['mobileImage'] = $images[2]['url'];
echo json_encode($account, JSON_THROW_ON_ERROR).PHP_EOL;
