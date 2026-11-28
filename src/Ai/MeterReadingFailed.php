<?php

namespace App\Ai;

/** Échec d'une lecture, avec un code stable pour l'interface et le journal. */
final class MeterReadingFailed extends \RuntimeException
{
    public const KEY_REJECTED = 'key_rejected';
    public const RATE_LIMITED = 'provider_rate_limited';
    public const UNREACHABLE = 'provider_unreachable';
    public const PROVIDER_ERROR = 'provider_error';
    public const REFUSED = 'refused';
    public const UNREADABLE = 'unreadable';

    public function __construct(public readonly string $errorCode, string $message, public readonly int $inputTokens = 0, public readonly int $outputTokens = 0)
    {
        parent::__construct($message);
    }
}
