<?php

namespace App\Tests\Api;

use PHPUnit\Framework\Attributes\DataProvider;

final class ContractTest extends ApiTestCase
{
    public function testCompteurAvecIdClient(): void
    {
        $created = $this->request('POST', '/compteurs', ['id' => 'principal', 'nom' => '  Principal ', 'mode' => 'prepaye']);
        self::assertSame(201, $this->code());
        self::assertSame('/compteurs/principal', $created['@id']);
        self::assertSame('Principal', $created['nom']);

        $item = $this->request('GET', '/compteurs/principal');
        self::assertSame(200, $this->code());
        self::assertSame('/compteurs/principal', $item['@id']);
        self::assertSame('principal', $item['id']);
        self::assertSame('prepaye', $item['mode']);
        self::assertStringContainsString('application/ld+json', $this->client->getResponse()->headers->get('Content-Type'));
    }

    public function testAchatEtReleveNombresBooleensEtDates(): void
    {
        $this->createCompteur();

        $achat = $this->request('POST', '/achats', $this->achatPayload('1732780000000-ab12xyz'));
        self::assertSame(201, $this->code(), $this->rawBody());
        $this->request('POST', '/releves', [
            'id' => '1732780000001-cd34uvw',
            'compteur' => '/compteurs/principal',
            'date' => '2026-11-28T09:00:00.001Z',
            'creditRestantKwh' => 64.9,
            'fromAchat' => true,
        ]);
        self::assertSame(201, $this->code(), $this->rawBody());

        $achat = $this->request('GET', '/achats/1732780000000-ab12xyz');
        self::assertIsNotString($achat['montantAr']);
        self::assertEquals(20000, $achat['montantAr']);
        self::assertEquals(52.5, $achat['creditKwh']);
        self::assertEquals(380.9524, $achat['prixUnitaireArPerKwh']);
        self::assertSame('2026-11-28T09:00:00.000Z', $achat['date']);
        self::assertSame('/compteurs/principal', $achat['compteur']);
        self::assertDoesNotMatchRegularExpression('/"(montantAr|creditKwh|prixUnitaireArPerKwh)":"/', $this->rawBody());

        $releve = $this->request('GET', '/releves/1732780000001-cd34uvw');
        self::assertTrue($releve['fromAchat']);
        self::assertSame('2026-11-28T09:00:00.001Z', $releve['date']);
        self::assertEquals(64.9, $releve['creditRestantKwh']);
    }

    public function testDateAvecOffsetConvertieEnUtcEtDateInvalideRefusee(): void
    {
        $this->createCompteur();
        $payload = $this->achatPayload('a1');
        $payload['date'] = '2026-11-28T12:00:00.500+03:00';
        $out = $this->request('POST', '/achats', $payload);
        self::assertSame(201, $this->code(), $this->rawBody());
        self::assertSame('2026-11-28T09:00:00.500Z', $out['date']);

        foreach (['pas une date', '2026-13-45T00:00:00Z', '2026-02-30T00:00:00Z', 'tomorrow', 12345] as $bad) {
            $payload = $this->achatPayload('a2');
            $payload['date'] = $bad;
            $this->request('POST', '/achats', $payload);
            self::assertSame(422, $this->code(), 'date '.json_encode($bad).' : '.$this->rawBody());
        }
    }

    public function testLesFloatsNePerdentPasDePrecision(): void
    {
        $this->createCompteur();
        $payload = $this->achatPayload('p1');
        $payload['prixUnitaireArPerKwh'] = 380.95238095238096;
        $this->request('POST', '/achats', $payload);
        self::assertSame(201, $this->code(), $this->rawBody());

        $achat = $this->request('GET', '/achats/p1');
        self::assertSame(380.95238095238096, $achat['prixUnitaireArPerKwh']);
    }

    public function testFromAchatParDefautFalse(): void
    {
        $this->createCompteur();
        $out = $this->request('POST', '/releves', [
            'id' => 'r1', 'compteur' => '/compteurs/principal', 'date' => '2026-11-28T09:00:00.000Z', 'creditRestantKwh' => -3,
        ]);
        self::assertSame(201, $this->code(), $this->rawBody());
        self::assertFalse($out['fromAchat']);
        self::assertEquals(-3, $out['creditRestantKwh']);
    }

    public function testFiltreParCompteur(): void
    {
        $this->createCompteur('principal');
        $this->createCompteur('autre', 'Autre');
        $this->request('POST', '/achats', $this->achatPayload('a1', 'principal'));
        $this->request('POST', '/achats', $this->achatPayload('a2', 'autre'));

        $list = $this->request('GET', '/achats?compteur=/compteurs/principal');
        self::assertSame(200, $this->code());
        self::assertCount(1, $list['hydra:member']);
        self::assertSame('/achats/a1', $list['hydra:member'][0]['@id']);
        self::assertSame(1, $list['hydra:totalItems']);
    }

