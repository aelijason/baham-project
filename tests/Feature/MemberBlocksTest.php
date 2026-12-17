<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Discovery\MemberBlocks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class MemberBlocksTest extends TestCase
{
    use RefreshDatabase;

    public function test_blocks_are_symmetric_for_access_and_removal_is_owner_scoped(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        $blocks = app(MemberBlocks::class);
        $blocks->block($first, $second);
        $blocks->block($first, $second);
        $this->assertDatabaseCount('member_blocks', 1);
        $this->assertTrue($blocks->existsBetween($first, $second));
        $this->assertTrue($blocks->existsBetween($second, $first));
        $blocks->unblock($second, $first);
        $this->assertTrue($blocks->existsBetween($first, $second));
        $blocks->block($second, $first);
        $blocks->unblock($first, $second);
        $this->assertTrue($blocks->existsBetween($first, $second));
        $blocks->unblock($second, $first);
        $this->assertFalse($blocks->existsBetween($first, $second));
    }

    public function test_self_blocking_is_rejected(): void
    {
        $member = User::factory()->create();
        $this->expectException(InvalidArgumentException::class);
        app(MemberBlocks::class)->block($member, $member);
    }
}
