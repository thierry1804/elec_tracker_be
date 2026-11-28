<?php

namespace App\Ai;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Chiffre la clé API stockée en base (libsodium, secretbox). La clé de chiffrement dérive de APP_SECRET : sans ce
 * secret, la base seule ne livre pas les clés. Changer APP_SECRET rend les clés enregistrées illisibles (à ressaisir).
 */
final class AiKeyCipher
{
    private string $key;

    public function __construct(#[Autowire('%env(APP_SECRET)%')] string $appSecret)
    {
        if ('' === $appSecret) {
            throw new \LogicException('APP_SECRET est vide : impossible de chiffrer les clés API.');
        }
        // HKDF : une clé de 32 octets à partir d'un secret de longueur quelconque, liée à cet usage.
        $this->key = hash_hkdf('sha256', $appSecret, SODIUM_CRYPTO_SECRETBOX_KEYBYTES, 'electracker/ai-key/v1');
    }

    public function encrypt(string $plain): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return base64_encode($nonce.sodium_crypto_secretbox($plain, $nonce, $this->key));
    }

    /** @throws \RuntimeException si la valeur est altérée ou chiffrée avec un autre secret */
    public function decrypt(string $encoded): string
    {
        $raw = base64_decode($encoded, true);
        if (false === $raw || \strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            throw new \RuntimeException('Clé chiffrée illisible.');
        }
        $nonce = substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $plain = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $nonce, $this->key);
        if (false === $plain) {
            throw new \RuntimeException('Clé chiffrée illisible (secret modifié ?).');
        }

        return $plain;
    }
}
