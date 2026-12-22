<?php

namespace App\Modules\Discovery;

use App\Models\User;
use App\Modules\Profiles\Models\MemberProfileDetails;
use App\Modules\Profiles\Models\Profile;
use App\Modules\Profiles\ProfileFields;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Internal projection. It is not an authorization decision or a public response. */
final class ProfileSearchIndex
{
    /** A projection must match current source values before it can influence results. */
    public function isCurrent(User $member, object $row): bool
    {
        if ((int) $row->user_id !== (int) $member->id || ! app(ProfileDiscoveryEligibility::class)->eligible($member)) {
            return false;
        }
        $profile = Profile::query()->where('user_id', $member->id)->first();
        if (! $profile) {
            return false;
        }
        $details = MemberProfileDetails::query()->where('user_id', $member->id)->first();

        return $this->matchesSources($member, $row, $profile, $details);
    }

    /** Compare against loaded source data only after independently checking eligibility. */
    public function matchesSources(User $member, object $row, Profile $profile, ?MemberProfileDetails $details): bool
    {
        if ((int) $row->user_id !== (int) $member->id || (int) $profile->user_id !== (int) $member->id || ($details && (int) $details->user_id !== (int) $member->id)) {
            return false;
        }
        $data = $details?->data ?? [];
        $today = CarbonImmutable::today('Asia/Karachi');
        $height = data_get($data, 'basic.height');
        $religion = filled(data_get($data, 'culture.consented_at')) && in_array(data_get($data, 'privacy.disclose_religion'), [true, 1, '1'], true) ? $this->canonicalOption('culture', 'religion', data_get($data, 'culture.religion')) : null;
        $ethnicity = $this->searchableEthnicity($data);
        $indexedEthnicity = $row->ethnicity ? json_decode($row->ethnicity, true) : null;
        if ($ethnicity !== $indexedEthnicity) {
            return false;
        }
        $expected = [
            'age' => (int) CarbonImmutable::parse($member->birth_date)->diffInYears($today),
            'age_as_of' => $today->toDateString(),
            'gender' => $profile->gender,
            'height' => is_numeric($height) && (int) $height >= 48 && (int) $height <= 84 ? (int) $height : null,
            'marital_status' => $profile->marital_status,
            'country' => $profile->country,
            'city' => $this->safeCity($profile),
            'education' => $profile->education,
            'profession' => $this->canonicalOption('career', 'occupation', $profile->occupation),
            'employment_status' => data_get($data, 'career.employment_status'),
            'religion' => $religion,
            'sect' => $religion === 'Islam' ? $this->canonicalOption('culture', 'sect', data_get($data, 'culture.sect')) : null,
        ];
        foreach ($expected as $field => $value) {
            $actual = $row->{$field} ?? null;
            if (($value === null) !== ($actual === null) || ($value !== null && (string) $value !== (string) $actual)) {
                return false;
            }
        }

        return true;
    }

    /** Refresh existing members without granting consent or publishing profiles. */
    public function rebuild(): int
    {
        $count = 0;
        foreach (User::query()->lazyById(100) as $member) {
            $this->refresh($member);
            $count++;
        }

        return $count;
    }

    /** Reconcile rows left stale when the daily scheduler did not run. */
    public function refreshStale(?array $memberIds = null): void
    {
        $today = CarbonImmutable::today('Asia/Karachi')->toDateString();
        $stale = DB::table('profile_search_index')->where('age_as_of', '<>', $today);
        if ($memberIds !== null) {
            $stale->whereIn('user_id', $memberIds);
        }
        $stale->orderBy('user_id')->chunkById(100, function ($rows): void {
            foreach (User::query()->whereIn('id', $rows->pluck('user_id'))->get() as $member) {
                $this->refresh($member);
            }
        }, 'user_id');
    }

    public function refresh(User $member): void
    {
        $memberId = $member->getKey();
        DB::transaction(function () use ($memberId): void {
            $member = User::query()->whereKey($memberId)->lockForUpdate()->first();
            if (! $member || ! app(ProfileDiscoveryEligibility::class)->eligible($member)) {
                DB::table('profile_search_index')->where('user_id', $memberId)->delete();

                return;
            }

            $profile = Profile::query()->where('user_id', $member->id)->firstOrFail();
            $details = MemberProfileDetails::query()->where('user_id', $member->id)->first();
            $data = $details?->data ?? [];
            $today = CarbonImmutable::today('Asia/Karachi');
            $age = (int) CarbonImmutable::parse($member->birth_date)->diffInYears($today);
            $height = data_get($data, 'basic.height');
            $religion = filled(data_get($data, 'culture.consented_at')) && in_array(data_get($data, 'privacy.disclose_religion'), [true, 1, '1'], true) ? $this->canonicalOption('culture', 'religion', data_get($data, 'culture.religion')) : null;
            $ethnicity = $this->searchableEthnicity($data);

            DB::table('profile_search_index')->updateOrInsert(['user_id' => $member->id], [
                'age' => $age,
                'age_as_of' => $today->toDateString(),
                'gender' => $profile->gender,
                'height' => is_numeric($height) && (int) $height >= 48 && (int) $height <= 84 ? (int) $height : null,
                'marital_status' => $profile->marital_status,
                'country' => $profile->country,
                'city' => $this->safeCity($profile),
                'education' => $profile->education,
                'profession' => $this->canonicalOption('career', 'occupation', $profile->occupation),
                'employment_status' => data_get($data, 'career.employment_status'),
                'religion' => $religion,
                'sect' => $religion === 'Islam' ? $this->canonicalOption('culture', 'sect', data_get($data, 'culture.sect')) : null,
                'ethnicity' => $ethnicity === null ? null : json_encode($ethnicity, JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }

    private function searchableEthnicity(array $data): ?array
    {
        if (! filled(data_get($data, 'culture.consented_at')) || ! filled(data_get($data, 'culture.ethnicity_search_consented_at'))) {
            return null;
        }
        $values = data_get($data, 'culture.ethnicity');
        $values = is_array($values) ? $values : (is_string($values) ? [$values] : []);
        $values = array_values(array_unique(array_filter($values, fn ($value) => $this->canonicalOption('culture', 'ethnicity', $value) !== null)));

        return $values ?: null;
    }

    private function canonicalOption(string $section, string $field, mixed $value): ?string
    {
        static $options = [];
        $key = $section.'.'.$field;
        $options[$key] ??= ProfileFields::fields($section)[$field]['options'] ?? [];

        return is_string($value) && array_key_exists($value, $options[$key]) ? $value : null;
    }

    /** Custom city text may contain contact details; disclose only canonical city names. */
    private function safeCity(Profile $profile): ?string
    {
        static $cities = [];
        $country = $profile->country;
        $city = $profile->city;
        if (! is_string($country) || ! is_string($city) || ! preg_match('/^[A-Z]{2}$/D', $country)) {
            return null;
        }
        $cities[$country] ??= ProfileFields::cities($country);

        return array_key_exists($city, $cities[$country]) ? $city : null;
    }
}
