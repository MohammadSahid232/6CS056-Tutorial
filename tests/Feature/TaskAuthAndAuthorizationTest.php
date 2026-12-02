<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class TaskAuthAndAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login_from_tasks(): void
    {
        $this->get('/tasks')->assertRedirect(route('login'));
        $this->get('/tasks/create')->assertRedirect(route('login'));
    }

    public function test_user_can_register_with_default_role_and_cannot_mass_assign_admin(): void
    {
        $response = $this->post('/register', [
            'name' => 'Alice',
            'email' => 'alice@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'admin',
        ]);

        $response->assertRedirect(route('tasks.index'));
        $this->assertAuthenticated();

        $user = User::where('email', 'alice@example.com')->firstOrFail();
        $user->refresh();
        $this->assertSame('user', $user->role);
        $this->assertFalse($user->isAdmin());
    }

    public function test_user_can_login_with_remember_me_and_logout(): void
    {
        $user = User::factory()->create([
            'password' => 'secret123',
        ]);

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'secret123',
            'remember' => '1',
        ]);

        $response->assertRedirect(route('tasks.index'));
        $this->assertAuthenticatedAs($user);
        $response->assertCookie(Auth::getRecallerName());

        $this->post('/logout')
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_invalid_login_shows_generic_error_message(): void
    {
        $user = User::factory()->create([
            'password' => 'secret123',
        ]);

        $response = $this->from('/login')->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $response->assertRedirect('/login');
        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_authenticated_user_only_sees_their_own_tasks(): void
    {
        $alice = User::factory()->create();
        $bob = User::factory()->create();

        $aliceTask = $alice->tasks()->create([
            'title' => 'Alice Task',
            'status' => 'pending',
        ]);

        $bobTask = $bob->tasks()->create([
            'title' => 'Bob Task',
            'status' => 'pending',
        ]);

        $response = $this->actingAs($alice)->get('/tasks');

        $response->assertOk();
        $response->assertSee('Alice Task');
        $response->assertDontSee('Bob Task');
        $this->assertDatabaseHas('tasks', ['id' => $aliceTask->id, 'user_id' => $alice->id]);
        $this->assertDatabaseHas('tasks', ['id' => $bobTask->id, 'user_id' => $bob->id]);
    }

    public function test_user_can_create_task_assigned_to_themselves(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/tasks', [
            'title' => 'My New Task',
            'description' => 'Task details',
            'status' => 'in_progress',
            'due_date' => '2026-12-31',
        ]);

        $response->assertRedirect(route('tasks.index'));
        $this->assertDatabaseHas('tasks', [
            'title' => 'My New Task',
            'user_id' => $user->id,
        ]);
    }

    public function test_unauthorized_user_is_redirected_with_error_message_when_accessing_other_users_task(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        $task = $owner->tasks()->create([
            'title' => 'Private Task',
            'status' => 'pending',
        ]);

        $this->actingAs($otherUser)
            ->get(route('tasks.show', $task))
            ->assertRedirect(route('tasks.index'))
            ->assertSessionHas('error', 'You are not authorized to view this task.');

        $this->actingAs($otherUser)
            ->get(route('tasks.edit', $task))
            ->assertRedirect(route('tasks.index'))
            ->assertSessionHas('error', 'You are not authorized to edit this task.');

        $this->actingAs($otherUser)
            ->put(route('tasks.update', $task), [
                'title' => 'Hacked Title',
                'status' => 'completed',
            ])
            ->assertRedirect(route('tasks.index'))
            ->assertSessionHas('error', 'You are not authorized to update this task.');

        $this->actingAs($otherUser)
            ->delete(route('tasks.destroy', $task))
            ->assertRedirect(route('tasks.index'))
            ->assertSessionHas('error', 'You are not authorized to delete this task.');

        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'title' => 'Private Task',
        ]);
    }

    public function test_admin_can_view_and_manage_all_tasks(): void
    {
        $owner = User::factory()->create(['name' => 'Owner User']);
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();

        $task = $owner->tasks()->create([
            'title' => 'User Task for Admin',
            'status' => 'pending',
        ]);

        $this->actingAs($admin)
            ->get(route('tasks.index'))
            ->assertOk()
            ->assertSee('User Task for Admin')
            ->assertSee('Owner User');

        $this->actingAs($admin)
            ->get(route('tasks.show', $task))
            ->assertOk()
            ->assertSee('User Task for Admin');

        $this->actingAs($admin)
            ->get(route('tasks.edit', $task))
            ->assertOk();

        $this->actingAs($admin)
            ->put(route('tasks.update', $task), [
                'title' => 'Updated by Admin',
                'status' => 'completed',
            ])
            ->assertRedirect(route('tasks.index'));

        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'title' => 'Updated by Admin',
            'status' => 'completed',
        ]);

        $this->actingAs($admin)
            ->delete(route('tasks.destroy', $task))
            ->assertRedirect(route('tasks.index'));

        $this->assertDatabaseMissing('tasks', ['id' => $task->id]);
    }
}
