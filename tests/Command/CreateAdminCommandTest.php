<?php

namespace App\Tests\Command;

use App\Tests\DatabaseTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class CreateAdminCommandTest extends DatabaseTestCase
{
    private function runCommand(array $args): CommandTester
    {
        $application = new Application(static::$kernel);
        $tester = new CommandTester($application->find('app:create-admin'));
        $tester->execute($args);

        return $tester;
    }

    public function testCreatesAdmin(): void
    {
        $tester = $this->runCommand(['email' => 'admin@test.fr', 'password' => 'secret123', 'fullName' => 'Admin Test']);

        $this->assertSame(0, $tester->getStatusCode());
        $user = $this->findUser('admin@test.fr');
        $this->assertNotNull($user);
        $this->assertTrue($user->isAdmin());
        $this->assertSame('Admin Test', $user->getFullName());
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        $this->assertTrue($hasher->isPasswordValid($user, 'secret123'));
    }

    public function testRefusesDuplicateEmail(): void
    {
        $this->runCommand(['email' => 'admin@test.fr', 'password' => 'secret123', 'fullName' => 'Admin Test']);
        $tester = $this->runCommand(['email' => 'admin@test.fr', 'password' => 'other123', 'fullName' => 'Autre']);

        $this->assertSame(1, $tester->getStatusCode());
        $this->assertStringContainsString('existe déjà', $tester->getDisplay());
    }
}
