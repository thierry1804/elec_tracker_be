<?php

namespace App\Tests\Api;

use App\Auth\SessionManager;

final class AuthTest extends ApiTestCase
{
    private function login(string $credential): ?array
    {
        $this->anonymous();
        $this->client->request('POST', '/auth/google', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['credential' => $credential]));
        $content = $this->client->getResponse()->getContent();

        return '' === $content ? null : json_decode($content, true);
    }

    public function testConnexionGoogleCreeUneSessionCookieHttpOnly(): void
    {
        $out = $this->login('ok:sub-alice@example.com:alice@example.com');
        self::assertSame(200, $this->code(), $this->rawBody());
        self::assertSame('alice@example.com', $out['email']);

        $cookie = $this->client->getResponse()->headers->getCookies()[0];
        self::assertSame(SessionManager::COOKIE, $cookie->getName());
        self::assertTrue($cookie->isHttpOnly());
        self::assertSame('lax', $cookie->getSameSite());
        self::assertSame('/', $cookie->getPath());
        self::assertGreaterThan(time() + 86400 * 29, $cookie->getExpiresTime());
        self::assertStringNotContainsString($cookie->getValue(), $this->rawBody());

        // Le cookie reçu ouvre bien l'accès, et /auth/me renvoie l'utilisateur.
        $this->client->getCookieJar()->set(new \Symfony\Component\BrowserKit\Cookie(SessionManager::COOKIE, $cookie->getValue(), null, '/', 'localhost'));
        $me = $this->request('GET', '/auth/me');
        self::assertSame(200, $this->code());
        self::assertSame('alice@example.com', $me['email']);
        $this->request('GET', '/compteurs');
        self::assertSame(200, $this->code());
    }

    public function testLaReponseIndiqueSiLeCompteVientDEtreCree(): void
    {
        $first = $this->login('ok:sub-bob@example.com:bob@example.com');
        self::assertSame(200, $this->code(), $this->rawBody());
        self::assertTrue($first['created']);

        $second = $this->login('ok:sub-bob@example.com:bob@example.com');
        self::assertSame(200, $this->code());
        self::assertFalse($second['created']);
    }

    public function testLeJetonDeSessionNEstPasStockeEnClair(): void
    {
        $this->login('ok:sub-alice@example.com:alice@example.com');
        $token = $this->client->getResponse()->headers->getCookies()[0]->getValue();
        $em = static::getContainer()->get('doctrine.orm.entity_manager');
        $hashes = $em->getConnection()->fetchFirstColumn('SELECT token_hash FROM app_session');
        self::assertNotContains($token, $hashes);
        self::assertContains(SessionManager::hash($token), $hashes);
    }

    public function testEmailNonAutorise(): void
    {
        $this->login('ok:sub-mallory:mallory@example.com');
        self::assertSame(403, $this->code());
        self::assertSame([], $this->client->getResponse()->headers->getCookies());
    }

    public function testEmailDejaLieAUnAutreCompteGoogleRefuse(): void
    {
        $this->login('ok:autre-sub:alice@example.com');
        self::assertSame(403, $this->code());
        self::assertSame([], $this->client->getResponse()->headers->getCookies());
    }

    public function testJetonGoogleInvalide(): void
    {
        foreach (['n-importe-quoi', 'ok:seulement-deux', ''] as $bad) {
            $this->login($bad);
            self::assertContains($this->code(), [401, 422], $bad);
            self::assertSame([], $this->client->getResponse()->headers->getCookies());
        }
    }

    public function testCorpsInvalide(): void
    {
        $this->anonymous();
        $this->client->request('POST', '/auth/google', [], [], ['CONTENT_TYPE' => 'application/json'], '{"pas":"credential"}');
        self::assertSame(422, $this->code());
        $this->client->request('POST', '/auth/google', [], [], ['CONTENT_TYPE' => 'application/json'], 'pas du json');
        self::assertSame(422, $this->code());
    }

    public function testSeulPostEstPublic(): void
    {
        $this->anonymous();
        $this->client->request('GET', '/auth/google');
        self::assertContains($this->code(), [401, 405]);
    }

    public function testDeconnexionInvalideLaSession(): void
    {
        $this->login('ok:sub-alice@example.com:alice@example.com');
        $token = $this->client->getResponse()->headers->getCookies()[0]->getValue();
        $this->client->getCookieJar()->set(new \Symfony\Component\BrowserKit\Cookie(SessionManager::COOKIE, $token, null, '/', 'localhost'));

        $this->client->request('POST', '/auth/logout');
        self::assertSame(204, $this->code());

        $this->client->getCookieJar()->set(new \Symfony\Component\BrowserKit\Cookie(SessionManager::COOKIE, $token, null, '/', 'localhost'));
        $this->request('GET', '/compteurs');
        self::assertSame(401, $this->code());
    }

    private function invitePending(string $email, string $status = 'pending', string $expires = '+7 days'): void
    {
        $em = $this->em();
        $owner = $em->getRepository(\App\Entity\User::class)->findOneBy(['email' => 'alice@example.com']);
        $m = new \App\Entity\AccountMember($owner, $email, new \DateTimeImmutable($expires));
        $m->setTokenHash('x')->setStatus($status);
        $em->persist($m);
        $em->flush();
        $em->clear();
    }

    private function useLoginCookie(): void
    {
        $token = $this->client->getResponse()->headers->getCookies()[0]->getValue();
        $this->client->getCookieJar()->set(new \Symfony\Component\BrowserKit\Cookie(SessionManager::COOKIE, $token, null, '/', 'localhost'));
    }

    public function testUnInviteEnAttenteSeConnecteSansAccesPremium(): void
    {
        $this->invitePending('op@example.com');
        $out = $this->login('ok:sub-op:op@example.com');
        self::assertSame(200, $this->code(), $this->rawBody());
        self::assertTrue($out['created']);

        $this->useLoginCookie();
        $me = $this->request('GET', '/auth/me');
        self::assertSame('free', $me['plan'], "l'invitation n'offre pas de premium propre");
        self::assertSame('owner', $me['role']);
    }

    public function testInvitationExpireeOuRevoqueeNOuvrePasLaConnexion(): void
    {
        $this->invitePending('old@example.com', 'pending', '-1 day');
        $this->login('ok:sub-old:old@example.com');
        self::assertSame(403, $this->code());

        $this->invitePending('gone@example.com', 'revoked');
        $this->login('ok:sub-gone:gone@example.com');
        self::assertSame(403, $this->code());
    }

    public function testUnOperateurActifPeutSeReconnecter(): void
    {
        $this->linkOperator();
        $out = $this->login('ok:sub-op@example.com:op@example.com');
        self::assertSame(200, $this->code(), 'session expirée : la reconnexion Google doit rester possible');
        self::assertFalse($out['created']);

        $m = $this->em()->getRepository(\App\Entity\AccountMember::class)->findOneBy([]);
        $m->setStatus(\App\Entity\AccountMember::REVOKED);
        $this->em()->flush();
        $this->login('ok:sub-op@example.com:op@example.com');
        self::assertSame(403, $this->code(), "révoqué : l'accès est fermé comme pour tout compte hors liste blanche");
    }

    public function testMeDUnProprietaire(): void
    {
        $this->login('ok:sub-alice@example.com:alice@example.com');
        $this->useLoginCookie();
        $me = $this->request('GET', '/auth/me');
        self::assertSame('owner', $me['role']);
        self::assertNull($me['ownerEmail']);
        foreach (['email', 'isAdmin', 'plan', 'planUntil', 'limits', 'usage'] as $legacy) {
            self::assertArrayHasKey($legacy, $me);
        }
    }

    public function testMeDUnOperateurRenvoieLePlanDuProprietaire(): void
    {
        $this->actAs('alice@example.com');
        $this->createCompteur('principal', 'Maison Alice');
        $this->linkOperator();
        $this->em()->getRepository(\App\Entity\User::class)->findOneBy(['email' => 'op@example.com'])->setPlan(\App\Entity\User::PLAN_FREE, null);
        $this->em()->flush();
        $this->em()->clear();

        $this->actAs('op@example.com');
        $me = $this->request('GET', '/auth/me');
        self::assertSame('op@example.com', $me['email']);
        self::assertSame('operator', $me['role']);
        self::assertSame('alice@example.com', $me['ownerEmail']);
        self::assertSame('premium', $me['plan'], "le plan est celui du propriétaire, pas le plan gratuit de l'opérateur");
        self::assertNull($me['limits']['maxCompteurs']);
        self::assertSame(1, $me['usage']['compteurs']);
    }

    public function testMeDUnExOperateurRedevientProprietaireDeSonEspace(): void
    {
        $this->linkOperator();
        $this->em()->getRepository(\App\Entity\User::class)->findOneBy(['email' => 'alice@example.com'])->setPlan(\App\Entity\User::PLAN_FREE, null);
        $this->em()->getRepository(\App\Entity\User::class)->findOneBy(['email' => 'op@example.com'])->setPlan(\App\Entity\User::PLAN_FREE, null);
        $this->em()->flush();
        $this->em()->clear();

        $this->actAs('op@example.com');
        $me = $this->request('GET', '/auth/me');
        self::assertSame('owner', $me['role']);
        self::assertNull($me['ownerEmail']);
        self::assertSame('free', $me['plan']);
    }

    public function testChaqueConnexionAUnUtilisateurDistinct(): void
    {
        $this->login('ok:sub-alice@example.com:alice@example.com');
        $aliceCookie = $this->client->getResponse()->headers->getCookies()[0]->getValue();
        $this->login('ok:sub-bob@example.com:bob@example.com');
        $bobCookie = $this->client->getResponse()->headers->getCookies()[0]->getValue();
        self::assertNotSame($aliceCookie, $bobCookie);

        $this->client->getCookieJar()->set(new \Symfony\Component\BrowserKit\Cookie(SessionManager::COOKIE, $bobCookie, null, '/', 'localhost'));
        self::assertSame('bob@example.com', $this->request('GET', '/auth/me')['email']);
    }
}
