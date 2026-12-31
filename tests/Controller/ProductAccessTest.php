<?php

namespace App\Tests\Controller;

use App\Entity\Product;
use App\Tests\DatabaseTestCase;

class ProductAccessTest extends DatabaseTestCase
{
    /**
     * @dataProvider protectedUrls
     */
    public function testAnonymousIsRedirectedToLogin(string $url): void
    {
        $this->client->request('GET', $url);

        $this->assertResponseRedirects('http://localhost/connexion');
    }

    public function protectedUrls(): iterable
    {
        yield 'liste' => ['/espace/produits'];
        yield 'nouveau' => ['/espace/produits/nouveau'];
        yield 'espace' => ['/espace'];
    }

    public function testEmployeeCanCreateEditDeleteProduct(): void
    {
        $this->login($this->createUser('employe@test.fr', 'motdepasse1'));

        // create
        $crawler = $this->client->request('GET', '/espace/produits/nouveau');
        $this->assertResponseIsSuccessful();
        $this->client->submit($crawler->selectButton('Enregistrer')->form([
            'product[name]' => 'Clavier',
            'product[reference]' => 'CLV-001',
            'product[quantity]' => 12,
            'product[price]' => '199.90',
        ]));
        $this->assertResponseRedirects('/espace/produits');
        $crawler = $this->client->followRedirect();
        $this->assertSelectorTextContains('table', 'Clavier');

        $product = $this->em->getRepository(Product::class)->findOneBy(['reference' => 'CLV-001']);
        $this->assertNotNull($product);
        $id = $product->getId();

        // show
        $this->client->request('GET', "/espace/produits/$id");
        $this->assertResponseIsSuccessful();

        // edit
        $crawler = $this->client->request('GET', "/espace/produits/$id/modifier");
        $this->client->submit($crawler->selectButton('Enregistrer les modifications')->form([
            'product[name]' => 'Clavier mécanique',
        ]));
        $this->assertResponseRedirects('/espace/produits');
        $crawler = $this->client->followRedirect();
        $this->assertSelectorTextContains('table', 'Clavier mécanique');

        // delete (POST + CSRF from the list page)
        $this->client->submit($crawler->selectButton('Supprimer')->form());
        $this->assertResponseRedirects('/espace/produits');
        $this->em->clear();
        $this->assertNull($this->em->getRepository(Product::class)->find($id));
    }

    public function testDeleteRequiresPost(): void
    {
        $this->login($this->createUser('employe@test.fr', 'motdepasse1'));

        $this->client->request('GET', '/espace/produits/1/supprimer');

        $this->assertResponseStatusCodeSame(405);
    }

    public function testAdminCanListProducts(): void
    {
        $this->login($this->createUser('admin@test.fr', 'motdepasse1', ['ROLE_ADMIN']));

        $this->client->request('GET', '/espace/produits');

        $this->assertResponseIsSuccessful();
    }
}
