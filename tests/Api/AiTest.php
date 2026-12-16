<?php

namespace App\Tests\Api;

use App\Ai\AiKeyCipher;
use App\Tests\Ai\FakeMeterReader;

final class AiTest extends ApiTestCase
{
    private const KEY = 'sk-ant-api03-abcdefghijklmnopqrstuvwxyz0123';

    protected function setUp(): void
    {
        parent::setUp();
        FakeMeterReader::$calls = 0;
        FakeMeterReader::$lastModel = null;
        FakeMeterReader::$lastPrevious = null;
    }

    /** PNG valide minimal (sans extension GD). */
    private function png(int $w = 40, int $h = 20): string
    {
        $chunk = static fn (string $type, string $data): string => pack('N', \strlen($data)).$type.$data.pack('N', crc32($type.$data));
        $raw = '';
        for ($y = 0; $y < $h; ++$y) {
            $raw .= "\x00".str_repeat("\x80\x80\x80", $w);
        }

        return "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', $w, $h, 8, 2, 0, 0, 0)).$chunk('IDAT', gzcompress($raw)).$chunk('IEND', '');
    }

    private function put(array $body): ?array
    {
        return $this->request('PUT', '/ai/config', $body);
    }

    private function read(array $extra = []): ?array
    {
        $this->client->request('POST', '/ai/meter-reading', [], [], ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'],
            json_encode($extra + ['image' => base64_encode($this->png()), 'mediaType' => 'image/png'], JSON_THROW_ON_ERROR));
        $c = $this->client->getResponse()->getContent();

        return '' === $c ? null : json_decode($c, true);
    }

    private function enable(string $key = self::KEY, ?string $model = null): void
    {
        $this->put(['apiKey' => $key, 'enabled' => true] + (null !== $model ? ['model' => $model] : []));
        self::assertSame(200, $this->code(), $this->rawBody());
    }

    public function testConfigParDefaut(): void
    {
        $c = $this->request('GET', '/ai/config');
        self::assertSame(200, $this->code());
        self::assertFalse($c['enabled']);
        self::assertFalse($c['hasKey']);
        self::assertNull($c['keyHint']);
        self::assertSame('claude-opus-5-5', $c['model']);
        self::assertSame(0, $c['usedToday']);
        self::assertSame(['claude-opus-5-5', 'claude-sonnet-5-5', 'claude-haiku-5-5'], array_column($c['models'], 'id'));
        self::assertSame(4.0, (float) $c['models'][0]['inputPerMTok']);
    }

    public function testLaCleEstChiffreeEnBaseEtJamaisRenvoyee(): void
    {
        $out = $this->put(['apiKey' => self::KEY]);
        self::assertSame(200, $this->code(), $this->rawBody());
        self::assertTrue($out['hasKey']);
        self::assertSame('…0123', $out['keyHint']);
        self::assertStringNotContainsString(self::KEY, $this->rawBody());
        self::assertStringNotContainsString('sk-ant', $this->rawBody());

        $this->request('GET', '/ai/config');
        self::assertStringNotContainsString('sk-ant', $this->rawBody());

        $em = static::getContainer()->get('doctrine.orm.entity_manager');
        $stored = $em->getConnection()->fetchOne('SELECT key_encrypted FROM user_ai_config');
        self::assertNotEmpty($stored);
        self::assertStringNotContainsString('sk-ant', $stored);
        self::assertSame(self::KEY, static::getContainer()->get(AiKeyCipher::class)->decrypt($stored));
    }

    public function testValidationDeLaCleDuModeleEtDeLActivation(): void
    {
        foreach (['mauvaise-cle', 'sk-ant-court', "sk-ant-api03-abcdefghijklmnopqrstuvwxyz\nsuite", 12345] as $bad) {
            $this->put(['apiKey' => $bad]);
            self::assertSame(422, $this->code(), json_encode($bad));
        }
        $this->put(['model' => 'gpt-4']);
        self::assertSame(422, $this->code());
        $this->put(['enabled' => true]);
        self::assertSame(422, $this->code(), 'activer sans clé');
        self::assertSame('ai_no_key', json_decode($this->rawBody(), true)['code']);
        $this->put(['enabled' => 'oui']);
        self::assertSame(422, $this->code());
    }

    public function testSupprimerLaCleDesactiveLaFonction(): void
    {
        $this->enable();
        $out = $this->put(['apiKey' => null]);
        self::assertFalse($out['hasKey']);
        self::assertFalse($out['enabled']);
        self::assertNull($out['keyHint']);
        $em = static::getContainer()->get('doctrine.orm.entity_manager');
        self::assertNull($em->getConnection()->fetchOne('SELECT key_encrypted FROM user_ai_config'));
    }

