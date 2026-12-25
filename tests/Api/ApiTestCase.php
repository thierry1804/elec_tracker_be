<?php

namespace App\Tests\Api;

use App\Auth\SessionManager;
use App\Entity\AccountMember;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;

abstract class ApiTestCase extends WebTestCase
{
    protected KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get('doctrine.orm.entity_manager');
        $tool = new SchemaTool($em);
        $metadata = $em->getMetadataFactory()->getAllMetadata();
        // Clés étrangères coupées le temps de recréer le schéma : DBAL peut supprimer une table avant celles qui la
        // référencent, et SchemaTool ignore alors l'échec du DROP suivant.
        $em->getConnection()->executeStatement('PRAGMA foreign_keys = OFF');
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);
        $em->getConnection()->executeStatement('PRAGMA foreign_keys = ON');
        $em->clear();

        $this->actAs('alice@example.com');
    }

    /** Ouvre une session pour cet utilisateur (créé au besoin) et l'envoie désormais en cookie. */
    protected function actAs(string $email): void
    {
        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get('doctrine.orm.entity_manager');
        $user = $em->getRepository(User::class)->findOneBy(['email' => $email]);
        if (null === $user) {
            $user = new User('sub-'.$email, $email);
            // Comptes de test en premium : les anciens tests ne doivent pas rencontrer les limites du plan gratuit.
            $user->setPlan(User::PLAN_PREMIUM, null);
            $em->persist($user);
            $em->flush();
        }
        $token = static::getContainer()->get(SessionManager::class)->create($user)['token'];
        $em->clear();

        $this->client->getCookieJar()->clear();
        $this->client->getCookieJar()->set(new Cookie(SessionManager::COOKIE, $token, null, '/', 'localhost'));
    }

    protected function em(): EntityManagerInterface
    {
        return static::getContainer()->get('doctrine.orm.entity_manager');
    }

    /** Fait de $operator un opérateur actif du compte de $owner (comptes créés au besoin). Reste connecté en tant que $owner. */
    protected function linkOperator(string $owner = 'alice@example.com', string $operator = 'op@example.com'): void
    {
        $this->actAs($operator);
        $this->actAs($owner);
        $em = $this->em();
        $o = $em->getRepository(User::class)->findOneBy(['email' => $owner]);
        $op = $em->getRepository(User::class)->findOneBy(['email' => $operator]);
        $m = new AccountMember($o, $operator, new \DateTimeImmutable('+7 days'));
        $m->setMember($op)->setStatus(AccountMember::ACTIVE);
        $em->persist($m);
        $em->flush();
        $em->clear();
    }

    protected function anonymous(): void
    {
        $this->client->getCookieJar()->clear();
    }

    /** @return array<string, mixed>|null */
    protected function request(string $method, string $uri, ?array $body = null, array $headers = []): ?array
    {
        $server = ['HTTP_ACCEPT' => 'application/ld+json', 'CONTENT_TYPE' => 'application/ld+json'];
        foreach ($headers as $name => $value) {
            $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
        }
        $this->client->request($method, $uri, [], [], $server, null === $body ? null : json_encode($body, JSON_THROW_ON_ERROR));

        $content = $this->client->getResponse()->getContent();

        return '' === $content ? null : json_decode($content, true);
    }

    /** POST /import (JSON simple, Content-Type application/json). */
    protected function import(array $body): ?array
    {
        $this->client->request('POST', '/import', [], [], ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'], json_encode($body, JSON_THROW_ON_ERROR));
        $content = $this->client->getResponse()->getContent();

        return '' === $content ? null : json_decode($content, true);
    }

    protected function code(): int
    {
        return $this->client->getResponse()->getStatusCode();
    }

    protected function rawBody(): string
    {
        return (string) $this->client->getResponse()->getContent();
    }

    protected function createCompteur(string $id = 'principal', string $nom = 'Principal'): void
    {
        $this->request('POST', '/compteurs', ['id' => $id, 'nom' => $nom, 'mode' => 'prepaye']);
        self::assertSame(201, $this->code(), $this->rawBody());
    }

    protected function achatPayload(string $id, string $compteur = 'principal'): array
    {
        return [
            'id' => $id,
            'compteur' => '/compteurs/'.$compteur,
            'date' => '2026-11-28T09:00:00.000Z',
            'montantAr' => 20000,
            'creditKwh' => 52.5,
            'prixUnitaireArPerKwh' => 380.9524,
        ];
    }
}