    public function testPaginationDesactivee(): void
    {
        $this->createCompteur();
        for ($i = 1; $i <= 35; ++$i) {
            $this->request('POST', '/achats', $this->achatPayload('achat-'.$i));
            self::assertSame(201, $this->code(), $this->rawBody());
        }

        $all = $this->request('GET', '/achats');
        self::assertCount(35, $all['hydra:member']);
        self::assertSame(35, $all['hydra:totalItems']);

        $filtered = $this->request('GET', '/achats?compteur=/compteurs/principal');
        self::assertCount(35, $filtered['hydra:member']);
        self::assertArrayNotHasKey('hydra:next', $filtered['hydra:view'] ?? []);
    }

    public function testSuppressionAchatConserveLeReleve(): void
    {
        $this->createCompteur();
        $this->request('POST', '/achats', $this->achatPayload('a1'));
        $this->request('POST', '/releves', [
            'id' => 'r1', 'compteur' => '/compteurs/principal', 'date' => '2026-11-28T09:00:00.000Z',
            'creditRestantKwh' => 52.5, 'fromAchat' => true,
        ]);

        $this->request('DELETE', '/achats/a1');
        self::assertSame(204, $this->code());
        self::assertSame('', $this->rawBody());
        $this->request('GET', '/achats/a1');
        self::assertSame(404, $this->code());
        $this->request('GET', '/releves/r1');
        self::assertSame(200, $this->code());

        $this->request('POST', '/achats', $this->achatPayload('a2'));
        $this->request('DELETE', '/releves/r1');
        self::assertSame(204, $this->code());
        $this->request('GET', '/achats/a2');
        self::assertSame(200, $this->code());
    }

    public function testSuppressionCompteurCascadeEtParametres(): void
    {
        $this->createCompteur('principal');
        $this->createCompteur('autre', 'Autre');
        $this->request('POST', '/achats', $this->achatPayload('a1', 'principal'));
        $this->request('POST', '/achats', $this->achatPayload('a2', 'autre'));
        $this->request('POST', '/releves', [
            'id' => 'r1', 'compteur' => '/compteurs/principal', 'date' => '2026-11-28T09:00:00.000Z', 'creditRestantKwh' => 1,
        ]);
        $this->request('PUT', '/parametres/1', $this->parametresPayload());
        self::assertSame(200, $this->code(), $this->rawBody());

        $this->request('DELETE', '/compteurs/principal');
        self::assertSame(204, $this->code());

        $this->request('GET', '/achats/a1');
        self::assertSame(404, $this->code());
        $this->request('GET', '/releves/r1');
        self::assertSame(404, $this->code());
        $this->request('GET', '/achats/a2');
        self::assertSame(200, $this->code());

        $params = $this->request('GET', '/parametres/1');
        self::assertArrayHasKey('compteurActif', $params);
        self::assertNull($params['compteurActif']);
    }

    public function testParametresPutPuisGet(): void
    {
        $this->createCompteur();
        $initial = $this->request('GET', '/parametres/1');
        self::assertSame(200, $this->code());
        self::assertSame('30', $initial['periodeGraphiques']);
        self::assertArrayHasKey('budgetMensuelAr', $initial);
        self::assertNull($initial['budgetMensuelAr']);
        self::assertArrayHasKey('compteurActif', $initial);
        self::assertArrayHasKey('evenementsParMois', $initial);

        $payload = $this->parametresPayload();
        $this->request('PUT', '/parametres/1', $payload);
        self::assertSame(200, $this->code(), $this->rawBody());

        $got = $this->request('GET', '/parametres/1');
        foreach ($payload as $key => $value) {
            self::assertEquals($value, $got[$key], $key);
        }
        self::assertSame('30', $got['periodeGraphiques']);
        self::assertSame(['2026-11' => 'Voyage'], $got['evenementsParMois']);
        self::assertSame('/compteurs/principal', $got['compteurActif']);
        self::assertStringContainsString('"periodeGraphiques":"30"', $this->rawBody());

        $clear = [
            'budgetMensuelAr' => null, 'objectifKwhMois' => null, 'uniteAffichage' => 'kar', 'arrondiMontant' => 'decimales',
            'periodeGraphiques' => 'tout', 'evenementsParMois' => null, 'compteurActif' => null, 'modePrincipal' => 'postpaye',
        ];
        $this->request('PUT', '/parametres/1', $clear);
        self::assertSame(200, $this->code(), $this->rawBody());
        $got = $this->request('GET', '/parametres/1');
        foreach ($clear as $key => $value) {
            self::assertArrayHasKey($key, $got);
            self::assertSame($value, $got[$key], $key);
        }
    }

