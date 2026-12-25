<?php

namespace App\Tests\Api;

final class ImportTest extends ApiTestCase
{
    private function payload(): array
    {
        return [
            'compteurs' => [
                [
                    'id' => '1732000000000-aaa1111',
                    'nom' => 'Maison',
                    'mode' => 'prepaye',
                    'achats' => [
                        ['id' => 'a1', 'date' => '2026-10-01T08:00:00.000Z', 'montantAr' => 20000, 'creditKwh' => 52.5, 'prixUnitaireArPerKwh' => 380.95],
                        ['id' => 'a2', 'date' => '2026-11-01T08:00:00.000Z', 'montantAr' => 10000, 'creditKwh' => 25, 'prixUnitaireArPerKwh' => 400],
                    ],
                    'releves' => [
                        ['id' => 'r1', 'date' => '2026-10-01T08:00:00.001Z', 'creditRestantKwh' => 60.5, 'fromAchat' => true],
                        ['id' => 'r2', 'date' => '2026-10-15T08:00:00.000Z', 'creditRestantKwh' => -2.5],
                    ],
                ],
                ['id' => '1732000000001-bbb2222', 'nom' => 'Bureau', 'mode' => 'postpaye', 'achats' => [], 'releves' => []],
            ],
            'parametres' => [
                'budgetMensuelAr' => 80000, 'objectifKwhMois' => 150, 'uniteAffichage' => 'kar', 'arrondiMontant' => 'entier',
                'periodeGraphiques' => '90', 'evenementsParMois' => ['2026-10' => 'Voyage'],
                'compteurActifId' => '1732000000000-aaa1111', 'modePrincipal' => 'prepaye',
            ],
        ];
    }

    public function testImportCreeToutPourLUtilisateurConnecte(): void
    {
        $out = $this->import($this->payload());
        self::assertSame(200, $this->code(), $this->rawBody());
        self::assertSame(['compteurs' => 2, 'achats' => 2, 'releves' => 2, 'parametres' => 1], $out['created']);
        self::assertSame(['compteurs' => 0, 'achats' => 0, 'releves' => 0, 'parametres' => 0], $out['skipped']);

        self::assertCount(2, $this->request('GET', '/compteurs')['hydra:member']);
        $achats = $this->request('GET', '/achats?compteur=/compteurs/1732000000000-aaa1111')['hydra:member'];
        self::assertCount(2, $achats);
        self::assertSame('2026-10-01T08:00:00.000Z', $achats[0]['date']);
        $releve = $this->request('GET', '/releves/r1');
        self::assertTrue($releve['fromAchat']);
        self::assertSame('2026-10-01T08:00:00.001Z', $releve['date']);
        self::assertEquals(-2.5, $this->request('GET', '/releves/r2')['creditRestantKwh']);

        $p = $this->request('GET', '/parametres/1');
        self::assertSame('kar', $p['uniteAffichage']);
        self::assertSame('90', $p['periodeGraphiques']);
        self::assertSame(['2026-10' => 'Voyage'], $p['evenementsParMois']);
        self::assertSame('/compteurs/1732000000000-aaa1111', $p['compteurActif']);
    }

    public function testImportIdempotent(): void
    {
        $this->import($this->payload());
        $out = $this->import($this->payload());
        self::assertSame(200, $this->code(), $this->rawBody());
        self::assertSame(['compteurs' => 0, 'achats' => 0, 'releves' => 0, 'parametres' => 0], $out['created']);
        self::assertSame(['compteurs' => 2, 'achats' => 2, 'releves' => 2, 'parametres' => 1], $out['skipped']);
        self::assertCount(2, $this->request('GET', '/achats')['hydra:member']);
    }

    public function testImportCompleteSansEcraserLExistant(): void
    {
        $this->import($this->payload());
        $this->request('PUT', '/achats/a1', array_replace($this->achatPayload('a1', '1732000000000-aaa1111'), ['montantAr' => 1234]));
        self::assertSame(200, $this->code(), $this->rawBody());

        $payload = $this->payload();
        $payload['compteurs'][0]['achats'][] = ['id' => 'a3', 'date' => '2026-12-01T08:00:00.000Z', 'montantAr' => 5000, 'creditKwh' => 10, 'prixUnitaireArPerKwh' => 500];
        $out = $this->import($payload);
        self::assertSame(1, $out['created']['achats']);
        self::assertEquals(1234, $this->request('GET', '/achats/a1')['montantAr']);
    }

    public function testImportCloisonneParUtilisateur(): void
    {
        $this->import($this->payload());
        $this->actAs('bob@example.com');
        $out = $this->import($this->payload());
        self::assertSame(200, $this->code(), $this->rawBody());
        self::assertSame(2, $out['created']['compteurs']);
        self::assertSame(2, $out['created']['achats']);
        self::assertCount(2, $this->request('GET', '/achats')['hydra:member']);

        $this->actAs('alice@example.com');
        self::assertCount(2, $this->request('GET', '/achats')['hydra:member']);
    }

