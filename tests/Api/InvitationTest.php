<?php

namespace App\Tests\Api;

use App\Auth\SessionManager;
use App\Entity\AccountMember;
use App\Entity\User;
use App\Tests\Mail\FakeMailSender;

/** Invitation d'un opérateur : création, liste, révocation, acceptation, départ, renvoi. */
final class InvitationTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        FakeMailSender::reset();
    }

    private function json(string $method, string $uri, ?array $body = null): ?array
    {
        $this->client->request($method, $uri, [], [], ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'], null === $body ? null : json_encode($body, JSON_THROW_ON_ERROR));
        $c = $this->client->getResponse()->getContent();

        return '' === $c ? null : json_decode($c, true);
    }

    private function setFree(string $email): void
    {
        $this->actAs($email);
        $this->em()->getRepository(User::class)->findOneBy(['email' => $email])->setPlan(User::PLAN_FREE, null);
        $this->em()->flush();
        $this->em()->clear();
    }

    /** Invite en tant que propriétaire connecté ; renvoie [réponse, jeton extrait de l'e-mail]. */
    private function invite(string $email = 'op@example.com'): array
    {
        $out = $this->json('POST', '/account/invitations', ['email' => $email]);
        $token = null;
        if (201 === $this->code()) {
            $mail = end(FakeMailSender::$sent);
            self::assertSame(mb_strtolower($email), $mail['to']);
            self::assertSame(1, preg_match('~/\?invitation=([A-Za-z0-9_-]+)~', $mail['text'], $m), $mail['text']);
            $token = $m[1];
        }

        return [$out, $token];
    }

    private function seedReleve(): void
    {
        $this->createCompteur('principal', 'Maison Alice');
        $this->request('POST', '/releves', ['id' => 'r1', 'compteur' => '/compteurs/principal', 'date' => '2026-11-28T09:00:00.000Z', 'creditRestantKwh' => 10]);
        self::assertSame(201, $this->code(), $this->rawBody());
    }

    private function releveCount(): int
    {
        return $this->request('GET', '/releves')['hydra:totalItems'];
    }

    // --- création ---

    public function testInvitationCreeEnvoieUnEmailAvecUnJetonHache(): void
    {
        [$out, $token] = $this->invite('Op@Example.com');
        self::assertSame(201, $this->code(), $this->rawBody());
        self::assertSame('op@example.com', $out['email']);
        self::assertSame('pending', $out['status']);
        self::assertArrayNotHasKey('token', $out);
        self::assertStringContainsString('alice@example.com', end(FakeMailSender::$sent)['text']);

        $hashes = $this->em()->getConnection()->fetchFirstColumn('SELECT token_hash FROM account_member');
        self::assertNotContains($token, $hashes);
        self::assertContains(SessionManager::hash($token), $hashes);
    }

    public function testInvitationRefuseeSansPremium(): void
    {
        $this->setFree('alice@example.com');
        $this->invite();
        self::assertSame(402, $this->code());
        self::assertSame([], FakeMailSender::$sent);
    }

    public function testUnSeulInvite(): void
    {
        $this->invite('op1@example.com');
        self::assertSame(201, $this->code());
        $this->invite('op2@example.com');
        self::assertSame(409, $this->code());
    }

    public function testInvitationExpireeEstRemplacee(): void
    {
        [$out] = $this->invite('op1@example.com');
        $this->em()->getConnection()->executeStatement("UPDATE account_member SET expires_at = '2020-01-01 00:00:00.000'");
        $this->invite('op2@example.com');
        self::assertSame(201, $this->code(), $this->rawBody());
        $members = $this->json('GET', '/account/members');
        self::assertSame('op2@example.com', $members['member']['email']);
    }

    public function testEmailInvalideOuLePropre(): void
    {
        $this->invite('pas-un-email');
        self::assertSame(422, $this->code());
        $this->invite('alice@example.com');
        self::assertSame(422, $this->code());
        $this->json('POST', '/account/invitations', []);
        self::assertSame(422, $this->code());
    }

    public function testNeJamaisInviterQuelquunDejaOperateurOuProprietaireDOperateur(): void
    {
        $this->linkOperator('bob@example.com', 'op@example.com');
        $this->actAs('alice@example.com');
        $this->invite('op@example.com');
        self::assertSame(409, $this->code(), "déjà opérateur d'un autre compte");

        $this->linkOperator('carol@example.com', 'dave@example.com');
        $this->actAs('alice@example.com');
        $this->invite('carol@example.com');
        self::assertSame(409, $this->code(), 'déjà propriétaire avec un opérateur actif');
    }

    public function testUnOperateurNePeutPasInviter(): void
    {
        $this->linkOperator();
        $this->actAs('op@example.com');
        $this->invite('autre@example.com');
        self::assertSame(403, $this->code());
    }

    public function testAuthentificationRequise(): void
    {
        $this->anonymous();
        foreach ([['POST', '/account/invitations'], ['GET', '/account/members'], ['POST', '/account/invitations/accept'], ['DELETE', '/account/membership']] as [$m, $u]) {
            $this->json($m, $u, 'GET' === $m || 'DELETE' === $m ? null : []);
            self::assertSame(401, $this->code(), "$m $u");
        }
    }

    // --- liste et révocation ---

    public function testListeDuMembre(): void
    {
        self::assertNull($this->json('GET', '/account/members')['member']);
        $this->invite();
        $r = $this->json('GET', '/account/members');
        self::assertSame('pending', $r['member']['status']);
        self::assertFalse($r['member']['expired']);
        self::assertFalse($r['suspended']);

        $this->setFree('alice@example.com');
        self::assertTrue($this->json('GET', '/account/members')['suspended']);
    }

    public function testRevocationCoupeLAccesImmediatement(): void
    {
        $this->seedReleve();
        $this->linkOperator();
        $id = $this->json('GET', '/account/members')['member']['id'];

        $this->actAs('op@example.com');
        self::assertSame(1, $this->releveCount());

        $this->actAs('alice@example.com');
        $this->json('DELETE', '/account/members/'.$id);
        self::assertSame(204, $this->code());

        $this->actAs('op@example.com');
        self::assertSame(0, $this->releveCount());

        $this->actAs('alice@example.com');
        self::assertNull($this->json('GET', '/account/members')['member']);
        $this->invite('autre@example.com');
        self::assertSame(201, $this->code(), 'la place est libérée');
    }

    public function testRevoquerUnMembreDUnAutreProprietaire(): void
    {
        $this->linkOperator();
        $id = $this->json('GET', '/account/members')['member']['id'];
        $this->actAs('bob@example.com');
        $this->json('DELETE', '/account/members/'.$id);
        self::assertSame(404, $this->code());
    }

    // --- acceptation ---

    public function testAcceptationActiveLOperateur(): void
    {
        $this->seedReleve();
        [, $token] = $this->invite();
        $this->actAs('op@example.com');
        self::assertSame(0, $this->releveCount());

        $out = $this->json('POST', '/account/invitations/accept', ['token' => $token]);
        self::assertSame(200, $this->code(), $this->rawBody());
        self::assertSame('alice@example.com', $out['ownerEmail']);
        self::assertSame(1, $this->releveCount());

        self::assertSame([null], $this->em()->getConnection()->fetchFirstColumn('SELECT token_hash FROM account_member'));
        $this->json('POST', '/account/invitations/accept', ['token' => $token]);
        self::assertSame(410, $this->code(), 'jeton à usage unique');
    }

    public function testAcceptationRefuseePourUnAutreEmail(): void
    {
        [, $token] = $this->invite('op@example.com');
        $this->actAs('mallory@example.com');
        $this->json('POST', '/account/invitations/accept', ['token' => $token]);
        self::assertSame(403, $this->code());

        $this->actAs('op@example.com');
        $this->json('POST', '/account/invitations/accept', ['token' => $token]);
        self::assertSame(200, $this->code(), 'le jeton reste valable pour le bon compte');
    }

    public function testAcceptationJetonInconnuExpireOuRevoque(): void
    {
        $this->actAs('op@example.com');
        $this->json('POST', '/account/invitations/accept', ['token' => 'inconnu']);
        self::assertSame(410, $this->code());
        $this->json('POST', '/account/invitations/accept', []);
        self::assertSame(422, $this->code());

        $this->actAs('alice@example.com');
        [, $expired] = $this->invite();
        $this->em()->getConnection()->executeStatement("UPDATE account_member SET expires_at = '2020-01-01 00:00:00.000'");
        $this->actAs('op@example.com');
        $this->json('POST', '/account/invitations/accept', ['token' => $expired]);
        self::assertSame(410, $this->code());

        $this->actAs('alice@example.com');
        $this->em()->getConnection()->executeStatement("UPDATE account_member SET status = 'revoked', slot = NULL");
        [, $fresh] = $this->invite();
        $id = $this->json('GET', '/account/members')['member']['id'];
        $this->json('DELETE', '/account/members/'.$id);
        $this->actAs('op@example.com');
        $this->json('POST', '/account/invitations/accept', ['token' => $fresh]);
        self::assertSame(410, $this->code(), 'invitation révoquée');
    }

    public function testAcceptationRefuseeSiLInviteEstDevenuOperateurAilleurs(): void
    {
        [, $token] = $this->invite('op@example.com');
        $this->linkOperator('bob@example.com', 'op@example.com');
        $this->actAs('op@example.com');
        $this->json('POST', '/account/invitations/accept', ['token' => $token]);
        self::assertSame(409, $this->code());
    }

    // --- départ et renvoi ---

    public function testLOperateurQuitteLeCompte(): void
    {
        $this->seedReleve();
        $this->linkOperator();
        $this->actAs('op@example.com');
        self::assertSame(1, $this->releveCount());
        $this->json('DELETE', '/account/membership');
        self::assertSame(204, $this->code());
        self::assertSame(0, $this->releveCount());
        $this->json('DELETE', '/account/membership');
        self::assertSame(404, $this->code());
    }

    public function testRenvoiRegenereLeJetonEtLEcheance(): void
    {
        [, $old] = $this->invite();
        $id = $this->json('GET', '/account/members')['member']['id'];
        FakeMailSender::reset();

        $this->json('POST', '/account/members/'.$id.'/resend');
        self::assertSame(200, $this->code(), $this->rawBody());
        self::assertCount(1, FakeMailSender::$sent);
        preg_match('~/\?invitation=([A-Za-z0-9_-]+)~', FakeMailSender::$sent[0]['text'], $m);
        self::assertNotSame($old, $m[1]);

        $this->actAs('op@example.com');
        $this->json('POST', '/account/invitations/accept', ['token' => $old]);
        self::assertSame(410, $this->code(), "l'ancien jeton ne fonctionne plus");
        $this->json('POST', '/account/invitations/accept', ['token' => $m[1]]);
        self::assertSame(200, $this->code());

        $this->actAs('alice@example.com');
        $this->json('POST', '/account/members/'.$id.'/resend');
        self::assertSame(409, $this->code(), 'déjà actif : rien à renvoyer');
    }

    public function testUnEchecDEnvoiNeBloquePas(): void
    {
        FakeMailSender::$fail = true;
        $out = $this->json('POST', '/account/invitations', ['email' => 'op@example.com']);
        self::assertSame(201, $this->code(), $this->rawBody());
        self::assertFalse($out['emailSent']);
    }
}
