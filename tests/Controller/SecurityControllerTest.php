<?php

namespace App\Tests\Controller;

use App\Tests\DatabaseTestCase;

class SecurityControllerTest extends DatabaseTestCase
{
    private function submitLogin(string $email, string $password): void
    {
        $crawler = $this->client->request('GET', '/connexion');
        $form = $crawler->selectButton('Se connecter')->form([
            '_username' => $email,
            '_password' => $password,
        ]);
        $this->client->submit($form);
    }

    public function testLoginPageIsPublic(): void
    {
        $this->client->request('GET', '/connexion');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('input[name="_username"]');
        $this->assertSelectorExists('input[name="_password"]');
    }

    public function testAnonymousHomeRedirectsToLogin(): void
    {
        $this->client->request('GET', '/');

        $this->assertResponseRedirects('http://localhost/connexion');
    }

    public function testEmployeeLandsOnProducts(): void
    {
        $this->createUser('employe@test.fr', 'motdepasse1');

        $this->submitLogin('employe@test.fr', 'motdepasse1');

        $this->assertResponseRedirects('/espace/produits');
    }

    public function testAdminLandsOnAdmin(): void
    {
        $this->createUser('admin@test.fr', 'motdepasse1', ['ROLE_ADMIN']);

        $this->submitLogin('admin@test.fr', 'motdepasse1');

        $this->assertResponseRedirects('/admin');
    }

    public function testWrongPasswordShowsError(): void
    {
        $this->createUser('employe@test.fr', 'motdepasse1');

        $this->submitLogin('employe@test.fr', 'mauvais');

        $this->assertResponseRedirects('http://localhost/connexion');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.alert-danger', 'Identifiants invalides.');
    }

    public function testHomeSendsSignedInUserToTheirSpace(): void
    {
        $this->login($this->createUser('employe@test.fr', 'motdepasse1'));

        $this->client->request('GET', '/');

        $this->assertResponseRedirects('/espace/produits');
    }

    public function testLogout(): void
    {
        $this->login($this->createUser('employe@test.fr', 'motdepasse1'));

        $this->client->request('GET', '/deconnexion');
        $this->client->request('GET', '/');

        $this->assertResponseRedirects('http://localhost/connexion');
    }
}