    public function testImportInvalideNEcritRien(): void
    {
        $payload = $this->payload();
        $payload['compteurs'][0]['achats'][1]['montantAr'] = 0;
        $out = $this->import($payload);
        self::assertSame(422, $this->code(), $this->rawBody());
        self::assertNotEmpty($out['violations']);
        self::assertStringContainsString('montantAr', $out['violations'][0]['propertyPath']);

        self::assertSame([], $this->request('GET', '/compteurs')['hydra:member']);
        self::assertSame([], $this->request('GET', '/achats')['hydra:member']);
    }

    public function testImportRefuseLesMauvaisesDonnees(): void
    {
        $cases = [
            'id vide' => fn (array $p) => array_replace_recursive($p, ['compteurs' => [0 => ['id' => '']]]),
            'id invalide' => fn (array $p) => array_replace_recursive($p, ['compteurs' => [0 => ['id' => 'a b/c']]]),
            'mode inconnu' => fn (array $p) => array_replace_recursive($p, ['compteurs' => [0 => ['mode' => 'x']]]),
            'date invalide' => fn (array $p) => array_replace_recursive($p, ['compteurs' => [0 => ['releves' => [0 => ['date' => 'hier']]]]]),
            'type invalide' => fn (array $p) => array_replace_recursive($p, ['compteurs' => [0 => ['achats' => [0 => ['montantAr' => 'beaucoup']]]]]),
            'parametres invalides' => fn (array $p) => array_replace_recursive($p, ['parametres' => ['periodeGraphiques' => '14']]),
            'clé événement' => fn (array $p) => array_replace_recursive($p, ['parametres' => ['evenementsParMois' => ['2026-13' => 'x']]]),
        ];
        foreach ($cases as $name => $mutate) {
            $this->import($mutate($this->payload()));
            self::assertSame(422, $this->code(), $name.' : '.$this->rawBody());
        }
        self::assertSame([], $this->request('GET', '/compteurs')['hydra:member']);
    }

    public function testImportRefuseLesIdEnDoubleDansLaRequete(): void
    {
        $payload = $this->payload();
        $payload['compteurs'][1]['id'] = $payload['compteurs'][0]['id'];
        $this->import($payload);
        self::assertSame(422, $this->code(), $this->rawBody());
    }

    public function testImportNecessiteUneSessionEtDuJson(): void
    {
        $this->anonymous();
        $this->import($this->payload());
        self::assertSame(401, $this->code());

        $this->actAs('alice@example.com');
        $this->client->request('POST', '/import', [], [], ['CONTENT_TYPE' => 'text/plain'], 'x');
        self::assertContains($this->code(), [415, 422]);
    }

    public function testImportVideEstAccepte(): void
    {
        $out = $this->import(['compteurs' => []]);
        self::assertSame(200, $this->code(), $this->rawBody());
        self::assertSame(0, $out['created']['compteurs']);
    }

    public function testImporteLeRattachement(): void
    {
        // L'enfant est listé avant son parent.
        $out = $this->import(['compteurs' => [
            ['id' => 'enfant', 'nom' => 'Studio', 'mode' => 'postpaye', 'parentId' => 'principal'],
            ['id' => 'principal', 'nom' => 'Maison', 'mode' => 'postpaye'],
        ]]);
        self::assertSame(200, $this->code(), $this->rawBody());
        self::assertSame(2, $out['created']['compteurs']);
        self::assertSame('/compteurs/principal', $this->request('GET', '/compteurs/enfant')['parent']);

        // Le principal peut aussi être un compteur déjà enregistré ; un compteur ignoré n'est pas modifié.
        $this->import(['compteurs' => [
            ['id' => 'enfant', 'nom' => 'Studio', 'mode' => 'postpaye'],
            ['id' => 'enfant2', 'nom' => 'Atelier', 'mode' => 'postpaye', 'parentId' => 'principal'],
        ]]);
        self::assertSame(200, $this->code(), $this->rawBody());
        self::assertSame('/compteurs/principal', $this->request('GET', '/compteurs/enfant')['parent']);
        self::assertSame('/compteurs/principal', $this->request('GET', '/compteurs/enfant2')['parent']);
    }

    public function testRattachementInvalide(): void
    {
        $c = static fn (string $id, ?string $parentId = null, string $mode = 'postpaye') => ['id' => $id, 'nom' => $id, 'mode' => $mode, 'parentId' => $parentId];
        $cases = [
            'parent inconnu' => [[$c('a', 'absent')], 'compteurs[0].parentId'],
            'lui-même' => [[$c('a', 'a')], 'compteurs[0].parentId'],
            'deux niveaux' => [[$c('a', 'b'), $c('b', 'c'), $c('c')], 'compteurs[0].parentId'],
            'principal prépayé' => [[$c('a', 'b'), $c('b', null, 'prepaye')], 'compteurs[0].parentId'],
            'divisionnaire prépayé' => [[$c('a'), $c('b', 'a', 'prepaye')], 'compteurs[1].parentId'],
        ];
        foreach ($cases as $name => [$compteurs, $path]) {
            $out = $this->import(['compteurs' => $compteurs]);
            self::assertSame(422, $this->code(), $name.' : '.$this->rawBody());
            self::assertContains($path, array_column($out['violations'], 'propertyPath'), $name);
            self::assertSame([], $this->request('GET', '/compteurs')['hydra:member'], $name);
        }
    }
}
