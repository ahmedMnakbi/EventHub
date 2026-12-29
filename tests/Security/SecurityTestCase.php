<?php

namespace App\Tests\Security;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Starts every test with empty tables, in the separate "eventhub_test" database only. */
abstract class SecurityTestCase extends WebTestCase
{
    private static bool $schemaCreated = false;

    protected KernelBrowser $client;
    protected EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);

        // Safety net: never empty the development database.
        $database = (string) $this->entityManager->getConnection()->getDatabase();
        self::assertStringContainsString('_test', $database);

        $metadata = $this->entityManager->getMetadataFactory()->getAllMetadata();
        if (!self::$schemaCreated) {
            $schemaTool = new SchemaTool($this->entityManager);
            $schemaTool->dropSchema($metadata);
            $schemaTool->createSchema($metadata);
            self::$schemaCreated = true;
        }

        // Recreating the tables for each test would be slow: they are only emptied.
        $connection = $this->entityManager->getConnection();
        $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($metadata as $entity) {
            $connection->executeStatement('DELETE FROM '.$connection->quoteSingleIdentifier(trim($entity->getTableName(), '`')));
        }
        $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
    }

    /** @param list<string> $roles */
    protected function createUser(string $email, array $roles = []): User
    {
        $user = (new User())
            ->setEmail($email)
            ->setFirstName('Test')
            ->setLastName('Test')
            ->setRoles($roles)
            ->setPassword('not-a-real-hash');
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }
}
