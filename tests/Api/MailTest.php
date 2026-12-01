<?php

namespace App\Tests\Api;

use App\Entity\User;
use App\Tests\Mail\FakeMailSender;

/** E-mails du parcours d'abonnement : admin prévenu d'une demande, client informé de la décision, envoi jamais bloquant. */
final class MailTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        FakeMailSender::reset();
    }

    private function em(): \Doctrine\ORM\EntityManagerInterface
    {
        return static::getContainer()->get('doctrine.orm.entity_manager');
    }

    private function actAsFree(string $email = 'client@example.com'): void
    {
        $this->actAs($email);
        $this->em()->getRepository(User::class)->findOneBy(['email' => $email])->setPlan(User::PLAN_FREE, null);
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

    private function request3Months(): array
    {
        $req = $this->json('POST', '/billing/requests', ['months' => 3, 'method' => 'mvola', 'reference' => 'MP2611.1234.A56789']);
        self::assertSame(201, $this->code(), $this->rawBody());

        return $req;
    }

    public function testUneDemandePrevientLAdmin(): void
    {
        $this->actAsFree();
        $this->request3Months();

        self::assertCount(1, FakeMailSender::$sent);
        $mail = FakeMailSender::$sent[0];
        self::assertSame('contact@haythi.mg', $mail['to']);
        self::assertStringContainsString('client@example.com', $mail['subject']);
        self::assertStringContainsString('12 000 Ar', $mail['subject']);
        self::assertStringContainsString('MP2611.1234.A56789', $mail['text']);
        self::assertStringContainsString('electracker-admin.haythi.mg', $mail['text']);
    }

    public function testLaValidationInformeLeClientAvecLaDateDeFin(): void
    {
        $this->actAsFree();
        $req = $this->request3Months();
        FakeMailSender::reset();

        $this->actAsAdmin();
        $this->json('POST', '/admin/payments/'.$req['id'].'/decision', ['approve' => true]);
        self::assertSame(200, $this->code(), $this->rawBody());

        self::assertCount(1, FakeMailSender::$sent);
        $mail = FakeMailSender::$sent[0];
        self::assertSame('client@example.com', $mail['to']);
        self::assertStringContainsString('activé', $mail['subject']);
        self::assertStringContainsString('jusqu\'au', $mail['text']);
        self::assertStringContainsString('electracker.haythi.mg', $mail['text']);
    }

    public function testLeRefusInformeLeClientAvecLeMotif(): void
    {
        $this->actAsFree();
        $req = $this->request3Months();
        FakeMailSender::reset();

        $this->actAsAdmin();
        $this->json('POST', '/admin/payments/'.$req['id'].'/decision', ['approve' => false, 'note' => 'Référence introuvable']);
        self::assertSame(200, $this->code());

        self::assertCount(1, FakeMailSender::$sent);
        $mail = FakeMailSender::$sent[0];
        self::assertSame('client@example.com', $mail['to']);
        self::assertStringContainsString('pas pu être validée', $mail['subject']);
        self::assertStringContainsString('Référence introuvable', $mail['text']);
    }

    public function testUnEnvoiEnEchecNeBloqueJamaisLaDemandeNiLaDecision(): void
    {
        $this->actAsFree();
        FakeMailSender::$fail = true;
        $req = $this->request3Months();
        self::assertSame('pending', $req['status']);

        $this->actAsAdmin();
        $done = $this->json('POST', '/admin/payments/'.$req['id'].'/decision', ['approve' => true]);
        self::assertSame(200, $this->code(), $this->rawBody());
        self::assertSame('approved', $done['status']);

        // Le premium est bien activé malgré l'échec de l'e-mail.
        $this->actAs('client@example.com');
        self::assertSame('premium', $this->request('GET', '/auth/me')['plan']);
    }

    public function testUneDemandeInvalideNEnvoieRien(): void
    {
        $this->actAsFree();
        $this->json('POST', '/billing/requests', ['months' => 0, 'method' => 'mvola', 'reference' => 'ABCD1234']);
        self::assertSame(422, $this->code());
        self::assertCount(0, FakeMailSender::$sent);
    }
}
