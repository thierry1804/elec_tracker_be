<?php

namespace App\Mail;

use App\Entity\PaymentRequest;
use App\Entity\User;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** E-mails du parcours d'abonnement : prévenir l'admin d'une demande, informer le client de la décision. Jamais bloquant. */
final class BillingNotifier
{
    private const MONTHS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

    public function __construct(
        private readonly MailSenderInterface $mail,
        private readonly LoggerInterface $logger,
        #[Autowire('%env(MAIL_ADMIN_TO)%')]
        private readonly string $adminTo,
        #[Autowire('%env(ADMIN_URL)%')]
        private readonly string $adminUrl,
        #[Autowire('%env(APP_URL)%')]
        private readonly string $appUrl,
    ) {
    }

    public function newRequest(PaymentRequest $pay): void
    {
        if ('' === $this->adminTo) {
            return;
        }
        $this->safely(fn () => $this->mail->send(
            $this->adminTo,
            sprintf('[ElecTracker] Demande premium : %s, %s Ar', $pay->getUser()->getEmail(), $this->amount($pay->getAmountAr())),
            sprintf(
                "Nouvelle demande de premium.\n\nCompte : %s\nDurée : %d mois\nMontant : %s Ar\nMoyen : %s\nRéférence : %s\n\nVérifiez le paiement reçu puis validez ou refusez la demande :\n%s\n",
                $pay->getUser()->getEmail(),
                $pay->getMonths(),
                $this->amount($pay->getAmountAr()),
                $pay->getMethod(),
                $pay->getReference(),
                $this->adminUrl,
            ),
        ));
    }

    public function decided(PaymentRequest $pay): void
    {
        $user = $pay->getUser();
        if (PaymentRequest::APPROVED === $pay->getStatus()) {
            $until = $user->getPlanUntil();
            $this->safely(fn () => $this->mail->send(
                $user->getEmail(),
                'Votre premium ElecTracker est activé',
                sprintf(
                    "Bonjour,\n\nVotre paiement de %s Ar (référence %s) est confirmé. Votre premium est actif %s.\n\nOuvrir ElecTracker : %s\n\nUne question ? Répondez simplement à ce message.\n\nElecTracker\n",
                    $this->amount($pay->getAmountAr()),
                    $pay->getReference(),
                    null === $until ? 'sans date de fin' : 'jusqu\'au '.$this->date($until),
                    $this->appUrl,
                ),
            ));

            return;
        }

        $note = $pay->getNote();
        $this->safely(fn () => $this->mail->send(
            $user->getEmail(),
            'Votre demande de premium n\'a pas pu être validée',
            sprintf(
                "Bonjour,\n\nNous n'avons pas pu valider votre demande de premium (référence %s).%s\n\nSi vous pensez qu'il s'agit d'une erreur, répondez à ce message en indiquant la référence de votre paiement : nous le vérifierons.\n\nElecTracker\n",
                $pay->getReference(),
                null !== $note && '' !== $note ? "\nMotif : ".$note : '',
            ),
        ));
    }

    private function safely(callable $send): void
    {
        try {
            $send();
        } catch (\Throwable $e) {
            $this->logger->error('Notification d\'abonnement non envoyée', ['error' => $e->getMessage()]);
        }
    }

    private function amount(int $ar): string
    {
        return number_format($ar, 0, ',', ' ');
    }

    private function date(\DateTimeImmutable $d): string
    {
        return sprintf('%d %s %d', (int) $d->format('j'), self::MONTHS[(int) $d->format('n') - 1], (int) $d->format('Y'));
    }
}
