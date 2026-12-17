<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RoleSkeletonTest extends TestCase
{
    use RefreshDatabase;

    public static function rolePairs(): array
    {
        $pairs = [];
        foreach (Role::cases() as $actor) {
            foreach (Role::cases() as $workspace) {
                $pairs[$actor->value.' visits '.$workspace->value] = [$actor, $workspace];
            }
        }

        return $pairs;
    }

    #[DataProvider('rolePairs')]
    public function test_workspace_access_and_navigation_require_the_exact_role(Role $actor, Role $workspace): void
    {
        $user = User::factory()->create(['role' => $actor]);
        $response = $this->actingAs($user)->get('/'.$workspace->value);

        if ($actor !== $workspace) {
            $response->assertForbidden();

            return;
        }

        $response->assertOk()->assertSee($actor === Role::Agent ? 'Agent dashboard' : $actor->label().' workspace');
        foreach (Role::cases() as $otherRole) {
            if ($otherRole !== $actor) {
                $response->assertDontSee('href="'.route($otherRole->value.'.home').'"', false);
            }
        }
    }

    public function test_guests_cannot_open_any_workspace(): void
    {
        foreach (Role::cases() as $role) {
            $this->get('/'.$role->value)->assertForbidden();
        }

        $this->get('/')->assertOk()->assertDontSee('workspace');
    }

    public function test_accounts_default_to_member_and_mass_assignment_cannot_promote_them(): void
    {
        $user = User::factory()->create()->refresh();
        $this->assertSame(Role::Member, $user->role);

        $user->fill(['role' => 'admin', 'name' => 'Synthetic updated member']);
        $user->save();
        $this->assertSame(Role::Member, $user->refresh()->role);
        $this->actingAs($user)->get('/admin?role=admin')->assertForbidden();
    }

    public function test_invalid_role_values_are_rejected_by_the_database(): void
    {
        $user = User::factory()->create();
        $this->expectException(QueryException::class);

        DB::table('users')->where('id', $user->id)->update(['role' => 'owner']);
    }

    public function test_unknown_route_role_fails_closed(): void
    {
        Route::get('/_test-invalid-role', fn () => 'not reachable')->middleware('role:owner');

        $this->actingAs(User::factory()->create())->get('/_test-invalid-role')->assertForbidden();
    }

    public function test_shared_layout_escapes_status_messages(): void
    {
        $this->withSession(['status' => '<script>alert("synthetic")</script>'])
            ->get('/')
            ->assertOk()
            ->assertSee('Skip to content')
            ->assertSee('role="status"', false)
            ->assertSee('&lt;script&gt;', false)
            ->assertDontSee('<script>alert(', false);
    }
}
