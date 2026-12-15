<?php

namespace Tests\Feature;

use App\Models\Core\Department;
use App\Models\Core\DepartmentPermission;
use App\Models\User;
use App\Notifications\GeneralNotification;
use App\Services\Notifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class NotificationMessagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_notification_messages_need_the_settings_permission(): void
    {
        $this->stream('list', [], $this->adminToken([]))->assertForbidden();
        $this->stream('list', [], $this->adminToken(['notification_messages', 'notification_messages.list']))
            ->assertOk()
            ->assertJsonPath('definitions.0.slug', 'welcome');
        $this->stream('update', ['welcome'], $this->adminToken(['notification_messages', 'notification_messages.list']), $this->payload())
            ->assertForbidden();
    }

    public function test_plain_text_defaults_are_returned_as_html_for_the_editor(): void
    {
        $mail = $this->stream('get', ['welcome'], $this->editorToken())->assertOk()->json('definition.mail');

        $this->assertStringStartsWith('<p>Hi {name},</p><p>', $mail);
    }

    public function test_saving_sanitizes_the_email_body(): void
    {
        $this->stream('update', ['welcome'], $this->editorToken(), $this->payload([
            'mail' => '<p onclick="steal()">Hi <strong>{name}</strong><script>alert(1)</script></p><a href="javascript:alert(1)">x</a><a href="https://example.com">ok</a>',
        ]))->assertOk();

        $mail = $this->stream('get', ['welcome'], $this->editorToken())->json('definition.mail');
        $this->assertStringContainsString('<strong>{name}</strong>', $mail);
        $this->assertStringContainsString('href="https://example.com"', $mail);
        $this->assertStringNotContainsString('script', $mail);
        $this->assertStringNotContainsString('onclick', $mail);
        $this->assertStringNotContainsString('javascript:', $mail);
    }

    public function test_an_empty_email_body_is_rejected(): void
    {
        $this->stream('update', ['welcome'], $this->editorToken(), $this->payload(['mail' => '<p></p>']))
            ->assertStatus(422);
    }

    public function test_sent_mail_escapes_placeholder_values_and_in_app_text_is_plain(): void
    {
        Notification::fake();
        $this->stream('update', ['welcome'], $this->editorToken(), $this->payload(['mail' => '<p>Hi <strong>{name}</strong></p>']))->assertOk();
        $user = User::factory()->create();

        Notifier::send('welcome', $user, ['name' => '<img src=x onerror=alert(1)>Ann']);

        Notification::assertSentTo($user, GeneralNotification::class, function (GeneralNotification $notification) use ($user): bool {
            $html = (string) $notification->toMail($user)->render();

            return str_contains($html, '&lt;img src=x onerror=alert(1)&gt;Ann')
                && ! str_contains($html, '<img src=x')
                && $notification->toArray($user)['message'] === 'Hi <img src=x onerror=alert(1)>Ann';
        });
    }

    /** @param array<string, mixed> $overrides */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'subject' => 'Welcome, {name}',
            'mail' => '<p>Hello {name}</p>',
            'sms' => 'Hi {name}',
            'whatsapp' => 'Hi {name}',
            'channels' => ['database', 'mail'],
            'action_label' => 'Open',
            'action_url' => '/profile',
        ], $overrides);
    }

    private function editorToken(): string
    {
        return $this->adminToken(['notification_messages', 'notification_messages.list', 'notification_messages.view', 'notification_messages.update']);
    }

    /** @param array<int, string> $settings slugs inside the `settings` module */
    private function adminToken(array $settings): string
    {
        $department = Department::query()->create(['name' => 'Department '.uniqid()]);
        if ($settings !== []) {
            DepartmentPermission::query()->create([
                'department_id' => $department->id,
                'module' => 'settings',
                'permissions' => json_encode($settings, JSON_THROW_ON_ERROR),
            ]);
        }

        return User::factory()->create(['role' => 'admin', 'department_id' => $department->id])
            ->createToken('test')->plainTextToken;
    }

    /**
     * @param  array<int, mixed>  $params
     * @param  array<string, mixed>  $data
     */
    private function stream(string $action, array $params, string $token, array $data = [])
    {
        // the auth guard caches the user between requests in one test; tokens differ here
        $this->app['auth']->forgetGuards();

        return $this->postJson('/api/streamline', [
            'stream' => 'admin/notifications',
            'action' => $action,
            'params' => $params,
            ...$data,
        ], ['Authorization' => 'Bearer '.$token]);
    }
}
