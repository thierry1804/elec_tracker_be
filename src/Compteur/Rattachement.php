<?php

namespace App\Compteur;

use App\Entity\Compteur;

/** Règles de rattachement d'un compteur divisionnaire à un compteur principal : un seul niveau, compteurs postpayés. */
final class Rattachement
{
    /** Message du premier refus, ou null si le rattachement (ou son absence) est permis. */
    public static function erreur(Compteur $compteur, bool $aDesDivisionnaires): ?string
    {
        if ($aDesDivisionnaires && 'postpaye' !== $compteur->getMode()) {
            return 'Un compteur qui a des compteurs divisionnaires doit rester postpayé.';
        }

        $parent = $compteur->getParent();
        if (null === $parent) {
            return null;
        }

        return match (true) {
            $parent === $compteur => 'Un compteur ne peut pas être rattaché à lui-même.',
            null !== $parent->getParent() => 'Le compteur choisi est déjà un compteur divisionnaire : il ne peut pas servir de principal.',
            $aDesDivisionnaires => 'Ce compteur a des compteurs divisionnaires : il ne peut pas être rattaché à un autre.',
            'postpaye' !== $compteur->getMode() => 'Seul un compteur postpayé peut être rattaché à un principal.',
            'postpaye' !== $parent->getMode() => 'Le compteur principal doit être postpayé.',
            default => null,
        };
    }
}