    public function testLectureRefuseeSiDesactiveeOuSansCle(): void
    {
        $this->read();
        self::assertSame(403, $this->code());
        self::assertSame('ai_disabled', json_decode($this->rawBody(), true)['code']);

        $this->put(['apiKey' => self::KEY]);
        $this->read();
        self::assertSame(403, $this->code(), 'clé enregistrée mais fonction désactivée');
        self::assertSame(0, FakeMeterReader::$calls);
    }

    public function testLectureReussieEtCoutTrace(): void
    {
        $this->enable();
        $out = $this->read(['previousIndex' => 14.9]);
        self::assertSame(200, $this->code(), $this->rawBody());
        self::assertSame(17.6, $out['candidates'][0]['value']);
        self::assertSame('claude-opus-5-5', $out['usage']['model']);
        self::assertSame(1000, $out['usage']['inputTokens']);
        self::assertSame(100, $out['usage']['outputTokens']);
        self::assertSame(0.006, $out['usage']['costUsd']);
        self::assertSame(14.9, FakeMeterReader::$lastPrevious);

        $u = $this->request('GET', '/ai/usage');
        self::assertSame(1, $u['totals']['all']['calls']);
        self::assertSame(0.006, $u['totals']['all']['costUsd']);
        self::assertSame(1, $u['totals']['month']['calls']);
        self::assertSame('ok', $u['calls'][0]['status']);
        self::assertSame(17.6, $u['calls'][0]['resultValue']);
        self::assertSame($out['callId'], $u['calls'][0]['id']);
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T[\d:.]+Z$/', $u['calls'][0]['date']);
    }

    public function testLeModeleChoisiEstUtiliseEtFacture(): void
    {
        $this->enable(self::KEY, 'claude-haiku-5-5');
        $out = $this->read();
        self::assertSame('claude-haiku-5-5', FakeMeterReader::$lastModel);
        self::assertSame(0.00015, $out['usage']['costUsd']);
    }

    public function testLesCoutsSAdditionnent(): void
    {
        $this->enable();
        $this->read();
        $this->read();
        $this->read();
        $u = $this->request('GET', '/ai/usage?limit=2');
        self::assertSame(3, $u['totals']['all']['calls']);
        self::assertEqualsWithDelta(0.018, $u['totals']['all']['costUsd'], 1e-9);
        self::assertSame(3000, $u['totals']['all']['inputTokens']);
        self::assertCount(2, $u['calls']);
        self::assertSame(3, $this->request('GET', '/ai/config')['usedToday']);
    }

    public function testEchecsJournalisesAvecLeurCout(): void
    {
        $this->enable('sk-ant-api03-cle-rejetee-abcdefghijklmnop');
        $out = $this->read();
        self::assertSame(422, $this->code());
        self::assertSame('key_rejected', $out['code']);
        self::assertEquals(0, $out['usage']['costUsd']);

        $this->put(['apiKey' => 'sk-ant-api03-photo-illisible-abcdefghijk']);
        $out = $this->read();
        self::assertSame(422, $this->code());
        self::assertSame('unreadable', $out['code']);
        self::assertSame(0.006, $out['usage']['costUsd'], 'une photo illisible est quand même facturée');

        $this->put(['apiKey' => 'sk-ant-api03-api-en-panne-abcdefghijklm']);
        $this->read();
        self::assertSame(502, $this->code());

        $u = $this->request('GET', '/ai/usage');
        self::assertSame(3, $u['totals']['all']['calls']);
        self::assertSame(0.006, $u['totals']['all']['costUsd']);
        self::assertSame(['echec', 'echec', 'echec'], array_column($u['calls'], 'status'));
        self::assertEqualsWithDelta(0.0, $u['calls'][0]['costUsd'], 1e-9);
        self::assertSame('provider_unreachable', $u['calls'][0]['errorCode']);
    }

    public function testImageInvalideRefuseeSansAppelNiTrace(): void
    {
        $this->enable();
        foreach ([
            ['image' => '###pas-du-base64###'],
            ['image' => base64_encode('ce nest pas une image')],
            ['image' => ''],
            ['image' => base64_encode($this->png(8, 8))],
            ['image' => base64_encode(str_repeat('x', 3_100_000))],
        ] as $bad) {
            $this->read($bad);
            self::assertSame(422, $this->code(), substr(json_encode($bad), 0, 60));
        }
        $this->client->request('POST', '/ai/meter-reading', [], [], ['CONTENT_TYPE' => 'application/json'], 'pas du json');
        self::assertSame(422, $this->code());
        self::assertSame(0, FakeMeterReader::$calls);
        self::assertSame(0, $this->request('GET', '/ai/usage')['totals']['all']['calls']);
    }

