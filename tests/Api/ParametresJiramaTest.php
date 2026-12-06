<?php

namespace App\Tests\Api;

use PHPUnit\Framework\Attributes\DataProvider;

final class ParametresJiramaTest extends ApiTestCase
{
    private function payload(array $extra = []): array
    {
        return array_merge([
            'budgetMensuelAr' => 80000, 'objectifKwhMois' => 150, 'uniteAffichage' => 'ar', 'arrondiMontant' => 'entier',
            'periodeGraphiques' => '30', 'evenementsParMois' => null, 'compteurActif' => '/compteurs/principal',
            'modePrincipal' => 'prepaye',
            'jiramaUrl' => null, 'jiramaJourDebut' => null, 'jiramaJourFin' => null,
        ], $extra);
    }

    public function testLesReglagesJiramaSontNullParDefaut(): void
    {
        $this->createCompteur();
        $p = $this->request('GET', '/parametres/1');
        self::assertSame(200, $this->code());
        foreach (['jiramaUrl', 'jiramaJourDebut', 'jiramaJourFin'] as $k) {
            self::assertArrayHasKey($k, $p);
            self::assertNull($p[$k], $k);
        }
    }

    public function testJiramaPutPuisGet(): void
    {
        $this->createCompteur();
        $set = ['jiramaUrl' => 'https://exemple.mg/index', 'jiramaJourDebut' => 18, 'jiramaJourFin' => 22];
        $this->request('PUT', '/parametres/1', $this->payload($set));
        self::assertSame(200, $this->code(), $this->rawBody());
        $got = $this->request('GET', '/parametres/1');
        foreach ($set as $k => $v) {
            self::assertSame($v, $got[$k], $k);
        }

        $this->request('PUT', '/parametres/1', $this->payload());
        self::assertSame(200, $this->code(), $this->rawBody());
        $got = $this->request('GET', '/parametres/1');
        foreach (array_keys($set) as $k) {
            self::assertNull($got[$k], $k);
        }
    }

    #[DataProvider('invalides')]
    public function testReglagesInvalides(array $override): void
    {
        $this->createCompteur();
        $this->request('PUT', '/parametres/1', $this->payload($override));
        self::assertSame(422, $this->code(), $this->rawBody());
    }

    public static function invalides(): iterable
    {
        yield 'http' => [['jiramaUrl' => 'http://exemple.mg/index']];
        yield 'javascript' => [['jiramaUrl' => 'javascript:alert(1)']];
        yield 'ftp' => [['jiramaUrl' => 'ftp://exemple.mg/x']];
        yield 'relative' => [['jiramaUrl' => 'exemple.mg/index']];
        yield 'trop longue' => [['jiramaUrl' => 'https://exemple.mg/'.str_repeat('a', 250)]];
        yield 'https sans hôte' => [['jiramaUrl' => 'https:///']];
        yield 'espace' => [['jiramaUrl' => 'https://a b']];
        yield 'userinfo' => [['jiramaUrl' => 'https://user:pass@exemple.mg/index']];
        yield 'user seul' => [['jiramaUrl' => 'https://user@exemple.mg/index']];
        yield 'début 0' => [['jiramaJourDebut' => 0]];
        yield 'début 29' => [['jiramaJourDebut' => 29]];
        yield 'fin 0' => [['jiramaJourFin' => 0]];
        yield 'fin 29' => [['jiramaJourFin' => 29]];
        yield 'inversés' => [['jiramaJourDebut' => 22, 'jiramaJourFin' => 18]];
    }

    public function testUnSeulJourOuJoursEgauxSontAcceptes(): void
    {
        $this->createCompteur();
        foreach ([['jiramaJourDebut' => 5], ['jiramaJourFin' => 28], ['jiramaJourDebut' => 20, 'jiramaJourFin' => 20]] as $o) {
            $this->request('PUT', '/parametres/1', $this->payload($o));
            self::assertSame(200, $this->code(), $this->rawBody());
        }
    }

    public function testUnSchemaEnMajusculesEstAccepte(): void
    {
        $this->createCompteur();
        $this->request('PUT', '/parametres/1', $this->payload(['jiramaUrl' => 'HTTPS://exemple.mg/index']));
        self::assertSame(200, $this->code(), $this->rawBody());
    }

    public function testUnAncienClientQuiOmetLesCleSJiramaNeLesEffacePas(): void
    {
        $this->createCompteur();
        $set = ['jiramaUrl' => 'https://exemple.mg/index', 'jiramaJourDebut' => 18, 'jiramaJourFin' => 22];
        $this->request('PUT', '/parametres/1', $this->payload($set));
        self::assertSame(200, $this->code(), $this->rawBody());

        $old = $this->payload(['budgetMensuelAr' => 90000]);
        unset($old['jiramaUrl'], $old['jiramaJourDebut'], $old['jiramaJourFin']);
        $this->request('PUT', '/parametres/1', $old);
        self::assertSame(200, $this->code(), $this->rawBody());

        $got = $this->request('GET', '/parametres/1');
        self::assertEquals(90000, $got['budgetMensuelAr']);
        foreach ($set as $k => $v) {
            self::assertSame($v, $got[$k], $k);
        }
    }
}
