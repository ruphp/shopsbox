<?php

declare(strict_types=1);

namespace App\Tests\Tenant\Presentation;

use App\Catalog\Application\Contracts\ProductRepository;
use App\Tenant\Application\Contracts\StoreRepository;
use App\Tenant\Application\Dto\StoreSettingsView;
use App\Tenant\Application\UseCase\ShowStoreSettingsUseCase;
use App\Tenant\Presentation\Twig\StoreLaunchExtension;
use App\Tenant\Application\Service\StoreLaunchFlow;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

final class StoreLaunchExtensionTest extends TestCase
{
    public function testAnonymousAndMissingRequestExposeNoState(): void
    {
        $requests = new RequestStack();
        $stores = $this->createMock(StoreRepository::class);
        $stores->expects(self::never())->method('findSettingsByOwnerEmail');
        $products = $this->createMock(ProductRepository::class);
        $products->expects(self::never())->method('countByStore');
        $extension = new StoreLaunchExtension($requests, $this->flow($stores, $products));
        self::assertNull($extension->progress());
        $requests->push($this->request(null));
        self::assertNull($extension->progress());
    }

    public function testPersistedStateIsCachedOnlyWithinCurrentRequestAndStore(): void
    {
        $requests = new RequestStack();
        $requests->push($this->request('first@example.test'));
        $stores = $this->createMock(StoreRepository::class);
        $stores->expects(self::exactly(2))->method('findSettingsByOwnerEmail')->willReturnCallback(fn (string $email) => $this->settings($email === 'first@example.test' ? 'first' : 'second'));
        $products = $this->createMock(ProductRepository::class);
        $products->expects(self::exactly(2))->method('countByStore')->willReturnMap([['first', 3], ['second', 0]]);
        $products->expects(self::exactly(2))->method('countPublishedByStore')->willReturnMap([['first', 1], ['second', 0]]);
        $products->expects(self::never())->method('listByStore');
        $extension = new StoreLaunchExtension($requests, $this->flow($stores, $products));
        $first = $extension->progress();
        self::assertSame($first, $extension->progress());
        self::assertSame(3, $first->productCount);
        self::assertFalse($first->detailsReady);
        $requests->pop();
        $requests->push($this->request('second@example.test'));
        self::assertSame(0, $extension->progress()->productCount);
    }

    public function testFormValuesCannotMarkUnsavedDetailsDone(): void
    {
        $requests = new RequestStack();
        $request = $this->request('first@example.test');
        $request->request->add(['public_description' => 'Unsaved', 'contact_email' => 'unsaved@example.test', 'contact_phone' => '+70000000000']);
        $requests->push($request);
        $stores = $this->createStub(StoreRepository::class);
        $stores->method('findSettingsByOwnerEmail')->willReturn($this->settings('first'));
        $products = $this->createStub(ProductRepository::class);
        $products->method('countByStore')->willReturn(0);
        self::assertFalse((new StoreLaunchExtension($requests, $this->flow($stores, $products)))->progress()->detailsReady);
    }

    public function testMissingOwnerStoreDoesNotReadAnotherStoreOrInventState(): void
    {
        $requests = new RequestStack();
        $requests->push($this->request('missing@example.test'));
        $stores = $this->createStub(StoreRepository::class);
        $stores->method('findSettingsByOwnerEmail')->willReturn(null);
        $products = $this->createMock(ProductRepository::class);
        $products->expects(self::never())->method('countByStore');
        self::assertNull((new StoreLaunchExtension($requests, $this->flow($stores, $products)))->progress());
    }