    public function testPlafondQuotidien(): void
    {
        $this->enable();
        for ($i = 0; $i < 4; ++$i) {
            $this->read();
            self::assertSame(200, $this->code());
        }
        $out = $this->read();
        self::assertSame(429, $this->code());
        self::assertSame('daily_limit', $out['code']);
        self::assertSame(4, FakeMeterReader::$calls);
    }

    public function testCloisonnementEntreUtilisateurs(): void
    {
        $this->enable();
        $this->read();

        $this->actAs('bob@example.com');
        $c = $this->request('GET', '/ai/config');
        self::assertFalse($c['hasKey']);
        self::assertFalse($c['enabled']);
        self::assertSame(0, $this->request('GET', '/ai/usage')['totals']['all']['calls']);
        $this->read();
        self::assertSame(403, $this->code());

        $this->put(['apiKey' => 'sk-ant-api03-cle-de-bob-abcdefghijklmnopq', 'enabled' => true]);
        $this->read();
        self::assertSame(200, $this->code());

        $this->actAs('alice@example.com');
        $u = $this->request('GET', '/ai/usage');
        self::assertSame(1, $u['totals']['all']['calls']);
        self::assertSame('…0123', $this->request('GET', '/ai/config')['keyHint']);
    }

    public function testAuthentificationEtOrigineObligatoires(): void
    {
        $this->anonymous();
        foreach ([['GET', '/ai/config'], ['PUT', '/ai/config'], ['GET', '/ai/usage'], ['POST', '/ai/meter-reading']] as [$m, $u]) {
            $this->request($m, $u, 'GET' === $m ? null : []);
            self::assertSame(401, $this->code(), "$m $u");
        }
        $this->actAs('alice@example.com');
        $this->request('PUT', '/ai/config', ['enabled' => false], ['Origin' => 'https://evil.example']);
        self::assertSame(403, $this->code());
    }

    public function testOperateurLitAvecLaCleEtLeQuotaDuProprietaire(): void
    {
        $this->enable();
        $this->linkOperator();
        $this->actAs('op@example.com');

        $r = $this->read();
        self::assertSame(200, $this->code(), $this->rawBody());
        self::assertNotEmpty($r['candidates']);
        self::assertSame(1, FakeMeterReader::$calls);

        $this->actAs('alice@example.com');
        $u = $this->request('GET', '/ai/usage');
        self::assertSame(1, $u['totals']['all']['calls'], "l'appel de l'opérateur est imputé au propriétaire");
        $this->actAs('op@example.com');
        $this->request('GET', '/ai/usage');
        self::assertSame(403, $this->code(), 'journal des coûts réservé au propriétaire');
    }

    public function testOperateurLitLEtatSansIndiceDeCle(): void
    {
        $this->enable();
        $this->linkOperator();
        $this->actAs('op@example.com');

        $c = $this->request('GET', '/ai/config');
        self::assertSame(200, $this->code());
        self::assertTrue($c['enabled']);
        self::assertTrue($c['hasKey']);
        self::assertNull($c['keyHint'], "l'opérateur ne voit pas la fin de la clé");
    }

    public function testQuotaJournalierPartageAvecLeProprietaire(): void
    {
        $this->enable();
        $this->linkOperator();
        for ($i = 0; $i < 4; ++$i) {
            $this->actAs($i % 2 ? 'alice@example.com' : 'op@example.com');
            $this->read();
            self::assertSame(200, $this->code(), $this->rawBody());
        }
        $this->actAs('op@example.com');
        $this->read();
        self::assertSame(429, $this->code(), 'AI_MAX_CALLS_PER_DAY=4 est compté sur le propriétaire');
    }

    public function testLaPhotoNEstJamaisStockee(): void
    {
        $this->enable();
        $this->read();
        $em = static::getContainer()->get('doctrine.orm.entity_manager');
        $dump = json_encode([
            $em->getConnection()->fetchAllAssociative('SELECT * FROM ai_call'),
            $em->getConnection()->fetchAllAssociative('SELECT * FROM user_ai_config'),
        ], JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString(substr(base64_encode($this->png()), 0, 40), $dump);
    }
}
