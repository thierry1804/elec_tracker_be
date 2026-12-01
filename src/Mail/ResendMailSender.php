<?php

namespace App\Mail;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Envoi via l'API Resend. Sans clé API (développement, tests), rien n'est envoyé. */
final class ResendMailSender implements MailSenderInterface
{
    private const ENDPOINT = 'https://api.resend.com/emails';

    public function __construct(
        private readonly HttpClientInterface $http,
        private readonly LoggerInterface $logger,
        #[Autowire('%env(RESEND_API_KEY)%')]
        private readonly string $apiKey,
        #[Autowire('%env(MAIL_FROM)%')]
        private readonly string $from,
        #[Autowire('%env(MAIL_REPLY_TO)%')]
        private readonly string $replyTo,
    ) {
    }

    public function send(string $to, string $subject, string $text): bool
    {
        if ('' === $this->apiKey) {
            return false;
        }

        try {
            $response = $this->http->request('POST', self::ENDPOINT, [
                'auth_bearer' => $this->apiKey,
                'timeout' => 8,
                'json' => ['from' => $this->from, 'to' => [$to], 'reply_to' => $this->replyTo, 'subject' => $subject, 'text' => $text],
            ]);
            if ($response->getStatusCode() >= 300) {
                $this->logger->error('Resend a refusé l\'e-mail', ['status' => $response->getStatusCode()]);

                return false;
            }

            return true;
        } catch (\Throwable $e) {
            $this->logger->error('Envoi d\'e-mail impossible', ['error' => $e->getMessage()]);

            return false;
        }
    }
}
