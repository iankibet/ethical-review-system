<?php

namespace Tests\Feature;

use App\Models\Core\Department;
use App\Models\Core\DepartmentPermission;
use App\Models\Core\Log;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ActivityLogsStreamTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_log_persists_an_entry_without_a_related_model(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test')->plainTextToken;

        $this->stream('auth/user', 'logout', $token)->assertOk();

        $log = Log::query()->sole();

        $this->assertSame($user->id, $log->user_id);
        $this->assertSame('user_logout', $log->slug);
        $this->assertNull($log->model);
        $this->assertNull($log->model_id);
    }

    public function test_an_authorized_admin_can_list_activity_logs(): void
    {
        [$admin, $token] = $this->authorizedAdmin();

        Log::query()->create([
            'user_id' => $admin->id,
            'slug' => 'department_updated',
            'log' => 'Updated department Editorial',
            'ip_address' => '127.0.0.1',
        ]);

        $this->stream('admin/activity-logs', 'list', $token)
            ->assertOk()
            ->assertJsonPath('data.data.0.user', $admin->name)
            ->assertJsonPath('data.data.0.slug', 'department_updated')
            ->assertJsonPath('data.data.0.model', null)
            ->assertJsonPath('data.data.0.model_id', null);
    }

    public function test_activity_log_listing_requires_the_department_permission(): void
    {
        $department = Department::query()->create(['name' => 'Restricted Administrators']);
        $admin = User::factory()->create(['role' => 'admin', 'department_id' => $department->id]);
        $token = $admin->createToken('test')->plainTextToken;

        $this->stream('admin/activity-logs', 'list', $token)->assertForbidden();
    }

    public function test_store_log_records_the_country_from_the_cdn_header(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test')->plainTextToken;

        $this->postJson('/api/streamline', ['stream' => 'auth/user', 'action' => 'logout', 'params' => []], [
            'Authorization' => 'Bearer '.$token,
            'CF-IPCountry' => 'ke',
        ])->assertOk();

        $this->assertSame('KE', Log::query()->sole()->country_code);
    }

    public function test_store_log_ignores_unknown_country_placeholders(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test')->plainTextToken;

        $this->postJson('/api/streamline', ['stream' => 'auth/user', 'action' => 'logout', 'params' => []], [
            'Authorization' => 'Bearer '.$token,
            'CF-IPCountry' => 'XX',
        ])->assertOk();

        $this->assertNull(Log::query()->sole()->country_code);
    }

    public function test_an_authorized_admin_can_view_a_log_entry(): void
    {
        [$admin, $token] = $this->authorizedAdmin();

        $log = Log::query()->create([
            'user_id' => $admin->id,
            'slug' => 'department_updated',
            'log' => 'Updated department Editorial',
            'model' => Department::class,
            'model_id' => 7,
            'device' => 'Mac OS X - Chrome',
            'ip_address' => '41.90.64.10',
            'country_code' => 'KE',
        ]);

        $this->stream('admin/activity-logs', 'show', $token, ['params' => [$log->id]])
            ->assertOk()
            ->assertJsonPath('log.user.email', $admin->email)
            ->assertJsonPath('log.country_code', 'KE')
            ->assertJsonPath('log.is_public_ip', true)
            ->assertJsonPath('log.os', 'Mac OS X')
            ->assertJsonPath('log.browser', 'Chrome')
            ->assertJsonPath('log.model', 'Department')
            ->assertJsonPath('log.model_id', 7);
    }

    public function test_viewing_a_log_backfills_the_country_when_a_lookup_is_configured(): void
    {
        config(['services.geoip.lookup_url' => 'https://geo.test/{ip}', 'services.geoip.country_field' => 'country.iso']);
        Http::fake(['geo.test/*' => Http::response(['country' => ['iso' => 'ng']])]);
        [$admin, $token] = $this->authorizedAdmin();

        $public = Log::query()->create(['user_id' => $admin->id, 'slug' => 'user_login', 'log' => 'Logged in', 'ip_address' => '102.89.1.1']);
        $private = Log::query()->create(['user_id' => $admin->id, 'slug' => 'user_login', 'log' => 'Logged in', 'ip_address' => '192.168.1.4']);

        $this->stream('admin/activity-logs', 'show', $token, ['params' => [$public->id]])->assertJsonPath('log.country_code', 'NG');
        $this->stream('admin/activity-logs', 'show', $token, ['params' => [$private->id]])
            ->assertJsonPath('log.country_code', null)
            ->assertJsonPath('log.is_public_ip', false);

        $this->assertSame('NG', $public->fresh()->country_code);
        Http::assertSentCount(1);
    }

    public function test_viewing_a_log_hides_unknown_ip_and_device_placeholders(): void
    {
        [$admin, $token] = $this->authorizedAdmin();
        $log = Log::query()->create(['user_id' => $admin->id, 'slug' => 'admin_created', 'log' => 'Created', 'ip_address' => 'UNKNOWN', 'device' => '-']);

        $this->stream('admin/activity-logs', 'show', $token, ['params' => [$log->id]])
            ->assertJsonPath('log.ip_address', null)
            ->assertJsonPath('log.is_public_ip', false)
            ->assertJsonPath('log.device', null)
            ->assertJsonPath('log.os', null);
    }

    public function test_viewing_a_log_requires_the_list_permission(): void
    {
        $department = Department::query()->create(['name' => 'Restricted Administrators']);
        $admin = User::factory()->create(['role' => 'admin', 'department_id' => $department->id]);
        $log = Log::query()->create(['user_id' => $admin->id, 'slug' => 'user_login', 'log' => 'Logged in']);

        $this->stream('admin/activity-logs', 'show', $admin->createToken('test')->plainTextToken, ['params' => [$log->id]])
            ->assertForbidden();
    }

    /** @return array{User, string} */
    private function authorizedAdmin(): array
    {
        $department = Department::query()->create(['name' => 'Audit Administrators']);
        DepartmentPermission::query()->create([
            'department_id' => $department->id,
            'module' => 'activity_logs',
            'permissions' => json_encode(['list'], JSON_THROW_ON_ERROR),
        ]);
        $admin = User::factory()->create(['role' => 'admin', 'department_id' => $department->id]);

        return [$admin, $admin->createToken('test')->plainTextToken];
    }

    /** @param array<string, mixed> $data */
    private function stream(string $stream, string $action, string $token, array $data = [])
    {
        return $this->postJson('/api/streamline', [
            'stream' => $stream,
            'action' => $action,
            'params' => [],
            ...$data,
        ], ['Authorization' => 'Bearer '.$token]);
    }
}
