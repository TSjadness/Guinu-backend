<?php

namespace Tests\Feature\Account;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsCustomer(string $password = 'OldPass@1'): array
    {
        $user = User::factory()->create(['password' => bcrypt($password)]);
        Customer::factory()->create(['user_id' => $user->id]);
        $token = $user->createToken('api')->plainTextToken;

        return [$user, $token];
    }

    public function test_changes_password(): void
    {
        Notification::fake();
        [$user, $token] = $this->actingAsCustomer();

        $this->withToken($token)->putJson('/api/v1/account/password', [
            'currentPassword' => 'OldPass@1',
            'newPassword' => 'NewPass@2',
            'newPassword_confirmation' => 'NewPass@2',
        ])->assertNoContent();
    }

    public function test_rejects_wrong_current_password(): void
    {
        [, $token] = $this->actingAsCustomer();

        $this->withToken($token)->putJson('/api/v1/account/password', [
            'currentPassword' => 'WrongPass@1',
            'newPassword' => 'NewPass@2',
            'newPassword_confirmation' => 'NewPass@2',
        ])->assertStatus(422);
    }

    public function test_new_password_must_differ_from_current(): void
    {
        [, $token] = $this->actingAsCustomer();

        $this->withToken($token)->putJson('/api/v1/account/password', [
            'currentPassword' => 'OldPass@1',
            'newPassword' => 'OldPass@1',
            'newPassword_confirmation' => 'OldPass@1',
        ])->assertStatus(422);
    }

    public function test_revokes_other_tokens_after_change(): void
    {
        Notification::fake();
        [$user, $token] = $this->actingAsCustomer();
        $otherTokenModel = $user->createToken('other');

        $this->withToken($token)->putJson('/api/v1/account/password', [
            'currentPassword' => 'OldPass@1',
            'newPassword' => 'NewPass@2',
            'newPassword_confirmation' => 'NewPass@2',
        ])->assertNoContent();

        // Other token must be gone from the DB
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $otherTokenModel->accessToken->id]);

        // Current session's token still exists
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }
}
