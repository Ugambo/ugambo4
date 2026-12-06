<?php

namespace Tests\Unit;

use App\Enums\Rank;
use App\Support\Password;
use PHPUnit\Framework\TestCase;

class RankTest extends TestCase
{
    public function test_ranks_are_ordered_top_to_bottom(): void
    {
        $this->assertTrue(Rank::ExecutiveChairman->isAbove(Rank::ExecutiveDirector));
        $this->assertTrue(Rank::ExecutiveDirector->isAbove(Rank::Director));
        $this->assertTrue(Rank::Director->isAbove(Rank::HeadOfDepartment));
        $this->assertTrue(Rank::HeadOfDepartment->isAbove(Rank::Staff));
        $this->assertFalse(Rank::Staff->isAbove(Rank::Director));
    }

    public function test_only_director_and_above_can_approve(): void
    {
        $this->assertTrue(Rank::ExecutiveChairman->canApprove());
        $this->assertTrue(Rank::ExecutiveDirector->canApprove());
        $this->assertTrue(Rank::Director->canApprove());
        $this->assertFalse(Rank::HeadOfDepartment->canApprove());
        $this->assertFalse(Rank::Staff->canApprove());
    }

    public function test_generated_passwords_meet_the_policy(): void
    {
        for ($i = 0; $i < 50; $i++) {
            $p = Password::generate();
            $this->assertSame(12, strlen($p));
            $this->assertMatchesRegularExpression('/[A-Z]/', $p);
            $this->assertMatchesRegularExpression('/[a-z]/', $p);
            $this->assertMatchesRegularExpression('/[0-9]/', $p);
        }
    }
}
