<?php

namespace App\Tests\Api;

final class ReleveJiramaTest extends ApiTestCase
{
    private function releve(array $extra = []): array
    {
        return array_merge([
            'id' => 'r1', 'compteur' => '/compteurs/principal', 'date' => '2026-12-20T08:00:00.000Z', 'creditRestantKwh' => 10,
        ], $extra);
    }

    public function testUnReleveSansLeChampRenvoieNull(): void
    {
        $this->createCompteur();
        $this->request('POST', '/releves', $this->releve());
        self::assertSame(201, $this->code(), $this->rawBody());
        $r = $this->request('GET', '/releves/r1');
        self::assertArrayHasKey('envoyeJiramaLe', $r);
        self::assertNull($r['envoyeJiramaLe']);
    }

    public function testOnPeutMarquerEtRetirerLEnvoi(): void
    {
        $this->createCompteur();
        $this->request('POST', '/releves', $this->releve());
        self::assertSame(201, $this->code(), $this->rawBody());

        $this->request('PUT', '/releves/r1', $this->releve(['envoyeJiramaLe' => '2026-12-20T09:15:00.000Z']));
        self::assertSame(200, $this->code(), $this->rawBody());
        $r = $this->request('GET', '/releves/r1');
        self::assertSame('2026-12-20T09:15:00.000Z', $r['envoyeJiramaLe']);

        $this->request('PUT', '/releves/r1', $this->releve(['envoyeJiramaLe' => null]));
        self::assertSame(200, $this->code(), $this->rawBody());
        $r = $this->request('GET', '/releves/r1');
        self::assertNull($r['envoyeJiramaLe']);
    }

    public function testOnPeutCreerUnReleveDejaMarque(): void
    {
        $this->createCompteur();
        $this->request('POST', '/releves', $this->releve(['envoyeJiramaLe' => '2026-12-20T09:15:00.000Z']));
        self::assertSame(201, $this->code(), $this->rawBody());
        $r = $this->request('GET', '/releves/r1');
        self::assertSame('2026-12-20T09:15:00.000Z', $r['envoyeJiramaLe']);
    }

    public function testUneDateIllisibleEstRefusee(): void
    {
        $this->createCompteur();
        $this->request('POST', '/releves', $this->releve(['envoyeJiramaLe' => 'pas-une-date']));
        self::assertSame(422, $this->code(), $this->rawBody());
    }

    public function testLeMarquageNEstPasVisibleChezUnAutreUtilisateur(): void
    {
        $this->createCompteur();
        $this->request('POST', '/releves', $this->releve(['envoyeJiramaLe' => '2026-12-20T09:15:00.000Z']));
        self::assertSame(201, $this->code(), $this->rawBody());

        $this->actAs('bob@example.com');
        $this->request('GET', '/releves/r1');
        self::assertSame(404, $this->code());
        $list = $this->request('GET', '/releves');
        self::assertSame([], $list['hydra:member']);
        $this->request('PUT', '/releves/r1', $this->releve(['envoyeJiramaLe' => null]));
        self::assertSame(404, $this->code());

        $this->actAs('alice@example.com');
        $r = $this->request('GET', '/releves/r1');
        self::assertSame('2026-12-20T09:15:00.000Z', $r['envoyeJiramaLe']);
    }
}
