<?php

namespace App\Auth;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Vérifie un ID token Google : signature (JWKS Google), émetteur, audience, expiration, email vérifié. */
final class GoogleIdTokenVerifier implements GoogleIdTokenVerifierInterface
{
    private const JWKS_URL = 'https://www.googleapis.com/oauth2/v3/certs';
    private const ISSUERS = ['accounts.google.com', 'https://accounts.google.com'];

    public function __construct(
        private readonly HttpClientInterface $http,
        private readonly CacheInterface $cache,
        #[Autowire('%env(GOOGLE_CLIENT_ID)%')]
        private readonly string $clientId,
    ) {
    }

    public function verify(string $idToken): GoogleIdentity
    {
        if ('' === $this->clientId || '' === $idToken) {
            throw new InvalidGoogleToken();
        }

        try {
            $jwks = $this->cache->get('google_jwks', function (ItemInterface $item): array {
                $item->expiresAfter(3600);

                return $this->http->request('GET', self::JWKS_URL, ['timeout' => 5])->toArray();
            });
            JWT::$leeway = 30;
            $claims = (array) JWT::decode($idToken, JWK::parseKeySet($jwks, 'RS256'));
        } catch (\Throwable) {
            throw new InvalidGoogleToken();
        }

        $sub = $claims['sub'] ?? null;
        $email = $claims['email'] ?? null;
        if (
            !\in_array($claims['iss'] ?? null, self::ISSUERS, true)
            || ($claims['aud'] ?? null) !== $this->clientId
            || !\is_string($sub) || '' === $sub || \strlen($sub) > 64
            || !\is_string($email) || '' === $email
            || true !== ($claims['email_verified'] ?? false)
        ) {
            throw new InvalidGoogleToken();
        }

        return new GoogleIdentity($sub, mb_strtolower($email));
    }
}
