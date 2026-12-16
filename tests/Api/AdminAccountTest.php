<?php

namespace App\Tests\Api;

use App\Entity\AccountMember;
use App\Entity\User;

/** Backoffice : liens propriétaire / opérateur, et statistiques qui ne comptent pas les opérateurs comme abonnés. */
final class AdminAccountTest extends ApiTestCase
{
    private function json(string $method, string $uri): ?array
    {
        $this->client->request($method, $uri, [], [], ['HTTP_ACCEPT' => 'application/json']);
        $c = $this->client->getResponse()->getContent();

        return '' === $c ? null : json_decode($c, true);
    }

    private function actAsAdmin(): void
    {
        $this->actAs('admin@example.com');
        $this->em()->getRepository(User::class)->findOneBy(['email' => 'admin@example.com'])->setAdmin(true);
        $this->em()->flush();
        $this->em()->clear();
    }

    private function idOf(string $email): int
    {
        return $this->em()->getRepository(User::class)->findOneBy(['email' => $email])->getId();
    }

    public function testLaFicheDUnProprietaireIndiqueSonOperateur(): void
    {
        $this->linkOperator();
        $this->actAsAdmin();

        $owner = $this->json('GET', '/admin/users/'.$this->idOf('alice@example.com'));
        self::assertSame(['email' => 'op@example.com', 'status' => 'active'], $owner['operator']);
        self::assertNull($owner['ownerEmail']);
    }

    public function testLaFicheDUnOperateurIndiqueSonProprietaire(): void
    {
        $this->linkOperator();
        $this->actAsAdmin();

        $op = $this->json('GET', '/admin/users/'.$this->idOf('op@example.com'));
        self::assertSame('alice@example.com', $op['ownerEmail']);
        self::assertNull($op['operator']);
    }

    public function testUneInvitationEnAttenteApparaitChezLeProprietaireSeulement(): void
    {
        $em = $this->em();
        $owner = $em->getRepository(User::class)->findOneBy(['email' => 'alice@example.com']);
        $em->persist(new AccountMember($owner, 'futur@example.com', new \DateTimeImmutable('+7 days')));
        $em->flush();
        $em->clear();
        $this->actAsAdmin();

        $detail = $this->json('GET', '/admin/users/'.$this->idOf('alice@example.com'));
        self::assertSame(['email' => 'futur@example.com', 'status' => 'pending'], $detail['operator']);
    }

    public function testUnAccesRevoqueNApparaitPlus(): void
    {
        $this->linkOperator();
        $em = $this->em();
        $em->getRepository(AccountMember::class)->findOneBy([])->setStatus(AccountMember::REVOKED);
        $em->flush();
        $em->clear();
        $this->actAsAdmin();

        self::assertNull($this->json('GET', '/admin/users/'.$this->idOf('alice@example.com'))['operator']);
        self::assertNull($this->json('GET', '/admin/users/'.$this->idOf('op@example.com'))['ownerEmail']);
    }

    public function testLaListeCarrieLesLiens(): void
    {
        $this->linkOperator();
        $this->actAsAdmin();

        $items = $this->json('GET', '/admin/users?limit=100')['items'];
        $byEmail = array_column($items, null, 'email');
        self::assertSame('op@example.com', $byEmail['alice@example.com']['operator']['email']);
        self::assertSame('alice@example.com', $byEmail['op@example.com']['ownerEmail']);
        self::assertNull($byEmail['admin@example.com']['operator']);
    }

    public function testLesOperateursNeSontPasComptesCommeAbonnes(): void
    {
        $this->actAsAdmin();
        $before = $this->json('GET', '/admin/stats')['users'];

        $this->linkOperator('alice@example.com', 'op@example.com');
        $this->actAsAdmin();
        $after = $this->json('GET', '/admin/stats')['users'];

        // op@ est un compte de plus, mais ce n'est pas un abonné : le total et les gratuits n'augmentent pas.
        self::assertSame($before['total'], $after['total']);
        self::assertSame($before['free'], $after['free']);
        self::assertSame($before['newThisMonth'], $after['newThisMonth']);
        self::assertSame(1, $after['operators']);
    }

    public function testUneInvitationEnAttenteNEstPasUnOperateur(): void
    {
        $em = $this->em();
        $owner = $em->getRepository(User::class)->findOneBy(['email' => 'alice@example.com']);
        $em->persist(new AccountMember($owner, 'futur@example.com', new \DateTimeImmutable('+7 days')));
        $em->flush();
        $em->clear();
        $this->actAsAdmin();

        self::assertSame(0, $this->json('GET', '/admin/stats')['users']['operators']);
    }
}
