<?php

namespace App\Tests\Auth;

use App\Auth\GoogleIdentity;
use App\Auth\GoogleIdTokenVerifierInterface;
use App\Auth\InvalidGoogleToken;

/** Jeton de test accepté : "ok:<sub>:<email>". */
final class FakeGoogleIdTokenVerifier implements GoogleIdTokenVerifierInterface
{
    public function verify(string $idToken): GoogleIdentity
    {
        $parts = explode(':', $idToken, 3);
        if (3 !== \count($parts) || 'ok' !== $parts[0]) {
            throw new InvalidGoogleToken();
        }

        return new GoogleIdentity($parts[1], $parts[2]);
    }
}
