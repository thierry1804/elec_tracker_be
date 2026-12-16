<?php

namespace App\Tests\Api;

use App\Entity\AccountMember;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

final class OperatorTest extends ApiTestCase
{
    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get('doctrine.orm.entity_manager');
    }

    /** Alice (propriétaire) invite op@ ; l'appartenance est active. Reste connecté en tant qu'alice. */
    private function linkOperator(string $owner = 'alice@example.com', string $operator = 'op@example.com'): void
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

    private function seedAlice(): void
    {
        $this->actAs('alice@example.com');
        $this->createCompteur('principal', 'Maison Alice');
        $this->request('POST', '/achats', $this->achatPayload('a1'));
        self::assertSame(201, $this->code(), $this->rawBody());
        $this->request('POST', '/releves', ['id' => 'r1', 'compteur' => '/compteurs/principal', 'date' => '2026-11-28T09:00:00.000Z', 'creditRestantKwh' => 10]);
        self::assertSame(201, $this->code(), $this->rawBody());
    }

    public function testOperatorReadsOwnersData(): void
    {
        $this->seedAlice();
        $this->linkOperator();
        $this->actAs('op@example.com');

        foreach (['/compteurs', '/achats', '/releves'] as $collection) {
            $list = $this->request('GET', $collection);
            self::assertSame(200, $this->code());
            self::assertSame(1, $list['hydra:totalItems'], $collection);
        }
        $this->request('GET', '/releves/r1');
        self::assertSame(200, $this->code());
    }

    public function testOperatorCreatesDataOwnedByOwner(): void
    {
        $this->seedAlice();
        $this->linkOperator();
        $this->actAs('op@example.com');

        $this->request('POST', '/releves', ['id' => 'r2', 'compteur' => '/compteurs/principal', 'date' => '2026-11-29T09:00:00.000Z', 'creditRestantKwh' => 9]);
        self::assertSame(201, $this->code(), $this->rawBody());

        $this->actAs('alice@example.com');
        $this->request('GET', '/releves/r2');
        self::assertSame(200, $this->code(), 'le relevé saisi par l\'opérateur appartient au propriétaire');
        $list = $this->request('GET', '/releves');
        self::assertSame(2, $list['hydra:totalItems']);
    }

    public function testOperatorCannotSeeAThirdPartyAccount(): void
    {
        $this->actAs('bob@example.com');
        $this->createCompteur('principal', 'Maison Bob');
        $this->seedAlice();
        $this->linkOperator();
        $this->actAs('op@example.com');

        $list = $this->request('GET', '/compteurs');
        self::assertSame(1, $list['hydra:totalItems']);
        self::assertSame('Maison Alice', $list['hydra:member'][0]['nom']);
    }

    public function testOperatorCannotWriteCompteursNorParametres(): void
    {
        $this->seedAlice();
        $this->linkOperator();
        $this->actAs('op@example.com');

        $this->request('POST', '/compteurs', ['id' => 'second', 'nom' => 'Autre', 'mode' => 'prepaye']);
        self::assertSame(403, $this->code());
        $this->request('PUT', '/compteurs/principal', ['id' => 'principal', 'nom' => 'Renommé', 'mode' => 'prepaye']);
        self::assertSame(403, $this->code());
        $this->request('DELETE', '/compteurs/principal');
        self::assertSame(403, $this->code());
        $this->request('PUT', '/parametres/1', ['budgetMensuelAr' => 1, 'uniteAffichage' => 'ar', 'arrondiMontant' => 'entier', 'periodeGraphiques' => '30', 'modePrincipal' => 'prepaye']);
        self::assertSame(403, $this->code());

        $this->request('GET', '/parametres/1');
        self::assertSame(200, $this->code(), 'la lecture des paramètres reste permise');

        $this->actAs('alice@example.com');
        $c = $this->request('GET', '/compteurs/principal');
        self::assertSame('Maison Alice', $c['nom']);
    }

    public function testOperatorCanEditAndDeleteReleveAndAchat(): void
    {
        $this->seedAlice();
        $this->linkOperator();
        $this->actAs('op@example.com');

        $this->request('PUT', '/achats/a1', $this->achatPayload('a1'));
        self::assertSame(200, $this->code(), $this->rawBody());
        $this->request('DELETE', '/achats/a1');
        self::assertSame(204, $this->code());
        $this->request('DELETE', '/releves/r1');
        self::assertSame(204, $this->code());
    }

    public function testOperatorCannotUseOwnerOnlyEndpoints(): void
    {
        $this->seedAlice();
        $this->linkOperator();
        $this->actAs('op@example.com');

        $this->request('PUT', '/ai/config', ['model' => 'x']);
        self::assertSame(403, $this->code());
        $this->request('GET', '/billing');
        self::assertSame(403, $this->code());
        $this->request('POST', '/billing/requests', ['months' => 1, 'method' => 'mvola', 'reference' => 'ABC']);
        self::assertSame(403, $this->code());
        $this->import(['compteurs' => [], 'achats' => [], 'releves' => []]);
        self::assertSame(403, $this->code());
    }

    public function testFormerOperatorWhoseAccessIsCutIsOwnerOfHisOwnSpace(): void
    {
        $this->seedAlice();
        $this->linkOperator();
        $em = $this->em();
        $em->getRepository(User::class)->findOneBy(['email' => 'alice@example.com'])->setPlan(User::PLAN_FREE, null);
        $em->flush();
        $em->clear();

        $this->actAs('op@example.com');
        $this->createCompteur('mien', 'Mon compteur');
        $this->request('GET', '/billing');
        self::assertSame(200, $this->code(), "accès coupé : plus restreint comme opérateur");
    }

    public function testOwnerWithoutOperatorIsUnchanged(): void
    {
        $this->seedAlice();
        $this->actAs('alice@example.com');
        $list = $this->request('GET', '/releves');
        self::assertSame(1, $list['hydra:totalItems']);
    }

    public function testOperatorSeesNothingOnceOwnerPremiumExpired(): void
    {
        $this->seedAlice();
        $this->linkOperator();

        $em = $this->em();
        $em->getRepository(User::class)->findOneBy(['email' => 'alice@example.com'])->setPlan(User::PLAN_FREE, null);
        $em->flush();
        $em->clear();

        $this->actAs('op@example.com');
        foreach (['/compteurs', '/achats', '/releves'] as $collection) {
            $list = $this->request('GET', $collection);
            self::assertSame(0, $list['hydra:totalItems'], $collection);
        }
    }

    public function testPendingOrRevokedMemberSeesNothing(): void
    {
        $this->seedAlice();
        $this->linkOperator();
        $em = $this->em();
        $m = $em->getRepository(AccountMember::class)->findOneBy([]);
        $m->setStatus(AccountMember::REVOKED);
        $em->flush();
        $em->clear();

        $this->actAs('op@example.com');
        $list = $this->request('GET', '/releves');
        self::assertSame(0, $list['hydra:totalItems']);
    }
}
