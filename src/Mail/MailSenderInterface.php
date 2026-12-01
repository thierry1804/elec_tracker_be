<?php

namespace App\Mail;

interface MailSenderInterface
{
    /** Envoie un e-mail texte. Ne lève jamais d'exception : retourne false en cas d'échec ou si l'envoi est désactivé. */
    public function send(string $to, string $subject, string $text): bool;
}
