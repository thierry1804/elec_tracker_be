<?php

namespace App\Billing;

use App\Entity\AiCall;
use App\Entity\Compteur;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Règles des plans : ce que chaque plan permet, et où en est un compte. Appliqué côté serveur. */
final class PlanPolicy
{
    public const FREE_MAX_COMPTEURS = 1;
    public const FREE_AI_PER_MONTH = 5;

    public function __construct(
        private readonly EntityManagerInterface $em,
        #[Autowire('%env(int:PREMIUM_PRICE_MONTH_AR)%')]
        private readonly int $priceMonthAr,
        #[Autowire('%env(int:PREMIUM_PRICE_YEAR_AR)%')]
        private readonly int $priceYearAr,
    ) {
    }

    /** @return array{maxCompteurs: ?int, aiPerMonth: ?int} null = illimité */
    public function limits(User $user): array
    {
        return $user->isPremium()
            ? ['maxCompteurs' => null, 'aiPerMonth' => null]
            : ['maxCompteurs' => self::FREE_MAX_COMPTEURS, 'aiPerMonth' => self::FREE_AI_PER_MONTH];
    }

    public function compteurCount(User $user): int
    {
        return (int) $this->em->createQuery('SELECT COUNT(c.pk) FROM '.Compteur::class.' c WHERE c.user = :u')
            ->setParameter('u', $user)->getSingleScalarResult();
    }

    /** Nombre de compteurs que ce compte peut encore créer ; null = illimité. */
    public function compteursLeft(User $user): ?int
    {
        $max = $this->limits($user)['maxCompteurs'];

        return null === $max ? null : max(0, $max - $this->compteurCount($user));
    }

    /** @return list<string> */
    public function compteurIds(User $user): array
    {
        return array_column($this->em->createQuery('SELECT c.id FROM '.Compteur::class.' c WHERE c.user = :u')
            ->setParameter('u', $user)->getScalarResult(), 'id');
    }

    public function aiCallsThisMonth(User $user): int
    {
        $start = new \DateTimeImmutable('first day of this month 00:00:00', new \DateTimeZone('UTC'));

        return (int) $this->em->createQuery('SELECT COUNT(c.id) FROM '.AiCall::class.' c WHERE c.user = :u AND c.createdAt >= :s')
            ->setParameters(['u' => $user, 's' => $start])->getSingleScalarResult();
    }

    /** Prix en Ar pour un nombre de mois : le tarif annuel s'applique à partir de 12 mois. */
    public function priceFor(int $months): int
    {
        $years = intdiv($months, 12);

        return $years * $this->priceYearAr + ($months % 12) * $this->priceMonthAr;
    }

    /** @return array<string, mixed> */
    public function summary(User $user): array
    {
        $limits = $this->limits($user);

        return [
            'plan' => $user->isPremium() ? User::PLAN_PREMIUM : User::PLAN_FREE,
            'planUntil' => $user->isPremium() ? $user->getPlanUntil()?->format(\DATE_ATOM) : null,
            'limits' => $limits,
            'usage' => [
                'compteurs' => $this->compteurCount($user),
                'aiThisMonth' => $this->aiCallsThisMonth($user),
            ],
        ];
    }

    /** Prolonge le premium de $months mois à partir de l'échéance en cours (ou d'aujourd'hui). Sans échéance, il le reste. */
    public function extend(User $user, int $months): void
    {
        if ($user->isPremium() && null === $user->getPlanUntil()) {
            return;
        }
        $base = $user->isPremium() ? $user->getPlanUntil() : new \DateTimeImmutable();
        $user->setPlan(User::PLAN_PREMIUM, $base->modify(sprintf('+%d months', $months)));
    }

    /** @return array{monthAr: int, yearAr: int} */
    public function prices(): array
    {
        return ['monthAr' => $this->priceMonthAr, 'yearAr' => $this->priceYearAr];
    }
}
