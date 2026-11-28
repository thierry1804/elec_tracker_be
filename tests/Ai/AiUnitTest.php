<?php

namespace App\Tests\Ai;

use App\Ai\AiKeyCipher;
use App\Ai\AiPricing;
use App\Ai\MeterReadingParser;
use PHPUnit\Framework\TestCase;

final class AiUnitTest extends TestCase
{
    public function testCoutSelonLeModeleEtLesJetons(): void
    {
        // Opus 5.5 : 4 $ / 20 $ par million. 1000 jetons en entrée + 100 en sortie = 0,004 + 0,002.
        self::assertSame(0.006, AiPricing::cost('claude-opus-5-5', 1000, 100));
        // Haiku 5.5 : 0,10 $ / 0,50 $.
        self::assertSame(0.00015, AiPricing::cost('claude-haiku-5-5', 1000, 100));
        self::assertSame(0.0, AiPricing::cost('modele-inconnu', 1000, 100));
        self::assertSame(0.0, AiPricing::cost('claude-opus-5-5', 0, 0));
    }

    public function testModelesConnus(): void
    {
        self::assertTrue(AiPricing::isKnown(AiPricing::DEFAULT_MODEL));
        self::assertFalse(AiPricing::isKnown('gpt-4'));
    }

    public function testChiffrementAllerRetourEtNonceDifferent(): void
    {
        $c = new AiKeyCipher('secret-de-test');
        $a = $c->encrypt('sk-ant-abcdefghijklmnopqrstuvwxyz');
        $b = $c->encrypt('sk-ant-abcdefghijklmnopqrstuvwxyz');
        self::assertNotSame($a, $b);
        self::assertStringNotContainsString('sk-ant', $a);
        self::assertSame('sk-ant-abcdefghijklmnopqrstuvwxyz', $c->decrypt($a));
    }

    public function testChiffrementRefuseUnAutreSecretEtLesValeursAlterees(): void
    {
        $enc = (new AiKeyCipher('secret-A'))->encrypt('sk-ant-abcdefghijklmnopqrstuvwxyz');

        $this->expectException(\RuntimeException::class);
        (new AiKeyCipher('secret-B'))->decrypt($enc);
    }

    public function testValeurAlteree(): void
    {
        $c = new AiKeyCipher('secret-A');
        $enc = $c->encrypt('sk-ant-abcdefghijklmnopqrstuvwxyz');
        $raw = base64_decode($enc);
        $raw[-1] = $raw[-1] ^ "\x01";

        $this->expectException(\RuntimeException::class);
        $c->decrypt(base64_encode($raw));
    }

    public function testSecretVideRefuse(): void
    {
        $this->expectException(\LogicException::class);
        new AiKeyCipher('');
    }

    public function testParserLectureSimple(): void
    {
        $c = MeterReadingParser::parse('{"index": 17.6, "digits": "000176", "decimal_digits": 1, "confidence": "high"}');
        self::assertSame(17.6, $c[0]['value']);
        self::assertSame('high', $c[0]['confidence']);
        // Variante « sans case décimale » : 176.
        self::assertSame(176.0, $c[1]['value']);
        self::assertSame('low', $c[1]['confidence']);
    }

    public function testParserToleretexteAutourEtVirguleDecimale(): void
    {
        $c = MeterReadingParser::parse("Voici : {\"index\": \"17,6\", \"digits\": \"\", \"decimal_digits\": 0, \"confidence\": \"medium\"} merci");
        self::assertCount(1, $c);
        self::assertSame(17.6, $c[0]['value']);
    }

    public function testParserRejetteLeNonLisibleEtLesValeursAbsurdes(): void
    {
        self::assertSame([], MeterReadingParser::parse('{"index": null, "confidence": "low"}'));
        self::assertSame([], MeterReadingParser::parse('pas du json'));
        self::assertSame([], MeterReadingParser::parse('{"index": -5}'));
        self::assertSame([], MeterReadingParser::parse('{"index": 99999999999}'));
        self::assertSame([], MeterReadingParser::parse('{"index": "abc"}'));
        self::assertSame([], MeterReadingParser::parse('{"confidence": "high"}'));
    }

    public function testParserConfianceInconnueDevientMoyenne(): void
    {
        self::assertSame('medium', MeterReadingParser::parse('{"index": 12, "confidence": "sure"}')[0]['confidence']);
    }
}
