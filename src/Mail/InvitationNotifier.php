<?php

namespace App\Mail;

use App\Entity\AccountMember;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** E-mail d'invitation d'un opérateur. Jamais bloquant : le propriétaire peut renvoyer l'invitation. */
final class InvitationNotifier
{
    public function __construct(
        private readonly MailSenderInterface $mail,
        private readonly LoggerInterface $logger,
        #[Autowire('%env(APP_URL)%')]
        private readonly string $appUrl,
    ) {
    }

    /** @return bool true si l'e-mail est parti */
    public function invite(AccountMember $member, string $token): bool
    {
        $owner = $member->getOwner()->getEmail();
        $link = rtrim($this->appUrl, '/').'/?invitation='.$token;

        try {
            return $this->mail->send(
                $member->getEmail(),
                sprintf('%s vous invite sur ElecTracker', $owner),
                sprintf(
                    "Bonjour,\n\n%s vous invite à saisir ses relevés et ses achats d'électricité sur ElecTracker.\n\nPour accepter, ouvrez ce lien et connectez-vous avec le compte Google %s :\n%s\n\nCe lien est valable 7 jours et ne sert qu'une fois. Si vous ne connaissez pas cette personne, ignorez ce message.\n\nElecTracker\n",
                    $owner,
                    $member->getEmail(),
                    $link,
                ),
            );
        } catch (\Throwable $e) {
            $this->logger->error('Invitation non envoyée', ['error' => $e->getMessage()]);

            return false;
        }
    }
}
