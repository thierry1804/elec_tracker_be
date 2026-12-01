<?php

namespace App\Tests\Api;

use App\Entity\User;
use App\Tests\Ai\FakeMeterReader;

/** Plans gratuit / premium : limites appliquées par le serveur, état du compte, facturation manuelle et API admin. */
final class PlanTest extends ApiTestCase
{
    private function em(): \Doctrine\ORM\EntityManagerInterface
    {
        return static::getContainer()->get('doctrine.orm.entity_manager');
    }

    private function actAsFree(string $email = 'free@example.com'): void
    {
        $this->actAs($email);
        $user = $this->em()->getRepository(User::class)->findOneBy(['email' => $email]);
        $user->setPlan(User::PLAN_FREE, null);
        $this->em()->flush();
        $this->em()->clear();
    }

    private function actAsAdmin(): void
    {
        $this->actAs('admin@example.com');
        $this->em()->getRepository(User::class)->findOneBy(['email' => 'admin@example.com'])->setAdmin(true);
        $this->em()->flush();
        $this->em()->clear();
    }

    private function json(string $method, string $uri, ?array $body = null): ?array
    {
        $this->client->request($method, $uri, [], [], ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'], null === $body ? null : json_encode($body, JSON_THROW_ON_ERROR));
        $c = $this->client->getResponse()->getContent();

        return '' === $c ? null : json_decode($c, true);
    }

    // --- Limites ---

    public function testLePlanGratuitAutoriseUnSeulCompteur(): void
    {
        $this->actAsFree();
        $this->createCompteur('un');
        $this->request('POST', '/compteurs', ['id' => 'deux', 'nom' => 'Bureau', 'mode' => 'postpaye']);
        self::assertSame(402, $this->code(), $this->rawBody());
        self::assertCount(1, $this->request('GET', '/compteurs')['hydra:member']);
    }

    public function testLePremiumNEstPasLimite(): void
    {
        $this->createCompteur('un');
        $this->createCompteur('deux');
        $this->createCompteur('trois');
        self::assertCount(3, $this->request('GET', '/compteurs')['hydra:member']);
    }

    public function testUnPremiumExpireRetombeEnGratuitSansPerdreSesDonnees(): void
    {
        $this->createCompteur('un');
        $this->createCompteur('deux');
        $user = $this->em()->getRepository(User::class)->findOneBy(['email' => 'alice@example.com']);
        $user->setPlan(User::PLAN_PREMIUM, new \DateTimeImmutable('-1 day'));
        $this->em()->flush();
        $this->em()->clear();

        self::assertCount(2, $this->request('GET', '/compteurs')['hydra:member']);
        $this->request('POST', '/compteurs', ['id' => 'trois', 'nom' => 'X', 'mode' => 'prepaye']);
        self::assertSame(402, $this->code());
        self::assertSame('free', $this->request('GET', '/auth/me')['plan']);
    }

    public function testLImportRespecteLaLimiteDuPlanGratuit(): void
    {
        $this->actAsFree();
        $two = [['id' => 'c1', 'nom' => 'A', 'mode' => 'prepaye'], ['id' => 'c2', 'nom' => 'B', 'mode' => 'prepaye']];
        $this->import(['compteurs' => $two]);
        self::assertSame(402, $this->code(), $this->rawBody());
        self::assertCount(0, $this->request('GET', '/compteurs')['hydra:member']);

        $this->import(['compteurs' => [$two[0]]]);
        self::assertSame(200, $this->code(), $this->rawBody());
    }

    public function testLaLectureIaGratuiteEstPlafonneeParMois(): void
    {
        $this->actAsFree();
        $this->json('PUT', '/ai/config', ['apiKey' => 'sk-ant-api03-abcdefghijklmnopqrstuvwxyz0123', 'enabled' => true]);
        self::assertSame(200, $this->code(), $this->rawBody());

        // 5 lectures déjà faites ce mois-ci (le plafond mensuel est contrôlé avant la limite quotidienne).
        $user = $this->em()->getRepository(User::class)->findOneBy(['email' => 'free@example.com']);
        for ($i = 0; $i < 5; ++$i) {
            $this->em()->persist((new \App\Entity\AiCall($user, 'lecture_index', 'claude-opus-5-5'))->succeeded(10, 5, 0.001, 12345.0, null, 100));
        }
        $this->em()->flush();
        $this->em()->clear();

        FakeMeterReader::$calls = 0;
        $chunk = static fn (string $t, string $d): string => pack('N', \strlen($d)).$t.$d.pack('N', crc32($t.$d));
        $raw = str_repeat("\x00".str_repeat("\x80\x80\x80", 40), 20);
        $png = "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', 40, 20, 8, 2, 0, 0, 0)).$chunk('IDAT', gzcompress($raw)).$chunk('IEND', '');
        $out = $this->json('POST', '/ai/meter-reading', ['image' => base64_encode($png), 'mediaType' => 'image/png']);
        self::assertSame(402, $this->code(), $this->rawBody());
        self::assertSame('ai_quota', $out['code']);
        self::assertSame(0, FakeMeterReader::$calls, "Le fournisseur ne doit pas être appelé une fois le quota atteint.");

        $cfg = $this->json('GET', '/ai/config');
        self::assertSame(5, $cfg['monthlyLimit']);
        self::assertSame(5, $cfg['usedThisMonth']);
    }

    // --- État du compte ---

    public function testAuthMeExposeLePlanEtLesLimites(): void
    {
        $this->actAsFree();
        $this->createCompteur('un');
        $me = $this->request('GET', '/auth/me');
        self::assertSame('free', $me['plan']);
        self::assertSame(1, $me['limits']['maxCompteurs']);
        self::assertSame(1, $me['usage']['compteurs']);
        self::assertFalse($me['isAdmin']);
        self::assertSame('free@example.com', $me['email']);
    }

    // --- Connexion ---

    public function testUnCompteInviteDemarreEnPremiumEtUnAdminEstReconnu(): void
    {
        $this->anonymous();
        $this->client->request('POST', '/auth/google', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['credential' => 'ok:sub-admin:admin@example.com']));
        self::assertSame(200, $this->code(), $this->rawBody());
        $cookie = $this->client->getResponse()->headers->getCookies()[0];
        $this->client->getCookieJar()->set(new \Symfony\Component\BrowserKit\Cookie($cookie->getName(), $cookie->getValue(), null, '/', 'localhost'));
        $me = $this->request('GET', '/auth/me');
        self::assertTrue($me['isAdmin']);
        self::assertSame('premium', $me['plan']);
    }

