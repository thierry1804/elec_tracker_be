<?php

namespace App\Entity;

/** Ressource cloisonnée par utilisateur. */
interface OwnedInterface
{
    public function getUser(): ?User;

    public function setUser(User $user): static;

    /** Identifiant fourni par le client (unique par utilisateur). */
    public function getId(): string;
}