    public function testParametresSingletonSeulementGetEtPut(): void
    {
        $this->request('GET', '/parametres/2');
        self::assertSame(404, $this->code());
        $this->request('PUT', '/parametres/2', $this->parametresPayload(null));
        self::assertSame(404, $this->code());
        $this->request('POST', '/parametres', $this->parametresPayload(null));
        self::assertContains($this->code(), [404, 405]);
        $this->request('DELETE', '/parametres/1');
        self::assertContains($this->code(), [404, 405]);
        $this->request('GET', '/parametres');
        self::assertContains($this->code(), [404, 405]);
    }

    #[DataProvider('invalidParametres')]
    public function testParametresInvalides(array $override): void
    {
        $this->createCompteur();
        $this->request('PUT', '/parametres/1', $override + $this->parametresPayload());
        self::assertSame(422, $this->code(), $this->rawBody());
    }

    public static function invalidParametres(): iterable
    {
        yield 'clé 2026-13' => [['evenementsParMois' => ['2026-13' => 'x']]];
        yield 'clé invalide' => [['evenementsParMois' => ['novembre' => 'x']]];
        yield 'tableau' => [['evenementsParMois' => ['Voyage']]];
        yield 'valeur nombre' => [['evenementsParMois' => ['2026-11' => 3]]];
        yield 'budget négatif' => [['budgetMensuelAr' => -1]];
        yield 'objectif négatif' => [['objectifKwhMois' => -0.5]];
        yield 'unité' => [['uniteAffichage' => 'mar']];
        yield 'arrondi' => [['arrondiMontant' => 'x']];
        yield 'période entier' => [['periodeGraphiques' => 7]];
        yield 'période inconnue' => [['periodeGraphiques' => '14']];
        yield 'mode' => [['modePrincipal' => 'x']];
        yield 'compteur inexistant' => [['compteurActif' => '/compteurs/inconnu']];
    }

    public function testValidationAchat(): void
    {
        $this->createCompteur();

        $p = $this->achatPayload('a1');
        $p['montantAr'] = 0;
        $this->request('POST', '/achats', $p);
        self::assertSame(422, $this->code());

        $p = $this->achatPayload('a1');
        $p['creditKwh'] = 0;
        $this->request('POST', '/achats', $p);
        self::assertSame(422, $this->code());

        $p = $this->achatPayload('a1');
        $p['prixUnitaireArPerKwh'] = -1;
        $this->request('POST', '/achats', $p);
        self::assertSame(422, $this->code());

        $p = $this->achatPayload('a1');
        $p['prixUnitaireArPerKwh'] = 0;
        $this->request('POST', '/achats', $p);
        self::assertSame(201, $this->code(), $this->rawBody());

        $p = $this->achatPayload('a2');
        unset($p['id']);
        $this->request('POST', '/achats', $p);
        self::assertSame(422, $this->code());

        $p = $this->achatPayload('a2');
        $p['id'] = '';
        $this->request('POST', '/achats', $p);
        self::assertSame(422, $this->code());

        $p = $this->achatPayload('a2');
        unset($p['compteur']);
        $this->request('POST', '/achats', $p);
        self::assertSame(422, $this->code());

        $p = $this->achatPayload('a2', 'inconnu');
        $this->request('POST', '/achats', $p);
        self::assertSame(422, $this->code(), $this->rawBody());
    }

    public function testIdDejaPrisEtPutIdIncoherent(): void
    {
        $this->createCompteur();
        $this->request('POST', '/achats', $this->achatPayload('a1'));
        self::assertSame(201, $this->code());

        $this->request('POST', '/achats', $this->achatPayload('a1'));
        self::assertSame(409, $this->code());
        $this->request('POST', '/compteurs', ['id' => 'principal', 'nom' => 'Bis']);
        self::assertSame(409, $this->code());

        $put = $this->achatPayload('a1');
        $put['montantAr'] = 1000;
        $out = $this->request('PUT', '/achats/a1', $put);
        self::assertSame(200, $this->code(), $this->rawBody());
        self::assertEquals(1000, $out['montantAr']);

        $this->request('PUT', '/achats/a1', $this->achatPayload('autre'));
        self::assertSame(422, $this->code());
        $this->request('GET', '/achats/autre');
        self::assertSame(404, $this->code());

        $this->request('PUT', '/achats/inconnu', $this->achatPayload('inconnu'));
        self::assertSame(404, $this->code());
    }

