<?php

namespace App\Tests\Form;

use App\Form\PasswordConstraints;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

/** The minimum announced to the user must be a length that is really accepted. */
class PasswordConstraintsTest extends TestCase
{
    public function testAnnouncedMinimumIsAccepted(): void
    {
        self::assertStringContainsString('13 caractères', PasswordConstraints::HELP);
        self::assertSame(0, $this->countErrors('aB3!dE5?gH7#j'));
        self::assertGreaterThan(0, $this->countErrors('aB3!dE5?gH7#'));
    }

    public function testWeakPasswordsAreRefused(): void
    {
        foreach (['', 'motdepasse', 'aaaaaaaaaaaaaaaaaaaa'] as $password) {
            self::assertGreaterThan(0, $this->countErrors($password), $password);
        }
    }

    private function countErrors(string $password): int
    {
        return count(Validation::createValidator()->validate($password, PasswordConstraints::all()));
    }
}
