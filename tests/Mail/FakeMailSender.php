<?php

namespace App\Tests\Mail;

use App\Mail\MailSenderInterface;

/** Garde les e-mails « envoyés » pour les vérifier dans les tests. */
final class FakeMailSender implements MailSenderInterface
{
    /** @var list<array{to: string, subject: string, text: string}> */
    public static array $sent = [];
    public static bool $fail = false;

    public function send(string $to, string $subject, string $text): bool
    {
        if (self::$fail) {
            throw new \RuntimeException('Resend injoignable');
        }
        self::$sent[] = ['to' => $to, 'subject' => $subject, 'text' => $text];

        return true;
    }

    public static function reset(): void
    {
        self::$sent = [];
        self::$fail = false;
    }
}
