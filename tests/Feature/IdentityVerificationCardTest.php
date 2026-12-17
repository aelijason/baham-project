<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class IdentityVerificationCardTest extends TestCase
{
    public function test_supported_verification_statuses_use_the_matching_card_state_and_existing_label(): void
    {
        foreach (['not-started.png', 'approved.png', 'attention.png'] as $background) {
            $this->assertFileExists(public_path('images/identity-verification/'.$background));
        }

        $cases = [
            ['pending', 'pending', 'Pending'],
            ['under_review', 'pending', 'Under review'],
            ['approved', 'approved', 'Approved'],
            ['resubmission', 'pending', 'Resubmission required'],
            ['rejected', 'rejected', 'Rejected'],
            ['revoked', 'revoked', 'Revoked'],
            ['photos_reviewed', 'legacy', 'Photos reviewed (legacy)'],
        ];

        foreach ($cases as [$status, $state, $label]) {
            $verification = (object) [
                'status' => $status,
                'method' => 'cnic',
                'reviewed_at' => $status === 'approved' ? now() : null,
            ];
            $html = Blade::render(
                '<x-identity-verification-card :verification="$verification" :verified-at="$verifiedAt" href="/member/identity-verification" />',
                ['verification' => $verification, 'verifiedAt' => $status === 'approved' ? now() : null],
            );

            $this->assertStringContainsString('member-identity-verification-card--'.$state, $html);
            $this->assertStringContainsString($label, $html);
            $this->assertStringContainsString('View verification', $html);
            $this->assertStringContainsString('href="/member/identity-verification"', $html);

            if ($status === 'approved') {
                $this->assertStringContainsString('ID Reviewed', $html);
            }
        }
    }

    public function test_missing_verification_record_keeps_the_not_started_state(): void
    {
        $html = Blade::render(
            '<x-identity-verification-card :verification="$verification" :verified-at="null" href="/member/identity-verification" />',
            ['verification' => null],
        );

        $this->assertStringContainsString('member-identity-verification-card--not-started', $html);
        $this->assertStringContainsString('Not started', $html);
    }
}
