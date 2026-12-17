<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class ReviewBadgeRenderingTest extends TestCase
{
    public function test_badge_uses_current_review_and_translated_description(): void
    {
        $record = (object) ['status' => 'approved', 'method' => 'face', 'reviewed_at' => now()];
        $render = fn () => Blade::render('<x-review-badge :verification="$record" :verified-at="$verifiedAt" />', ['record' => $record, 'verifiedAt' => now()]);
        app()->setLocale('en');
        $this->assertStringContainsString('Photo Reviewed', $render());
        $this->assertStringContainsString('Face photos manually reviewed by the Baham team.', $render());
        app()->setLocale('ur');
        $this->assertStringContainsString(__('review_badge.photo'), $render());
        $record->status = 'revoked';
        $this->assertStringNotContainsString(__('review_badge.photo'), $render());
    }
}
