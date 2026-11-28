<?php

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Trace d'un appel à l'IA : jetons, coût et issue. La photo et l'index lu ne sont pas conservés au-delà de la valeur. */
#[ORM\Entity]
#[ORM\Table(name: 'ai_call', options: ['charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci'])]
#[ORM\Index(name: 'idx_ai_call_user_date', columns: ['user_id', 'created_at'])]
class AiCall
{
    public const OK = 'ok';
    public const FAILED = 'echec';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(name: 'created_at', type: 'utc_datetime_ms')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(length: 32)]
    private string $feature;

    #[ORM\Column(length: 64)]
    private string $model;

    #[ORM\Column(name: 'input_tokens')]
    private int $inputTokens = 0;

    #[ORM\Column(name: 'output_tokens')]
    private int $outputTokens = 0;

    /** Coût estimé en USD, d'après le nombre de jetons facturés et la table de tarifs (AiPricing). */
    #[ORM\Column(name: 'cost_usd', type: Types::FLOAT)]
    private float $costUsd = 0.0;

    #[ORM\Column(length: 8)]
    private string $status = self::OK;

    #[ORM\Column(name: 'error_code', length: 32, nullable: true)]
    private ?string $errorCode = null;

    #[ORM\Column(name: 'result_value', type: Types::FLOAT, nullable: true)]
    private ?float $resultValue = null;

    #[ORM\Column(name: 'duration_ms')]
    private int $durationMs = 0;

    #[ORM\Column(name: 'message_id', length: 64, nullable: true)]
    private ?string $messageId = null;

    public function __construct(User $user, string $feature, string $model)
    {
        $this->user = $user;
        $this->feature = $feature;
        $this->model = $model;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function succeeded(int $in, int $out, float $cost, ?float $value, ?string $messageId, int $ms): static
    {
        $this->status = self::OK;
        [$this->inputTokens, $this->outputTokens, $this->costUsd, $this->resultValue, $this->messageId, $this->durationMs] = [$in, $out, $cost, $value, $messageId, $ms];

        return $this;
    }

    public function failed(string $code, int $in, int $out, float $cost, int $ms): static
    {
        $this->status = self::FAILED;
        [$this->errorCode, $this->inputTokens, $this->outputTokens, $this->costUsd, $this->durationMs] = [$code, $in, $out, $cost, $ms];

        return $this;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'date' => $this->createdAt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z'),
            'feature' => $this->feature,
            'model' => $this->model,
            'inputTokens' => $this->inputTokens,
            'outputTokens' => $this->outputTokens,
            'costUsd' => $this->costUsd,
            'status' => $this->status,
            'errorCode' => $this->errorCode,
            'resultValue' => $this->resultValue,
            'durationMs' => $this->durationMs,
        ];
    }
}