    public function testNomCompteurInvalide(): void
    {
        $this->request('POST', '/compteurs', ['id' => 'c1', 'nom' => '   ']);
        self::assertSame(422, $this->code());
        $this->request('POST', '/compteurs', ['id' => 'c1', 'nom' => str_repeat('a', 121)]);
        self::assertSame(422, $this->code());
        $this->request('POST', '/compteurs', ['id' => 'c1', 'nom' => 'ok', 'mode' => 'autre']);
        self::assertSame(422, $this->code());
        $out = $this->request('POST', '/compteurs', ['id' => 'c1', 'nom' => 'ok']);
        self::assertSame(201, $this->code());
        self::assertSame('prepaye', $out['mode']);
    }

    public function testSansSessionToutEstRefuse(): void
    {
        $this->anonymous();
        $this->request('GET', '/compteurs');
        self::assertSame(401, $this->code());
        self::assertStringContainsString('application/problem+json', $this->client->getResponse()->headers->get('Content-Type'));
        self::assertSame(401, json_decode($this->rawBody(), true)['status']);

        foreach (['/', '/docs', '/achats', '/releves', '/parametres/1', '/auth/me'] as $uri) {
            $this->request('GET', $uri);
            self::assertSame(401, $this->code(), $uri);
        }
        $this->request('POST', '/compteurs', ['id' => 'x', 'nom' => 'x']);
        self::assertSame(401, $this->code());
        $this->request('POST', '/import', ['compteurs' => []]);
        self::assertSame(401, $this->code());
        $this->request('DELETE', '/compteurs/x');
        self::assertSame(401, $this->code());
    }

    public function testCookieInvalideOuExpireRefuse(): void
    {
        $this->anonymous();
        $this->client->getCookieJar()->set(new \Symfony\Component\BrowserKit\Cookie(\App\Auth\SessionManager::COOKIE, 'inconnu', null, '/', 'localhost'));
        $this->request('GET', '/compteurs');
        self::assertSame(401, $this->code());

        $this->actAs('alice@example.com');
        $this->request('GET', '/compteurs');
        self::assertSame(200, $this->code());
        $em = static::getContainer()->get('doctrine.orm.entity_manager');
        $em->getConnection()->executeStatement("UPDATE app_session SET expires_at = '2000-01-01 00:00:00.000'");
        $this->request('GET', '/compteurs');
        self::assertSame(401, $this->code());
    }

    public function testPreflightCors(): void
    {
        $this->anonymous();
        $this->client->request('OPTIONS', '/achats', [], [], [
            'HTTP_ORIGIN' => 'http://localhost:5173',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
            'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'content-type',
        ]);
        $response = $this->client->getResponse();
        self::assertTrue($response->isSuccessful(), (string) $response->getStatusCode());
        self::assertSame('http://localhost:5173', $response->headers->get('Access-Control-Allow-Origin'));
        self::assertSame('true', $response->headers->get('Access-Control-Allow-Credentials'));
        self::assertStringContainsStringIgnoringCase('content-type', $response->headers->get('Access-Control-Allow-Headers'));
        self::assertStringContainsString('POST', $response->headers->get('Access-Control-Allow-Methods'));
        self::assertSame('3600', $response->headers->get('Access-Control-Max-Age'));

        $this->client->request('GET', '/achats', [], [], ['HTTP_ORIGIN' => 'http://evil.example']);
        self::assertNull($this->client->getResponse()->headers->get('Access-Control-Allow-Origin'));
    }

    public function testEcritureDepuisUneOrigineNonAutoriseeRefusee(): void
    {
        $this->request('POST', '/compteurs', ['id' => 'c1', 'nom' => 'x'], ['Origin' => 'https://evil.example']);
        self::assertSame(403, $this->code());
        $this->request('POST', '/compteurs', ['id' => 'c1', 'nom' => 'x'], ['Origin' => 'http://localhost:5173']);
        self::assertSame(201, $this->code(), $this->rawBody());
    }

    private function parametresPayload(?string $compteur = '/compteurs/principal'): array
    {
        return [
            'budgetMensuelAr' => 80000,
            'objectifKwhMois' => 150,
            'uniteAffichage' => 'ar',
            'arrondiMontant' => 'entier',
            'periodeGraphiques' => '30',
            'evenementsParMois' => ['2026-11' => 'Voyage'],
            'compteurActif' => $compteur,
            'modePrincipal' => 'prepaye',
        ];
    }
}
