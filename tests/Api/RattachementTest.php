<?php

namespace App\Tests\Api;

/** Rattachement d'un compteur divisionnaire à un compteur principal. */
final class RattachementTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->creer('principal');
        $this->creer('a');
        $this->creer('b');
    }

    private function creer(string $id, string $mode = 'postpaye'): void
    {
        $this->request('POST', '/compteurs', ['id' => $id, 'nom' => ucfirst($id), 'mode' => $mode]);
        self::assertSame(201, $this->code(), $this->rawBody());
    }

    private function put(string $id, array $champs = [], string $mode = 'postpaye'): void
    {
        $this->request('PUT', '/compteurs/'.$id, ['id' => $id, 'nom' => ucfirst($id), 'mode' => $mode] + $champs);
    }

    private function rattacher(string $id, ?string $parent, string $mode = 'postpaye'): void
    {
        $this->put($id, ['parent' => null === $parent ? null : '/compteurs/'.$parent], $mode);
    }

    private function assertParent(?string $attendu, string $id): void
    {
        $compteur = $this->request('GET', '/compteurs/'.$id);
        self::assertSame(200, $this->code(), $this->rawBody());
        self::assertArrayHasKey('parent', $compteur);
        self::assertSame(null === $attendu ? null : '/compteurs/'.$attendu, $compteur['parent']);
    }

    public function testUnCompteurSansParentRenvoieNull(): void
    {
        $this->assertParent(null, 'a');
    }

    public function testOnPeutRattacherEtDetacher(): void
    {
        $this->rattacher('a', 'principal');
        self::assertSame(200, $this->code(), $this->rawBody());
        $this->assertParent('principal', 'a');

        $this->rattacher('a', null);
        self::assertSame(200, $this->code(), $this->rawBody());
        $this->assertParent(null, 'a');
    }

    public function testOnPeutRattacherDesLaCreation(): void
    {
        $this->request('POST', '/compteurs', ['id' => 'c', 'nom' => 'C', 'mode' => 'postpaye', 'parent' => '/compteurs/principal']);
        self::assertSame(201, $this->code(), $this->rawBody());
        $this->assertParent('principal', 'c');
    }

    public function testUnPutSansParentConserveLeRattachement(): void
    {
        $this->rattacher('a', 'principal');
        $this->put('a');
        self::assertSame(200, $this->code(), $this->rawBody());
        $this->assertParent('principal', 'a');
    }

    public function testRefus(): void
    {
        $this->creer('prepaye', 'prepaye');

        $this->rattacher('a', 'a');
        $this->assertRefus('lui-même');

        $this->rattacher('a', 'principal');
        self::assertSame(200, $this->code(), $this->rawBody());

        $this->rattacher('b', 'a');
        $this->assertRefus('déjà un compteur divisionnaire');

        $this->rattacher('principal', 'b');
        $this->assertRefus('a des compteurs divisionnaires');

        $this->rattacher('prepaye', 'principal', 'prepaye');
        $this->assertRefus('postpayé');

        $this->rattacher('b', 'prepaye');
        $this->assertRefus('postpayé');

        $this->put('principal', [], 'prepaye');
        $this->assertRefus('postpayé');

        $this->put('a', [], 'prepaye');
        $this->assertRefus('postpayé');

        $this->request('POST', '/compteurs', ['id' => 'c', 'nom' => 'C', 'mode' => 'prepaye', 'parent' => '/compteurs/principal']);
        $this->assertRefus('postpayé');

        // Aucun refus n'a rien écrit.
        $this->assertParent(null, 'principal');
        $this->assertParent('principal', 'a');
        $this->assertParent(null, 'b');
        self::assertSame('postpaye', $this->request('GET', '/compteurs/principal')['mode']);
        $this->request('GET', '/compteurs/c');
        self::assertSame(404, $this->code());
    }

    private function assertRefus(string $extrait): void
    {
        self::assertSame(422, $this->code(), $this->rawBody());
        self::assertStringContainsString($extrait, json_decode($this->rawBody(), true)['detail']);
    }

    public function testLeParentDUnAutreCompteEstRefuse(): void
    {
        $this->actAs('bob@example.com');
        $this->creer('chez-bob');
        $this->rattacher('chez-bob', 'principal');
        self::assertContains($this->code(), [400, 404, 422], $this->rawBody());
        $this->assertParent(null, 'chez-bob');

        $this->request('POST', '/compteurs', ['id' => 'c', 'nom' => 'C', 'mode' => 'postpaye', 'parent' => '/compteurs/principal']);
        self::assertContains($this->code(), [400, 404, 422], $this->rawBody());
        $this->request('GET', '/compteurs/c');
        self::assertSame(404, $this->code());
    }

    public function testSupprimerLePrincipalDetache(): void
    {
        $this->rattacher('a', 'principal');
        $this->request('POST', '/releves', ['id' => 'r1', 'compteur' => '/compteurs/a', 'date' => '2026-11-28T09:00:00.000Z', 'creditRestantKwh' => 100]);
        self::assertSame(201, $this->code(), $this->rawBody());

        $this->request('DELETE', '/compteurs/principal');
        self::assertSame(204, $this->code(), $this->rawBody());

        $this->assertParent(null, 'a');
        $this->request('GET', '/releves/r1');
        self::assertSame(200, $this->code(), $this->rawBody());
    }

    public function testUnOperateurNePeutPasRattacher(): void
    {
        $this->linkOperator();
        $this->actAs('op@example.com');
        $this->rattacher('a', 'principal');
        self::assertSame(403, $this->code(), $this->rawBody());

        $this->actAs('alice@example.com');
        $this->assertParent(null, 'a');
    }
}