    public function testRenderedContractContainsOnlyEnumsAndOpaqueContext(): void
    {
        $requests = new RequestStack();
        $requests->push($this->request('first@example.test'));
        $stores = $this->createStub(StoreRepository::class);
        $stores->method('findSettingsByOwnerEmail')->willReturn($this->settings('private-store-id'));
        $products = $this->createStub(ProductRepository::class);
        $products->method('countByStore')->willReturn(1);
        $products->method('countPublishedByStore')->willReturn(1);
        $twig = new Environment(new FilesystemLoader(dirname(__DIR__, 3).'/templates'), ['strict_variables' => true]);
        $twig->addExtension(new StoreLaunchExtension($requests, $this->flow($stores, $products)));
        $html = $twig->render('tenant/_owner_launch_state.html.twig');
        $dom = new \DOMDocument();
        $dom->loadHTML($html);
        $holder = $dom->getElementsByTagName('div');
        self::assertCount(1, $holder);
        $node = $holder->item(0);
        self::assertTrue($node->hasAttribute('hidden'));
        self::assertSame('store-launch', $node->getAttribute('data-onboarding'));
        foreach (['details' => 'pending', 'products' => 'done', 'appearance' => 'pending', 'publication' => 'pending'] as $key => $value) self::assertSame($value, $node->getAttribute('data-launch-'.$key));
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $node->getAttribute('data-onboarding-context'));
        self::assertStringNotContainsString('private-store-id', $html);
        self::assertStringNotContainsString('first@example.test', $html);
        self::assertStringNotContainsString('<script', $html);
        self::assertSame('', $node->textContent);
    }

    private function request(?string $email): Request
    {
        $request = Request::create('/owner');
        $request->setSession(new Session(new MockArraySessionStorage()));
        if ($email !== null) $request->getSession()->set('shopsbox_auth_email', $email);
        return $request;
    }

    public function testGuidedContractExposesOnlyThreePersistedStates(): void
    {
        $settings = new StoreSettingsView('private-tenant','private-store','Private name','private-slug','private.test','draft','RUB','UTC','Private description','private@example.test','+79991234567',themeSettings:['launch_setup'=>['version'=>3,'details_saved'=>true],'starter_preset'=>true]);
        $progress = \App\Tenant\Application\Dto\StoreLaunchProgress::fromSettings($settings,10);
        $twig = new Environment(new FilesystemLoader(dirname(__DIR__,3).'/templates'),['strict_variables'=>true]);
        $twig->addFunction(new \Twig\TwigFunction('owner_launch_progress',static fn()=>$progress));
        $html = $twig->render('tenant/_owner_launch_state.html.twig');
        $dom = new \DOMDocument();$dom->loadHTML($html);$node=$dom->getElementsByTagName('div')->item(0);
        self::assertSame('3',$node->getAttribute('data-launch-version'));
        self::assertSame('done',$node->getAttribute('data-launch-details'));
        self::assertSame('pending',$node->getAttribute('data-launch-appearance'));
        self::assertSame('pending',$node->getAttribute('data-launch-publication'));
        self::assertFalse($node->hasAttribute('data-launch-products'));
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/',$node->getAttribute('data-onboarding-context'));
        $stages = $dom->getElementsByTagName('span');
        self::assertCount(3, $stages);
        foreach (['details'=>'done','appearance'=>'pending','publication'=>'pending'] as $index => $state) {
            $stage = $stages->item(array_search($index, ['details','appearance','publication'], true));
            self::assertTrue($stage->hasAttribute('hidden'));
            self::assertSame($index, $stage->getAttribute('data-launch-stage'));
            self::assertSame($state, $stage->getAttribute('data-launch-state'));
            self::assertSame($node->getAttribute('data-onboarding-context'), $stage->getAttribute('data-onboarding-context'));
        }
        foreach (['private-tenant','private-store','Private name','Private description','private@example.test','+79991234567'] as $value) self::assertStringNotContainsString($value,$html);
    }

    private function flow(StoreRepository $stores, ProductRepository $products): StoreLaunchFlow
    {
        return new StoreLaunchFlow(new ShowStoreSettingsUseCase($stores), $products, $this->createStub(Connection::class));
    }

    private function settings(string $store): StoreSettingsView
    {
        return new StoreSettingsView('tenant', $store, 'Shop', 'shop', 'shop.test', 'draft', 'RUB', 'UTC', null, null, null);
    }
}
