<?php
declare(strict_types=1);
ob_start();require __DIR__.'/appearance-preview-fixture.php';$fixture=json_decode(ob_get_clean(),true,512,JSON_THROW_ON_ERROR);
$id=static fn()=>Symfony\Component\Uid\Uuid::v7()->toRfc4122();$tag=bin2hex(random_bytes(3));$email='new-style-'.$tag.'@example.test';$slug='new-style-'.$tag;
$hasher=new Symfony\Component\PasswordHasher\Hasher\UserPasswordHasher(new Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactory([App\Tenant\Infrastructure\Persistence\Doctrine\Entity\User::class=>['algorithm'=>'bcrypt','cost'=>4]]));
$starter=new App\Tenant\Infrastructure\Persistence\Doctrine\StoreStarterContent($em,new App\FileStorage\Infrastructure\Persistence\Doctrine\Repository\DoctrineMediaFolderRepository($em->getConnection()));
$registration=new App\Tenant\Infrastructure\Persistence\Doctrine\Repository\DoctrineOwnerRegistrationRepository($em,'dev',$hasher,$starter);
$storeId=$id();$registration->register($id(),$storeId,$id(),'New owner',$email,'+7999'.random_int(1000000,9999999),'Новый магазин',$slug,$slug.'.shopsbox.ru','Asia/Yekaterinburg','Workflow-local-2026!');$em->flush();$em->clear();
$repo=new App\Tenant\Infrastructure\Persistence\Doctrine\Repository\DoctrineStoreRepository($em);$first=$repo->findSettingsByOwnerEmail($email);$second=$repo->findSettingsByOwnerEmail($email);
if($first->themeSettings!==$second->themeSettings||!isset(App\Tenant\Application\Service\StoreStylePresets::all()[$first->themeSettings['style_preset']]))throw new RuntimeException('Starter style is not stable');
if(App\Tenant\Application\Dto\StoreLaunchProgress::fromSettings($first,0)->appearanceReady)throw new RuntimeException('Default style completed an onboarding step');
$fixture['new']=['email'=>$email,'store'=>$storeId,'slug'=>$slug,'style'=>$first->themeSettings['style_preset']];echo json_encode($fixture,JSON_THROW_ON_ERROR)."\n";
