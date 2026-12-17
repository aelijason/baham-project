<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Discovery\MemberSavedSearch;
use App\Modules\Identity\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class SyntheticSavedSearchTest extends TestCase
{
    use RefreshDatabase;

    private function member(string $email): User
    {
        return User::factory()->create(['email' => $email, 'birth_date' => '1990-01-01', 'adult_declared_at' => now()]);
    }

    public function test_owner_can_save_rename_apply_and_delete_encrypted_search(): void
    {
        $owner = $this->member('owner@example.test');
        $this->actingAs($owner)->post(route('discovery.saved-searches.store'), ['name' => 'Private search', 'filters' => ['gender' => 'female', 'country' => 'PK']])->assertRedirect(route('discovery.saved-searches'));
        $saved = MemberSavedSearch::query()->sole();
        $this->assertSame('Private search', $saved->name);
        $raw = DB::table('member_saved_searches')->where('id', $saved->id)->first();
        $this->assertStringNotContainsString('Private search', $raw->name);
        $this->assertStringNotContainsString('female', $raw->filters);
        $this->get(route('discovery.saved-searches'))->assertOk()->assertSee('Private search')->assertSee(__('search_profiles.female'))->assertSee('Pakistan')->assertSee(route('discovery.search', ['gender' => 'female', 'country' => 'PK', 'edit_saved' => $saved->id]))->assertHeader('Cache-Control', 'no-store, private');
        $this->put(route('discovery.saved-searches.update', $saved->id), ['name' => 'Updated'])->assertRedirect();
        $this->assertSame('Updated', $saved->fresh()->name);
        $this->assertSame('female', $saved->fresh()->filters['gender']);
        $this->get(route('discovery.search', ['edit_saved' => $saved->id, 'gender' => 'female']))->assertOk()->assertSee('Update saved search')->assertSee(__('search_profiles.save_search_help'))->assertSee('data-enhance-dialog', false)->assertSee('data-search-drawer', false);
        $this->put(route('discovery.saved-searches.update', $saved->id), ['name' => 'Updated', 'filters' => ['gender' => 'male']])->assertRedirect();
        $this->assertSame('male', $saved->fresh()->filters['gender']);
        $this->delete(route('discovery.saved-searches.destroy', $saved->id))->assertRedirect();
        $this->assertDatabaseMissing('member_saved_searches', ['id' => $saved->id]);
    }

    public function test_other_accounts_cannot_access_or_modify_saved_searches(): void
    {
        $owner = $this->member('owner@example.test');
        $other = $this->member('other@example.test');
        $this->actingAs($owner)->post(route('discovery.saved-searches.store'), ['name' => 'Owner only'])->assertRedirect();
        $id = MemberSavedSearch::query()->sole()->id;
        $this->actingAs($other)->get(route('discovery.saved-searches'))->assertDontSee('Owner only');
        $this->get(route('discovery.search', ['edit_saved' => $id]))->assertNotFound();
        $this->put(route('discovery.saved-searches.update', $id), ['name' => 'Changed'])->assertNotFound();
        $this->delete(route('discovery.saved-searches.destroy', $id))->assertNotFound();
        $this->assertSame('Owner only', MemberSavedSearch::query()->findOrFail($id)->name);
        $this->actingAs($this->member('real@example.com'))->post(route('discovery.saved-searches.store'), ['name' => 'Own search'])->assertRedirect();
        $agent = User::factory()->create(['role' => Role::Agent, 'email' => 'agent@example.test']);
        $this->actingAs($agent)->post(route('discovery.saved-searches.store'), ['name' => 'No'])->assertForbidden();
        $this->actingAs($owner)->post(route('discovery.saved-searches.store'), ['name' => 'Bad', 'filters' => ['gender' => ['female']]])->assertSessionHasErrors('gender');
    }

    public function test_multi_value_filters_are_validated_saved_encrypted_and_rendered(): void
    {
        $owner = $this->member('owner@example.test');
        $filters = ['country_values' => ['PK', 'US'], 'education_values' => ["Bachelor's", "Master's"]];
        $this->actingAs($owner)->post(route('discovery.saved-searches.store'), ['name' => 'Multiple choices', 'filters' => $filters])->assertRedirect();
        $saved = MemberSavedSearch::query()->sole();
        $this->assertSame($filters, $saved->filters);
        $this->assertStringNotContainsString("Bachelor's", DB::table('member_saved_searches')->value('filters'));
        $this->get(route('discovery.search', $filters))->assertOk()->assertSee('name="country_values[]"', false)->assertSee('name="filters[education_values][]"', false);
        $this->post(route('discovery.saved-searches.store'), ['name' => 'Invalid', 'filters' => ['country_values' => ['invalid']]])->assertSessionHasErrors('country_values.0');
    }

    public function test_write_routes_keep_role_preview_verification_and_rate_limits(): void
    {
        foreach (['discovery.saved-searches.store', 'discovery.saved-searches.update', 'discovery.saved-searches.destroy', 'discovery.search.block', 'discovery.search.unblock', 'discovery.search.save', 'discovery.search.unsave', 'discovery.interests.store', 'discovery.interests.update', 'discovery.photo-requests.store', 'discovery.photo-requests.update'] as $name) {
            $middleware = Route::getRoutes()->getByName($name)->gatherMiddleware();
            foreach (['web', 'identity.account', 'role:member', 'verified', 'throttle:20,1'] as $required) {
                $this->assertContains($required, $middleware);
            }
        }
    }
}
