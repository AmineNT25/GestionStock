<?php

namespace App\Tests\Controller\Admin;

use App\Entity\User;
use App\Tests\DatabaseTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class EmployeeControllerTest extends DatabaseTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->createUser('admin@test.fr', 'motdepasse1', ['ROLE_ADMIN'], 'Chef');
    }

    private function passwordIsValid(User $user, string $plain): bool
    {
        return static::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($user, $plain);
    }

    /**
     * @dataProvider adminUrls
     */
    public function testEmployeeGetsForbidden(string $url): void
    {
        $this->login($this->createUser('employe@test.fr', 'motdepasse1'));

        $this->client->request('GET', $url);

        $this->assertResponseStatusCodeSame(403);
    }

    public function adminUrls(): iterable
    {
        yield 'dashboard' => ['/admin'];
        yield 'liste' => ['/admin/employes'];
        yield 'nouveau' => ['/admin/employes/nouveau'];
    }

    public function testAnonymousIsRedirectedToLogin(): void
    {
        $this->client->request('GET', '/admin/employes');

        $this->assertResponseRedirects('http://localhost/connexion');
    }

    public function testDashboardShowsCounts(): void
    {
        $this->createUser('employe@test.fr', 'motdepasse1');
        $this->login($this->admin);

        $this->client->request('GET', '/admin');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('[data-count="employees"]', '2');
        $this->assertSelectorTextContains('[data-count="products"]', '0');
    }

    public function testListShowsUsersWithRole(): void
    {
        $this->createUser('employe@test.fr', 'motdepasse1', [], 'Sara Employée');
        $this->login($this->admin);

        $this->client->request('GET', '/admin/employes');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('table', 'Sara Employée');
        $this->assertSelectorTextContains('table', 'Employé');
        $this->assertSelectorTextContains('table', 'Administrateur');
    }

    public function testAdminCreatesEmployeeWhoCanLogIn(): void
    {
        $this->login($this->admin);

        $crawler = $this->client->request('GET', '/admin/employes/nouveau');
        $this->client->submit($crawler->selectButton('Enregistrer')->form([
            'employee[fullName]' => 'Nouvel Employé',
            'employee[email]' => 'nouveau@test.fr',
            'employee[plainPassword][first]' => 'motdepasse2',
            'employee[plainPassword][second]' => 'motdepasse2',
        ]));

        $this->assertResponseRedirects('/admin/employes');
        $user = $this->findUser('nouveau@test.fr');
        $this->assertNotNull($user);
        $this->assertFalse($user->isAdmin());
        $this->assertTrue($this->passwordIsValid($user, 'motdepasse2'));
    }

    public function testNewEmployeeRequiresPassword(): void
    {
        $this->login($this->admin);

        $crawler = $this->client->request('GET', '/admin/employes/nouveau');
        $this->client->submit($crawler->selectButton('Enregistrer')->form([
            'employee[fullName]' => 'Sans Mot',
            'employee[email]' => 'sans@test.fr',
        ]));

        $this->assertResponseStatusCodeSame(422);
        $this->assertNull($this->findUser('sans@test.fr'));
    }

    public function testDuplicateEmailShowsError(): void
    {
        $this->login($this->admin);

        $crawler = $this->client->request('GET', '/admin/employes/nouveau');
        $this->client->submit($crawler->selectButton('Enregistrer')->form([
            'employee[fullName]' => 'Doublon',
            'employee[email]' => 'admin@test.fr',
            'employee[plainPassword][first]' => 'motdepasse2',
            'employee[plainPassword][second]' => 'motdepasse2',
        ]));

        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('body', 'Cet email est déjà utilisé.');
    }

    public function testEditWithoutPasswordKeepsPassword(): void
    {
        $employee = $this->createUser('employe@test.fr', 'motdepasse1', [], 'Ancien Nom');
        $hashBefore = $employee->getPassword();
        $this->login($this->admin);

        $crawler = $this->client->request('GET', '/admin/employes/'.$employee->getId().'/modifier');
        $this->client->submit($crawler->selectButton('Enregistrer')->form([
            'employee[fullName]' => 'Nouveau Nom',
        ]));

        $this->assertResponseRedirects('/admin/employes');
        $user = $this->findUser('employe@test.fr');
        $this->assertSame('Nouveau Nom', $user->getFullName());
        $this->assertSame($hashBefore, $user->getPassword());
    }

    public function testEditWithPasswordChangesIt(): void
    {
        $employee = $this->createUser('employe@test.fr', 'motdepasse1');
        $this->login($this->admin);

        $crawler = $this->client->request('GET', '/admin/employes/'.$employee->getId().'/modifier');
        $this->client->submit($crawler->selectButton('Enregistrer')->form([
            'employee[plainPassword][first]' => 'nouveaumdp9',
            'employee[plainPassword][second]' => 'nouveaumdp9',
        ]));

        $this->assertResponseRedirects('/admin/employes');
        $this->assertTrue($this->passwordIsValid($this->findUser('employe@test.fr'), 'nouveaumdp9'));
    }

    public function testAdminCanPromoteEmployee(): void
    {
        $employee = $this->createUser('employe@test.fr', 'motdepasse1');
        $this->login($this->admin);

        $crawler = $this->client->request('GET', '/admin/employes/'.$employee->getId().'/modifier');
        $form = $crawler->selectButton('Enregistrer')->form();
        $form['employee[admin]']->tick();
        $this->client->submit($form);

        $this->assertTrue($this->findUser('employe@test.fr')->isAdmin());
    }

    public function testAdminDeletesEmployee(): void
    {
        $this->createUser('employe@test.fr', 'motdepasse1', [], 'A Supprimer');
        $this->login($this->admin);

        $crawler = $this->client->request('GET', '/admin/employes');
        $row = $crawler->filter('tr:contains("A Supprimer")');
        $this->client->submit($row->selectButton('Supprimer')->form());

        $this->assertResponseRedirects('/admin/employes');
        $this->assertNull($this->findUser('employe@test.fr'));
    }

    public function testDeleteWithBadTokenIsRefused(): void
    {
        $employee = $this->createUser('employe@test.fr', 'motdepasse1');
        $this->login($this->admin);

        $this->client->request('POST', '/admin/employes/'.$employee->getId().'/supprimer', ['token' => 'faux']);

        $this->assertNotNull($this->findUser('employe@test.fr'));
    }

    public function testAdminCannotDeleteSelf(): void
    {
        $this->login($this->admin);

        $crawler = $this->client->request('GET', '/admin/employes');
        $form = $crawler->filter('form[action$="/'.$this->admin->getId().'/supprimer"]')->form();
        $this->client->submit($form);

        $this->assertResponseRedirects('/admin/employes');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.alert-danger', 'Vous ne pouvez pas supprimer votre propre compte.');
        $this->assertNotNull($this->findUser('admin@test.fr'));
    }

    public function testAdminCannotRemoveOwnAdminRole(): void
    {
        $this->login($this->admin);

        $crawler = $this->client->request('GET', '/admin/employes/'.$this->admin->getId().'/modifier');
        $form = $crawler->selectButton('Enregistrer')->form();
        $form['employee[admin]']->untick();
        $form['employee[fullName]'] = 'Nom Change';
        $this->client->submit($form);

        $this->assertResponseRedirects('/admin/employes');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.alert-danger', 'Vous ne pouvez pas retirer votre propre rôle administrateur.');
        $user = $this->findUser('admin@test.fr');
        $this->assertTrue($user->isAdmin());
        $this->assertSame('Chef', $user->getFullName());
    }

    /**
     * @dataProvider blankFields
     */
    public function testEditWithBlankFieldShowsError(string $field): void
    {
        $employee = $this->createUser('employe@test.fr', 'motdepasse1', [], 'Ancien Nom');
        $this->login($this->admin);

        $crawler = $this->client->request('GET', '/admin/employes/'.$employee->getId().'/modifier');
        $this->client->submit($crawler->selectButton('Enregistrer')->form(["employee[$field]" => '']));

        $this->assertResponseStatusCodeSame(422);
        $user = $this->findUser('employe@test.fr');
        $this->assertSame('Ancien Nom', $user->getFullName());
    }

    public function blankFields(): iterable
    {
        yield 'nom' => ['fullName'];
        yield 'email' => ['email'];
    }

    public function testRefusedSelfDemotionKeepsAdminSignedIn(): void
    {
        $this->login($this->admin);

        $crawler = $this->client->request('GET', '/admin/employes/'.$this->admin->getId().'/modifier');
        $form = $crawler->selectButton('Enregistrer')->form();
        $form['employee[admin]']->untick();
        $form['employee[email]'] = 'autre@test.fr';
        $this->client->submit($form);
        $this->client->followRedirect();

        $this->client->request('GET', '/admin');
        $this->assertResponseIsSuccessful();
        $this->assertSame('admin@test.fr', $this->findUser('admin@test.fr')?->getEmail());
    }

    public function testInvalidSelfEditKeepsAdminSignedIn(): void
    {
        $this->createUser('pris@test.fr', 'motdepasse1');
        $this->login($this->admin);

        $crawler = $this->client->request('GET', '/admin/employes/'.$this->admin->getId().'/modifier');
        $this->client->submit($crawler->selectButton('Enregistrer')->form(['employee[email]' => 'pris@test.fr']));
        $this->assertResponseStatusCodeSame(422);

        $this->client->request('GET', '/admin');
        $this->assertResponseIsSuccessful();
    }

    public function testAdminNavLinksShown(): void
    {
        $this->login($this->admin);

        $this->client->request('GET', '/espace/produits');

        $this->assertSelectorExists('nav a[href="/admin/employes"]');
        $this->assertSelectorExists('nav a[href="/admin"]');
    }

    public function testEmployeeNavHasNoAdminLinks(): void
    {
        $this->login($this->createUser('employe@test.fr', 'motdepasse1'));

        $this->client->request('GET', '/espace/produits');

        $this->assertSelectorNotExists('nav a[href="/admin/employes"]');
    }
}
