<?php

namespace Tests\Unit;

use App\Modules\Verification\ReviewBadge;
use PHPUnit\Framework\TestCase;

class ReviewBadgeTest extends TestCase
{
    public function test_only_current_approved_known_review_methods_are_displayed(): void
    {
        $record = (object) ['status' => 'approved', 'method' => 'cnic', 'reviewed_at' => '2026-12-11'];
        $this->assertSame('id', ReviewBadge::key($record, '2026-12-11'));
        $record->method = 'face';
        $this->assertSame('photo', ReviewBadge::key($record, '2026-12-11'));
        foreach (['revoked', 'rejected', 'pending', 'photos_reviewed'] as $status) {
            $record->status = $status;
            $this->assertNull(ReviewBadge::key($record, '2026-12-11'));
        }
        $record->status = 'approved';
        $this->assertNull(ReviewBadge::key($record, null));
        $record->reviewed_at = null;
        $this->assertNull(ReviewBadge::key($record, '2026-12-11'));
        $record->reviewed_at = '2026-12-11';
        $record->method = 'unknown';
        $this->assertNull(ReviewBadge::key($record, '2026-12-11'));
    }
}
