<?php

namespace App\Tests\Security;

use App\Entity\User;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class AccountTest extends SecurityTestCase
{
    private const PASSWORD = 'Mot2Passe!DeTest';

    private function createUserWithPassword(bool $active = true): User
    {
        $user = $this->createUser('client@example.test');
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, self::PASSWORD));
        $user->setIsActive($active);
        $this->entityManager->flush();

        return $user;
    }

    private function login(string $password): string
    {
        $crawler = $this->client->request('GET', '/connexion');
        $this->client->submit($crawler->selectButton('Se connecter')->form(['_username' => 'client@example.test', '_password' => $password]));
        $crawler = $this->client->followRedirect();

        return $crawler->filter('.alert-danger')->text('');
    }

    /** @param array<string, string> $values */
    private function submitProfile(array $values): void
    {
        $crawler = $this->client->request('GET', '/compte/modifier');
        $fields = [];
        foreach ($values as $name => $value) {
            $fields["profile_form[$name]"] = $value;
        }
        $this->client->submit($crawler->selectButton('Enregistrer')->form($fields));
    }

    private function savedEmail(): string
    {
        return (string) $this->entityManager->getConnection()->fetchOne('SELECT email FROM `user`');
    }

    public function testActiveAccountCanLogIn(): void
    {
        $this->createUserWithPassword();
        self::assertSame('', $this->login(self::PASSWORD));
        $this->client->request('GET', '/compte');
        self::assertResponseIsSuccessful();
    }

    public function testDisabledAccountCannotLogIn(): void
    {
        $this->createUserWithPassword(active: false);

        // With a wrong password, nothing says that the account exists and is disabled.
        self::assertStringNotContainsString('désactivé', $this->login('mauvais'));
        self::assertStringContainsString('désactivé', $this->login(self::PASSWORD));
        $this->client->request('GET', '/compte');
        self::assertResponseRedirects('/connexion');
    }

    public function testEmailChangeNeedsTheCurrentPassword(): void
    {
        $this->client->loginUser($this->createUserWithPassword());

        $this->submitProfile(['email' => 'nouveau@example.test', 'currentPassword' => 'mauvais']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('client@example.test', $this->savedEmail());

        $this->submitProfile(['email' => 'nouveau@example.test', 'currentPassword' => self::PASSWORD]);
        self::assertResponseRedirects('/compte');
        self::assertSame('nouveau@example.test', $this->savedEmail());
    }

    public function testEmptyProfileFieldsAreRefused(): void
    {
        $this->client->loginUser($this->createUserWithPassword());
        $this->submitProfile(['firstName' => '', 'lastName' => '', 'email' => '', 'currentPassword' => self::PASSWORD]);
        self::assertResponseStatusCodeSame(422);
    }

    public function testHugePageNumberIsNotAnError(): void
    {
        $this->client->loginUser($this->createUser('admin@example.test', [User::ROLE_ADMIN]));
        $this->client->request('GET', '/admin/evenements?page='.\PHP_INT_MAX);
        self::assertResponseIsSuccessful();
    }
}
