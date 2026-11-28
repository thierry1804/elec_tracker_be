<?php

namespace App\Tests\Api;

final class IsolationTest extends ApiTestCase
{
    private function seedAlice(): void
    {
        $this->createCompteur('principal', 'Maison Alice');
        $this->request('POST', '/achats', $this->achatPayload('a1'));
        self::assertSame(201, $this->code(), $this->rawBody());
        $this->request('POST', '/releves', [
            'id' => 'r1', 'compteur' => '/compteurs/principal', 'date' => '2026-11-28T09:00:00.000Z', 'creditRestantKwh' => 10,
        ]);
        self::assertSame(201, $this->code(), $this->rawBody());
        $this->request('PUT', '/parametres/1', [
            'budgetMensuelAr' => 80000, 'objectifKwhMois' => 150, 'uniteAffichage' => 'kar', 'arrondiMontant' => 'entier',
            'periodeGraphiques' => '90', 'evenementsParMois' => ['2026-11' => 'Secret'], 'compteurActif' => '/compteurs/principal', 'modePrincipal' => 'prepaye',
        ]);
        self::assertSame(200, $this->code(), $this->rawBody());
    }

    public function testBobNeVoitRienDeAlice(): void
    {
        $this->seedAlice();
        $this->actAs('bob@example.com');

        foreach (['/compteurs', '/achats', '/releves'] as $collection) {
            $list = $this->request('GET', $collection);
            self::assertSame(200, $this->code());
            self::assertSame([], $list['hydra:member'], $collection);
            self::assertSame(0, $list['hydra:totalItems']);
        }
        foreach (['/compteurs/principal', '/achats/a1', '/releves/r1'] as $item) {
            $this->request('GET', $item);
            self::assertSame(404, $this->code(), $item);
        }

        $params = $this->request('GET', '/parametres/1');
        self::assertSame(200, $this->code());
        self::assertNull($params['budgetMensuelAr']);
        self::assertSame('ar', $params['uniteAffichage']);
        self::assertSame('30', $params['periodeGraphiques']);
        self::assertNull($params['evenementsParMois']);
        self::assertNull($params['compteurActif']);
    }

    public function testBobNePeutNiModifierNiSupprimerLesDonneesDeAlice(): void
    {
        $this->seedAlice();
        $this->actAs('bob@example.com');

        $this->request('PUT', '/compteurs/principal', ['id' => 'principal', 'nom' => 'Piraté', 'mode' => 'prepaye']);
        self::assertSame(404, $this->code());
        $this->request('PUT', '/achats/a1', $this->achatPayload('a1'));
        self::assertSame(404, $this->code());
        $this->request('DELETE', '/achats/a1');
        self::assertSame(404, $this->code());
        $this->request('DELETE', '/releves/r1');
        self::assertSame(404, $this->code());
        $this->request('DELETE', '/compteurs/principal');
        self::assertSame(404, $this->code());

        $this->actAs('alice@example.com');
        $c = $this->request('GET', '/compteurs/principal');
        self::assertSame('Maison Alice', $c['nom']);
        $this->request('GET', '/achats/a1');
        self::assertSame(200, $this->code());
        $this->request('GET', '/releves/r1');
        self::assertSame(200, $this->code());
    }

    public function testBobNePeutPasRattacherUneRessourceAUnCompteurDeAlice(): void
    {
        $this->seedAlice();
        $this->actAs('bob@example.com');

        $this->request('POST', '/achats', $this->achatPayload('b-a1', 'principal'));
        self::assertSame(422, $this->code(), $this->rawBody());
        $this->request('POST', '/releves', [
            'id' => 'b-r1', 'compteur' => '/compteurs/principal', 'date' => '2026-11-28T09:00:00.000Z', 'creditRestantKwh' => 1,
        ]);
        self::assertSame(422, $this->code(), $this->rawBody());

        $params = [
            'budgetMensuelAr' => 1, 'objectifKwhMois' => 1, 'uniteAffichage' => 'ar', 'arrondiMontant' => 'entier',
            'periodeGraphiques' => '30', 'evenementsParMois' => null, 'compteurActif' => '/compteurs/principal', 'modePrincipal' => 'prepaye',
        ];
        $this->request('PUT', '/parametres/1', $params);
        self::assertSame(422, $this->code(), $this->rawBody());
    }

    public function testFiltreParCompteurDeAliceVideCoteBob(): void
    {
        $this->seedAlice();
        $this->actAs('bob@example.com');
        $this->createCompteur('principal', 'Maison Bob');
        $list = $this->request('GET', '/achats?compteur=/compteurs/principal');
        self::assertSame([], $list['hydra:member']);

        $this->actAs('alice@example.com');
        $list = $this->request('GET', '/achats?compteur=/compteurs/principal');
        self::assertCount(1, $list['hydra:member']);
    }

    public function testMemesIdentifiantsPossiblesPourDeuxUtilisateurs(): void
    {
        $this->seedAlice();
        $this->actAs('bob@example.com');
        $this->createCompteur('principal', 'Maison Bob');
        $this->request('POST', '/achats', $this->achatPayload('a1'));
        self::assertSame(201, $this->code(), $this->rawBody());
        $this->request('POST', '/achats', $this->achatPayload('a1'));
        self::assertSame(409, $this->code());

        $c = $this->request('GET', '/compteurs/principal');
        self::assertSame('Maison Bob', $c['nom']);
        $this->actAs('alice@example.com');
        $c = $this->request('GET', '/compteurs/principal');
        self::assertSame('Maison Alice', $c['nom']);
        $list = $this->request('GET', '/achats');
        self::assertCount(1, $list['hydra:member']);
    }

    public function testSuppressionDeUnCompteurDeAliceNeTouchePasBob(): void
    {
        $this->seedAlice();
        $this->actAs('bob@example.com');
        $this->createCompteur('principal', 'Maison Bob');
        $this->request('POST', '/achats', $this->achatPayload('b1'));

        $this->actAs('alice@example.com');
        $this->request('DELETE', '/compteurs/principal');
        self::assertSame(204, $this->code());

        $this->actAs('bob@example.com');
        $list = $this->request('GET', '/achats');
        self::assertCount(1, $list['hydra:member']);
        $this->request('GET', '/compteurs/principal');
        self::assertSame(200, $this->code());
    }

    public function testParametresDeChaqueUtilisateurSontIndependants(): void
    {
        $this->seedAlice();
        $this->actAs('bob@example.com');
        $this->request('PUT', '/parametres/1', [
            'budgetMensuelAr' => 5, 'objectifKwhMois' => null, 'uniteAffichage' => 'ar', 'arrondiMontant' => 'decimales',
            'periodeGraphiques' => '7', 'evenementsParMois' => null, 'compteurActif' => null, 'modePrincipal' => 'postpaye',
        ]);
        self::assertSame(200, $this->code(), $this->rawBody());

        $this->actAs('alice@example.com');
        $p = $this->request('GET', '/parametres/1');
        self::assertEquals(80000, $p['budgetMensuelAr']);
        self::assertSame('90', $p['periodeGraphiques']);
        self::assertSame('prepaye', $p['modePrincipal']);
    }
}
