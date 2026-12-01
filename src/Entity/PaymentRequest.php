<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Demande d'activation du plan premium, payée hors ligne (Mobile Money) puis validée à la main. */
#[ORM\Entity]
#[ORM\Table(name: 'payment_request', options: ['charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci'])]
#[ORM\Index(name: 'idx_payment_status', columns: ['status', 'created_at'])]
class PaymentRequest
{
    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';

    public const METHODS = ['mvola', 'orange_money', 'airtel_money', 'autre'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column]
    private int $months;

    #[ORM\Column(name: 'amount_ar')]
    private int $amountAr;

    #[ORM\Column(length: 20)]
    private string $method;

    /** Référence de la transaction Mobile Money, saisie par le client. */
    #[ORM\Column(length: 64)]
    private string $reference;

    #[ORM\Column(length: 10, options: ['default' => 'pending'])]
    private string $status = self::PENDING;

    #[ORM\Column(name: 'created_at', type: 'utc_datetime_ms')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'decided_at', type: 'utc_datetime_ms', nullable: true)]
    private ?\DateTimeImmutable $decidedAt = null;

    #[ORM\Column(name: 'decided_by', length: 255, nullable: true)]
    private ?string $decidedBy = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $note = null;

    public function __construct(User $user, int $months, int $amountAr, string $method, string $reference)
    {
        $this->user = $user;
        $this->months = $months;
        $this->amountAr = $amountAr;
        $this->method = $method;
        $this->reference = $reference;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getUser(): User { return $this->user; }
    public function getMonths(): int { return $this->months; }
    public function getAmountAr(): int { return $this->amountAr; }
    public function getMethod(): string { return $this->method; }
    public function getReference(): string { return $this->reference; }
    public function getStatus(): string { return $this->status; }
    public function isPending(): bool { return self::PENDING === $this->status; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getDecidedAt(): ?\DateTimeImmutable { return $this->decidedAt; }
    public function getNote(): ?string { return $this->note; }

    public function decide(bool $approved, string $by, ?string $note): static
    {
        $this->status = $approved ? self::APPROVED : self::REJECTED;
        $this->decidedAt = new \DateTimeImmutable();
        $this->decidedBy = $by;
        $this->note = $note;

        return $this;
    }

    /** @return array<string, mixed> */
    public function toArray(bool $withUser = false): array
    {
        $out = [
            'id' => $this->id,
            'months' => $this->months,
            'amountAr' => $this->amountAr,
            'method' => $this->method,
            'reference' => $this->reference,
            'status' => $this->status,
            'createdAt' => $this->createdAt->format(\DATE_ATOM),
            'decidedAt' => $this->decidedAt?->format(\DATE_ATOM),
            'note' => $this->note,
        ];
        if ($withUser) {
            $out['user'] = ['id' => $this->user->getId(), 'email' => $this->user->getEmail()];
            $out['decidedBy'] = $this->decidedBy;
        }

        return $out;
    }
}