    public function testUnInconnuNEstToujoursPasAutoriseQuandLInscriptionEstFermee(): void
    {
        $this->anonymous();
        $this->client->request('POST', '/auth/google', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['credential' => 'ok:sub-x:inconnu@example.com']));
        self::assertSame(403, $this->code());
    }

    // --- Facturation manuelle ---

    public function testDemandeDePaiementPuisValidationActiveLePremium(): void
    {
        $this->actAsFree();
        $state = $this->json('GET', '/billing');
        self::assertSame(200, $this->code());
        self::assertSame(4000, $state['prices']['monthAr']);

        $req = $this->json('POST', '/billing/requests', ['months' => 3, 'method' => 'mvola', 'reference' => 'MP2611.1234.A56789']);
        self::assertSame(201, $this->code(), $this->rawBody());
        self::assertSame(12000, $req['amountAr']);
        self::assertSame('pending', $req['status']);

        $this->json('POST', '/billing/requests', ['months' => 1, 'method' => 'mvola', 'reference' => 'AUTRE-REF-1']);
        self::assertSame(409, $this->code(), 'Une seule demande en attente à la fois.');

        $this->actAsAdmin();
        $list = $this->json('GET', '/admin/payments?status=pending');
        self::assertSame(200, $this->code(), $this->rawBody());
        self::assertCount(1, $list['items']);
        self::assertSame('free@example.com', $list['items'][0]['user']['email']);

        $done = $this->json('POST', '/admin/payments/'.$req['id'].'/decision', ['approve' => true, 'note' => 'reçu']);
        self::assertSame(200, $this->code(), $this->rawBody());
        self::assertSame('approved', $done['status']);

        $this->json('POST', '/admin/payments/'.$req['id'].'/decision', ['approve' => false]);
        self::assertSame(409, $this->code(), 'Une demande ne se traite qu\'une fois.');

        $this->actAs('free@example.com');
        $me = $this->request('GET', '/auth/me');
        self::assertSame('premium', $me['plan']);
        self::assertNotNull($me['planUntil']);
        $this->createCompteur('un');
        $this->createCompteur('deux');
    }

    public function testUneDemandeRefuseeNActivePasLePremium(): void
    {
        $this->actAsFree();
        $req = $this->json('POST', '/billing/requests', ['months' => 1, 'method' => 'orange_money', 'reference' => 'OM-123456']);
        $this->actAsAdmin();
        $this->json('POST', '/admin/payments/'.$req['id'].'/decision', ['approve' => false, 'note' => 'introuvable']);
        self::assertSame(200, $this->code());
        $this->actAs('free@example.com');
        self::assertSame('free', $this->request('GET', '/auth/me')['plan']);
    }

    public function testLesDemandesInvalidesSontRefusees(): void
    {
        $this->actAsFree();
        foreach ([
            ['months' => 0, 'method' => 'mvola', 'reference' => 'ABCD1234'],
            ['months' => 99, 'method' => 'mvola', 'reference' => 'ABCD1234'],
            ['months' => 1, 'method' => 'bitcoin', 'reference' => 'ABCD1234'],
            ['months' => 1, 'method' => 'mvola', 'reference' => 'x'],
        ] as $body) {
            $this->json('POST', '/billing/requests', $body);
            self::assertSame(422, $this->code(), json_encode($body));
        }
    }

    public function testLeTarifAnnuelS_AppliqueAPartirDeDouzeMois(): void
    {
        $this->actAsFree();
        $req = $this->json('POST', '/billing/requests', ['months' => 12, 'method' => 'mvola', 'reference' => 'ANNUEL-001']);
        self::assertSame(40000, $req['amountAr']);
    }

    // --- Admin ---

    public function testLAdminEstReserveAuxAdmins(): void
    {
        $this->actAsFree();
        foreach (['/admin/stats', '/admin/users', '/admin/payments', '/admin/ai-usage'] as $uri) {
            $this->json('GET', $uri);
            self::assertSame(403, $this->code(), $uri);
        }
        $this->anonymous();
        $this->json('GET', '/admin/stats');
        self::assertSame(401, $this->code());
    }

    public function testStatsListeEtChangementDePlan(): void
    {
        $this->actAsFree('f1@example.com');
        $this->actAsAdmin();

        $stats = $this->json('GET', '/admin/stats');
        self::assertSame(200, $this->code(), $this->rawBody());
        self::assertSame(3, $stats['users']['total']); // alice (setUp), f1, admin
        self::assertSame(1, $stats['users']['free']);

        $users = $this->json('GET', '/admin/users?q=f1');
        self::assertSame(1, $users['total']);
        $id = $users['items'][0]['id'];

        $this->json('POST', '/admin/users/'.$id.'/plan', ['plan' => 'premium', 'months' => 2]);
        self::assertSame(200, $this->code(), $this->rawBody());
        self::assertSame('premium', $this->json('GET', '/admin/users/'.$id)['plan']);

        $this->json('POST', '/admin/users/'.$id.'/plan', ['plan' => 'free']);
        self::assertSame('free', $this->json('GET', '/admin/users/'.$id)['plan']);

        $this->json('POST', '/admin/users/'.$id.'/plan', ['plan' => 'gold']);
        self::assertSame(422, $this->code());
        $this->json('GET', '/admin/users/999999');
        self::assertSame(404, $this->code());
    }

    public function testProlongerUnPremiumPartDeLEcheanceEnCours(): void
    {
        $this->actAsFree('f2@example.com');
        $this->actAsAdmin();
        $id = $this->json('GET', '/admin/users?q=f2')['items'][0]['id'];
        $this->json('POST', '/admin/users/'.$id.'/plan', ['plan' => 'premium', 'months' => 1]);
        $first = new \DateTimeImmutable($this->json('GET', '/admin/users/'.$id)['planUntil']);
        $this->json('POST', '/admin/users/'.$id.'/plan', ['plan' => 'premium', 'months' => 1]);
        $second = new \DateTimeImmutable($this->json('GET', '/admin/users/'.$id)['planUntil']);
        self::assertGreaterThan(27 * 86400, $second->getTimestamp() - $first->getTimestamp());
    }
}
