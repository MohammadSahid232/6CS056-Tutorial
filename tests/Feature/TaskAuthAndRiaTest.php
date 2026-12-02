<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class TaskAuthAndRiaTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login_from_tasks(): void
    {
        $this->get('/tasks')->assertRedirect(route('login'));
        $this->get('/tasks/create')->assertRedirect(route('login'));
    }

    public function test_user_can_register_and_login_with_remember_me_and_logout(): void
    {
        $this->post('/register', [
            'name' => 'Alice',
            'email' => 'alice@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'admin',
        ])->assertRedirect(route('tasks.index'));

        $user = User::where('email', 'alice@example.com')->firstOrFail();
        $user->refresh();
        $this->assertSame('user', $user->role);

        $this->post('/logout')->assertRedirect(route('login'));
        $this->assertGuest();

        $loginResponse = $this->post('/login', [
            'email' => 'alice@example.com',
            'password' => 'password123',
            'remember' => '1',
        ]);

        $loginResponse->assertRedirect(route('tasks.index'));
        $loginResponse->assertCookie(Auth::getRecallerName());
        $this->assertAuthenticatedAs($user);
    }

    public function test_tasks_index_renders_csrf_meta_searchbar_modal_and_tasks_script(): void
    {
        $user = User::factory()->create();
        $task = $user->tasks()->create([
            'title' => 'Check RIA UI',
            'status' => 'pending',
        ]);

        $response = $this->actingAs($user)->get(route('tasks.index'));

        $response->assertOk();
        $response->assertSee('<meta name="csrf-token"', false);
        $response->assertSee('id="search"', false);
        $response->assertSee('id="task-modal"', false);
        $response->assertSee("data-id=\"{$task->id}\"", false);
        $response->assertSee('openDeleteModal(this)', false);
        $response->assertSee('js/tasks.js', false);
    }

    public function test_delete_modal_partial_route_returns_confirmation_form_for_owner_and_forbids_other_users(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $task = $owner->tasks()->create([
            'title' => 'Modal Delete Task',
            'status' => 'pending',
        ]);

        $this->actingAs($owner)
            ->get(route('delete', $task))
            ->assertOk()
            ->assertSee('id="delete-confirmation"', false)
            ->assertSee('Modal Delete Task')
            ->assertSee('confirmDelete(this)', false);

        $this->actingAs($other)
            ->get(route('delete', $task))
            ->assertForbidden();
    }

    public function test_ajax_delete_returns_204_no_content_and_enforces_authorization(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $task = $owner->tasks()->create([
            'title' => 'Async Delete Task',
            'status' => 'pending',
        ]);

        $this->actingAs($other)
            ->withHeaders([
                'X-Requested-With' => 'XMLHttpRequest',
                'Accept' => 'application/json',
            ])
            ->delete(route('tasks.destroy', $task))
            ->assertForbidden();

        $this->assertDatabaseHas('tasks', ['id' => $task->id]);

        $this->actingAs($owner)
            ->withHeaders([
                'X-Requested-With' => 'XMLHttpRequest',
                'Accept' => 'application/json',
            ])
            ->delete(route('tasks.destroy', $task))
            ->assertNoContent();

        $this->assertDatabaseMissing('tasks', ['id' => $task->id]);
    }

    public function test_ajax_search_filters_tasks_for_user_and_admin(): void
    {
        $alice = User::factory()->create(['name' => 'Alice']);
        $bob = User::factory()->create(['name' => 'Bob']);
        $admin = User::factory()->create(['name' => 'Admin']);
        $admin->forceFill(['role' => 'admin'])->save();

        $alice->tasks()->create(['title' => 'Buy laptop', 'status' => 'pending']);
        $alice->tasks()->create(['title' => 'Read book', 'status' => 'completed']);
        $bob->tasks()->create(['title' => 'Fix laptop screen', 'status' => 'in_progress']);

        $userSearch = $this->actingAs($alice)
            ->withHeaders([
                'X-Requested-With' => 'XMLHttpRequest',
                'Accept' => 'application/json',
            ])
            ->get('/tasks?search=laptop');

        $userSearch->assertOk()
            ->assertJsonCount(1)
            ->assertJsonFragment(['title' => 'Buy laptop'])
            ->assertJsonMissing(['title' => 'Fix laptop screen'])
            ->assertJsonMissing(['title' => 'Read book']);

        $adminSearch = $this->actingAs($admin)
            ->withHeaders([
                'X-Requested-With' => 'XMLHttpRequest',
                'Accept' => 'application/json',
            ])
            ->get('/tasks?search=laptop');

        $adminSearch->assertOk()
            ->assertJsonCount(2)
            ->assertJsonFragment(['title' => 'Buy laptop'])
            ->assertJsonFragment(['title' => 'Fix laptop screen']);
    }

    public function test_non_ajax_unauthorized_access_redirects_with_error_message(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $task = $owner->tasks()->create([
            'title' => 'Protected Task',
            'status' => 'pending',
        ]);

        $this->actingAs($other)
            ->get(route('tasks.edit', $task))
            ->assertRedirect(route('tasks.index'))
            ->assertSessionHas('error', 'You are not authorized to edit this task.');
    }
}
