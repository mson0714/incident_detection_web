<?php

namespace Tests\Feature;

use App\Models\TrafficEvent;
use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AccountsAndRolesTest extends TestCase
{
    use RefreshDatabase;

    private const JPEG = '/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////2wBDAf//////////////////////////////////////////////////////////////////////////////////////wAARCAABAAEDASIAAhEBAxEB/8QAFQABAQAAAAAAAAAAAAAAAAAAAAf/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/9oADAMBAAIQAxAAAAF//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABBQJ//8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAwEBPwF//8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAgEBPwF//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQAGPwJ//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPyF//9oADAMBAAIAAwAAABAf/8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAwEBPxB//8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAgEBPxB//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxB//9k=';

    private function user(string $role): User
    {
        $user = User::factory()->create(['password' => 'only-a-test-password']);
        $user->forceFill(['role' => $role, 'is_active' => true])->save();

        return $user;
    }

    private function accidentEvent(): string
    {
        config(['accident.api_token' => 'secret']);
        $jpeg = UploadedFile::fake()->createWithContent('evidence.jpg', base64_decode(self::JPEG, true));

        return $this->withToken('secret')->post('/api/v1/accident/events', [
            'worker_event_id' => 'test2:1', 'camera' => 'test2', 'source_kind' => 'sample',
            'timestamp_start' => 7.5, 'timestamp_end' => 10.5, 'incident_score' => 0.956,
            'bbox' => ['x1' => 231, 'y1' => 120, 'x2' => 471, 'y2' => 360], 'evidence' => $jpeg,
        ], ['Accept' => 'application/json'])->assertCreated()->json('id');
    }

    public function test_sign_up_creates_an_active_operator_and_logs_in(): void
    {
        $this->get('/dang-ky')->assertOk()->assertSee('Đăng ký tài khoản');
        $this->post('/dang-ky', ['name' => 'Son', 'email' => 'Son@Example.com', 'password' => 'mat-khau-8', 'password_confirmation' => 'mat-khau-8'])
            ->assertRedirect('/van-hanh/canh-bao');

        $user = User::where('email', 'son@example.com')->firstOrFail();
        $this->assertSame('operator', $user->role);
        $this->assertTrue($user->canOperate());
        $this->assertFalse($user->isAdmin());
        $this->assertAuthenticatedAs($user);
        $this->get('/van-hanh/canh-bao')->assertOk()->assertSee('Người vận hành');
    }

    public function test_sign_up_rejects_a_taken_email_and_a_mismatched_password(): void
    {
        $this->user('operator')->forceFill(['email' => 'taken@example.com'])->save();
        $this->post('/dang-ky', ['name' => 'A', 'email' => 'taken@example.com', 'password' => 'mat-khau-8', 'password_confirmation' => 'mat-khau-8'])
            ->assertSessionHasErrors('email');
        $this->post('/dang-ky', ['name' => 'A', 'email' => 'new@example.com', 'password' => 'mat-khau-8', 'password_confirmation' => 'khac-nhau-8'])
            ->assertSessionHasErrors('password');
        $this->post('/dang-ky', ['name' => 'A', 'email' => 'new@example.com', 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertSessionHasErrors('password');
        $this->assertGuest();
    }

    public function test_sign_up_ignores_a_role_field(): void
    {
        $this->post('/dang-ky', ['name' => 'X', 'email' => 'x@example.com', 'password' => 'mat-khau-8', 'password_confirmation' => 'mat-khau-8', 'role' => 'admin']);
        $this->assertSame('operator', User::where('email', 'x@example.com')->value('role'));
    }

    public function test_the_seeded_admin_can_log_in_and_seeding_twice_keeps_one_account(): void
    {
        $this->seed();
        $this->seed();
        $this->assertSame(1, User::where('email', AdminUserSeeder::EMAIL)->count());
        $this->post('/dang-nhap', ['email' => AdminUserSeeder::EMAIL, 'password' => AdminUserSeeder::PASSWORD])->assertRedirect('/van-hanh/canh-bao');
        $this->assertTrue(auth()->user()->isAdmin());
    }

    public function test_an_operator_can_review_but_cannot_delete(): void
    {
        Storage::fake('local');
        $id = $this->accidentEvent();
        $operator = $this->user('operator');

        $this->actingAs($operator)->get('/van-hanh/canh-bao/'.$id)->assertOk()->assertDontSee('Xóa hồ sơ');
        $this->actingAs($operator)->delete('/van-hanh/canh-bao/'.$id)->assertForbidden();
        $this->actingAs($operator)->post('/van-hanh/canh-bao/'.$id.'/xac-minh', ['status' => 'confirmed'])->assertRedirect();
        $this->assertSame('confirmed', TrafficEvent::find($id)->status);
    }

    public function test_an_admin_deletes_the_event_its_log_and_its_evidence(): void
    {
        Storage::fake('local');
        $id = $this->accidentEvent();
        $operator = $this->user('operator');
        $this->actingAs($operator)->post('/van-hanh/canh-bao/'.$id.'/ghi-chu', ['note' => 'xem lại'])->assertRedirect();
        $admin = $this->user('admin');

        $this->actingAs($admin)->get('/van-hanh/canh-bao/'.$id)->assertOk()->assertSee('Xóa hồ sơ');
        $this->actingAs($admin)->delete('/van-hanh/canh-bao/'.$id)->assertRedirect('/van-hanh/canh-bao');

        $this->assertNull(TrafficEvent::find($id));
        $this->assertDatabaseMissing('traffic_event_actions', ['event_id' => $id]);
        Storage::disk('local')->assertMissing('accident/'.$id.'/evidence.jpg');
    }

    public function test_guests_cannot_delete(): void
    {
        Storage::fake('local');
        $id = $this->accidentEvent();
        $this->delete('/van-hanh/canh-bao/'.$id)->assertRedirect('/dang-nhap');
        $this->assertNotNull(TrafficEvent::find($id));
    }

    public function test_register_preserves_and_rejects_overlong_name_without_truncating(): void
    {
        $this->get('/dang-ky')
            ->assertOk()
            ->assertSee('data-max-length="120"', false)
            ->assertDontSee('maxlength="120"', false)
            ->assertSee('maxlength="255"', false);

        $this->postJson('/dang-ky', [
            'name' => str_repeat('N', 121),
            'email' => 'overlong-name@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertStatus(422)->assertJsonValidationErrors('name');

        $this->assertDatabaseMissing('users', ['email' => 'overlong-name@example.com']);
    }

    public function test_expired_csrf_on_logout_redirects_to_login_with_guidance(): void
    {
        $this->app->bind(
            \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
            fn ($app) => new class($app, $app->make(\Illuminate\Contracts\Encryption\Encrypter::class)) extends \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken {
                protected function runningUnitTests(): bool
                {
                    return false;
                }
            }
        );

        $response = $this->post('/dang-xuat', ['_token' => 'expired-token']);
        $response->assertRedirect('/dang-nhap');

        $this->followRedirects($response)
            ->assertOk()
            ->assertSee('Phiên làm việc đã hết hạn. Vui lòng đăng nhập lại.');
    }
}
