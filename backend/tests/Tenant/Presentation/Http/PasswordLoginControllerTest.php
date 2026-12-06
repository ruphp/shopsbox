<?php
declare(strict_types=1);

namespace App\Tests\Tenant\Presentation\Http;

use App\Tenant\Application\Contracts\AuthCodeDelivery;
use App\Tenant\Application\Contracts\AuthCodeRepository;
use App\Tenant\Application\Contracts\EntityFlusher;
use App\Tenant\Application\Contracts\UserPasswordRepository;
use App\Tenant\Application\Contracts\UuidGenerator;
use App\Tenant\Application\Dto\AuthenticatedUserView;
use App\Tenant\Application\UseCase\LoginWithPasswordUseCase;
use App\Tenant\Application\UseCase\RequestAuthCodeUseCase;
use App\Tenant\Application\UseCase\ResetPasswordUseCase;
use App\Tenant\Application\UseCase\VerifyAuthCodeUseCase;
use App\Tenant\Presentation\Http\Controller\PasswordAuthController;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;

final class PasswordLoginControllerTest extends TestCase
{
    public function testInvalidTokenNeverAuthenticatesAndReturnsRecoverableForm(): void
    {
        $users=$this->createMock(UserPasswordRepository::class);$users->expects(self::never())->method('authenticate');
        [$controller,$twig]=$this->controller($users,false);
        $twig->expects(self::once())->method('render')->with('tenant/password_login.html.twig',self::callback(fn(array $p):bool=>$p['email']==='owner@example.test'&&str_contains($p['error'],'устарела')&&!isset($p['password'])))->willReturn('form');
        $r=$this->request();$response=$controller->loginSubmit($r);
        self::assertSame(422,$response->getStatusCode());self::assertStringContainsString('no-store',$response->headers->get('Cache-Control'));
        self::assertFalse($r->getSession()->has('shopsbox_auth_email'));
    }

    public function testValidTokenStillRequiresCorrectCredentials(): void
    {
        $users=$this->createMock(UserPasswordRepository::class);$users->expects(self::once())->method('authenticate')->with('owner@example.test','password')->willReturn(null);
        [$controller,$twig]=$this->controller($users,true);
        $twig->expects(self::once())->method('render')->with('tenant/password_login.html.twig',self::callback(fn(array $p):bool=>$p['error']==='Неверный email или пароль.'))->willReturn('form');
        $r=$this->request();self::assertSame(422,$controller->loginSubmit($r)->getStatusCode());self::assertFalse($r->getSession()->has('shopsbox_auth_email'));
    }

    public function testValidTokenAndCredentialsAuthenticateNormally(): void
    {
        $users=$this->createMock(UserPasswordRepository::class);$users->expects(self::once())->method('authenticate')->willReturn(new AuthenticatedUserView('owner@example.test',null));
        [$controller,$twig]=$this->controller($users,true);$twig->expects(self::never())->method('render');
        $r=$this->request();$response=$controller->loginSubmit($r);
        self::assertSame('/owner',$response->headers->get('Location'));self::assertSame('owner@example.test',$r->getSession()->get('shopsbox_auth_email'));
    }

    public function testTokenRefreshIsPrivateAndDoesNotAuthenticate(): void
    {
        $users=$this->createMock(UserPasswordRepository::class);$users->expects(self::never())->method('authenticate');
        [$controller,$twig]=$this->controller($users,false);$twig->expects(self::never())->method('render');
        $response=$controller->loginToken();self::assertSame(['token'=>'fresh-csrf-token-for-unit-test'],json_decode($response->getContent(),true));
        self::assertStringContainsString('no-store',$response->headers->get('Cache-Control'));self::assertSame('Cookie',$response->headers->get('Vary'));
        self::assertFalse($response->headers->has('Access-Control-Allow-Origin'));
    }

    public function testLoginPageCannotBeCached(): void
    {
        [$controller,$twig]=$this->controller($this->createStub(UserPasswordRepository::class),true);$twig->expects(self::once())->method('render')->willReturn('form');
        self::assertStringContainsString('no-store',$controller->loginForm($this->request())->headers->get('Cache-Control'));
    }

    private function controller(UserPasswordRepository $users,bool $valid):array
    {
        $twig=$this->createMock(Environment::class);$csrf=$this->createStub(CsrfTokenManagerInterface::class);
        $csrf->method('isTokenValid')->willReturn($valid);$csrf->method('getToken')->willReturn(new CsrfToken('password_login','fresh-csrf-token-for-unit-test'));
        $codes=$this->createStub(AuthCodeRepository::class);$flusher=$this->createStub(EntityFlusher::class);
        return [new PasswordAuthController($twig,new LoginWithPasswordUseCase($users),new RequestAuthCodeUseCase($codes,$this->createStub(AuthCodeDelivery::class),$flusher,$this->createStub(UuidGenerator::class),'unit-secret','dev_flash','dev_flash'),new VerifyAuthCodeUseCase($codes,$flusher,'unit-secret'),new ResetPasswordUseCase($users,$flusher),$csrf),$twig];
    }

    private function request():Request
    {
        $r=Request::create('https://shopsbox.ru/auth/login','POST',['email'=>'owner@example.test','password'=>'password','_token'=>'old']);$r->setSession(new Session(new MockArraySessionStorage()));return $r;
    }
}
