<?php

namespace App\Tests\Api;

use App\Account\AccountContext;
use App\Entity\AccountMember;
use App\Entity\User;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

final class AccountTest extends ApiTestCase
{
    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get('doctrine.orm.entity_manager');
    }

    private function user(string $email, bool $premium = true): User
    {
        $em = $this->em();
        $user = $em->getRepository(User::class)->findOneBy(['email' => $email]);
        if (null === $user) {
            $user = new User('sub-'.$email, $email);
            if ($premium) {
                $user->setPlan(User::PLAN_PREMIUM, null);
            }
            $em->persist($user);
            $em->flush();
        }

        return $user;
    }

    private function member(User $owner, string $email, string $status = AccountMember::ACTIVE, ?User $member = null): AccountMember
    {
        $m = new AccountMember($owner, $email, new \DateTimeImmutable('+7 days'));
        if (null !== $member) {
            $m->setMember($member);
        }
        $m->setStatus($status);
        $this->em()->persist($m);
        $this->em()->flush();

        return $m;
    }

    public function testOnlyOneOpenMemberPerOwner(): void
    {
        $owner = $this->user('alice@example.com');
        $this->member($owner, 'op1@example.com', AccountMember::PENDING);

        $this->expectException(UniqueConstraintViolationException::class);
        $this->member($owner, 'op2@example.com', AccountMember::PENDING);
    }

    public function testRevokedMemberFreesTheSlot(): void
    {
        $owner = $this->user('alice@example.com');
        $first = $this->member($owner, 'op1@example.com', AccountMember::ACTIVE);
        $first->setStatus(AccountMember::REVOKED);
        $this->em()->flush();

        $this->member($owner, 'op2@example.com', AccountMember::PENDING);
        $this->addToAssertionCount(1);
    }

    public function testUserIsOperatorOfASingleAccount(): void
    {
        $op = $this->user('op@example.com', false);
        $this->member($this->user('alice@example.com'), 'op@example.com', AccountMember::ACTIVE, $op);

        $this->expectException(UniqueConstraintViolationException::class);
        $this->member($this->user('bob@example.com'), 'op@example.com', AccountMember::ACTIVE, $op);
    }

    // --- AccountContext ---

    private function ctx(): AccountContext
    {
        $ctx = static::getContainer()->get(AccountContext::class);
        $ctx->reset();

        return $ctx;
    }

    public function testOwnerForActiveOperatorOfPremiumOwner(): void
    {
        $owner = $this->user('alice@example.com');
        $op = $this->user('op@example.com', false);
        $this->member($owner, 'op@example.com', AccountMember::ACTIVE, $op);

        $ctx = $this->ctx();
        $this->assertSame($owner->getId(), $ctx->ownerFor($op)->getId());
        $this->assertTrue($ctx->isOperator($op));
        $this->assertSame($owner->getId(), $ctx->membershipFor($op)?->getOwner()->getId());
    }

    public function testOwnerForReturnsSelfWithoutMembership(): void
    {
        $owner = $this->user('alice@example.com');
        $ctx = $this->ctx();
        $this->assertSame($owner, $ctx->ownerFor($owner));
        $this->assertFalse($ctx->isOperator($owner));
        $this->assertNull($ctx->membershipFor($owner));
    }

    public function testOwnerForReturnsSelfWhenPendingOrRevoked(): void
    {
        $owner = $this->user('alice@example.com');
        $pending = $this->user('p@example.com', false);
        $this->member($owner, 'p@example.com', AccountMember::PENDING, $pending);
        $ctx = $this->ctx();
        $this->assertSame($pending, $ctx->ownerFor($pending));
        $this->assertFalse($ctx->isOperator($pending));

        $revoked = $this->user('r@example.com', false);
        $m = $this->member($this->user('bob@example.com'), 'r@example.com', AccountMember::ACTIVE, $revoked);
        $m->setStatus(AccountMember::REVOKED);
        $this->em()->flush();
        $ctx = $this->ctx();
        $this->assertSame($revoked, $ctx->ownerFor($revoked));
        $this->assertNull($ctx->membershipFor($revoked));
    }

    public function testOwnerForReturnsSelfWhenOwnerNoLongerPremium(): void
    {
        $owner = $this->user('alice@example.com');
        $op = $this->user('op@example.com', false);
        $this->member($owner, 'op@example.com', AccountMember::ACTIVE, $op);
        $owner->setPlan(User::PLAN_FREE, null);
        $this->em()->flush();

        $ctx = $this->ctx();
        $this->assertSame($op, $ctx->ownerFor($op));
        $this->assertFalse($ctx->isOperator($op), 'accès coupé : plus restreint comme opérateur');
        $this->assertNotNull($ctx->membershipFor($op), "l'appartenance subsiste, suspendue");
    }
}
