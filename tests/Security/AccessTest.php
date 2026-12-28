<?php

namespace App\Tests\Security;

use App\Entity\Category;
use App\Entity\User;
use PHPUnit\Framework\Attributes\DataProvider;

class AccessTest extends SecurityTestCase
{
    /** @return iterable<array{string}> */
    public static function adminPages(): iterable
    {
        yield ['/admin'];
        yield ['/admin/categories'];
        yield ['/admin/lieux'];
        yield ['/admin/evenements'];
    }

    #[DataProvider('adminPages')]
    public function testVisitorIsSentToLogin(string $url): void
    {
        $this->client->request('GET', $url);
        self::assertResponseRedirects('/connexion');
    }

    #[DataProvider('adminPages')]
    public function testCustomerIsRefused(string $url): void
    {
        $this->client->loginUser($this->createUser('client@example.test'));
        $this->client->request('GET', $url);
        self::assertResponseStatusCodeSame(403);
    }

    #[DataProvider('adminPages')]
    public function testAdminIsAllowed(string $url): void
    {
        $this->client->loginUser($this->createUser('admin@example.test', [User::ROLE_ADMIN]));
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
    }

    public function testDisabledAccountLosesItsOpenSession(): void
    {
        $user = $this->createUser('client@example.test');
        $this->client->loginUser($user);
        $this->client->request('GET', '/compte');
        self::assertResponseIsSuccessful();

        // An administrator disables the account while the user is still connected.
        $this->entityManager->getConnection()->update('`user`', ['is_active' => 0], ['id' => $user->getId()]);

        $this->client->request('GET', '/compte');
        self::assertResponseRedirects('/connexion');
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/compte');
        self::assertResponseRedirects('/connexion');
    }

    public function testDeleteNeedsPostAndValidCsrfToken(): void
    {
        $category = (new Category())->setName('Concerts');
        $this->entityManager->persist($category);
        $this->entityManager->flush();
        $url = '/admin/categories/'.$category->getId().'/supprimer';
        $repository = $this->entityManager->getRepository(Category::class);

        $this->client->loginUser($this->createUser('admin@example.test', [User::ROLE_ADMIN]));

        $this->client->request('GET', $url);
        self::assertResponseStatusCodeSame(405);

        $this->client->request('POST', $url, ['_token' => 'faux-jeton']);
        self::assertSame(1, $repository->count([]));

        $crawler = $this->client->request('GET', '/admin/categories');
        $this->client->submit($crawler->filter('form[action="'.$url.'"]')->form());
        self::assertSame(0, $repository->count([]));
    }
}
