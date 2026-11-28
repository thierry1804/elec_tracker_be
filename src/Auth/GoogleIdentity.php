<?php

namespace App\Auth;

final readonly class GoogleIdentity
{
    public function __construct(
        public string $sub,
        public string $email,
    ) {
    }
}
