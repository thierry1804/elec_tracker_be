<?php

namespace App\Auth;

interface GoogleIdTokenVerifierInterface
{
    /** @throws InvalidGoogleToken */
    public function verify(string $idToken): GoogleIdentity;
}
