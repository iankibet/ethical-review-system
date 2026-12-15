<?php

namespace App\Streams\Admin;

use App\Models\Core\NotificationMessage;
use App\Services\NotificationDefinitions;
use App\Support\MailHtml;
use Iankibet\Shbackend\App\Repositories\ShRepository;
use Iankibet\Streamline\Attributes\Permission;
use Iankibet\Streamline\Stream;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

// Notification message templates (Settings › Core › Notification messages).
// Permissions live in the `settings` module: settings.notification_messages.*
#[Permission('settings')]
class NotificationsStream extends Stream
{
    private const CHANNELS = ['database', 'mail', 'sms', 'whatsapp'];

    /** @return array{status: string, definitions: array<int, array<string, mixed>>} */
    #[Permission('settings.notification_messages.list')]
    public function list(): array
    {
        return [
            'status' => 'success',
            'definitions' => NotificationDefinitions::all(),
        ];
    }

    /** @return array{status: string, definition: array<string, mixed>, default: array<string, mixed>|null} */
    #[Permission('settings.notification_messages.view')]
    public function get(string $slug): array
    {
        $definition = NotificationDefinitions::resolve($slug);
        abort_if($definition === null, 404, 'Notification definition not found.');

        // the editor works in HTML; plain-text defaults are upgraded on the way out
        $definition['mail'] = MailHtml::fromStored($definition['mail'] ?? '');

        return [
            'status' => 'success',
            'definition' => $definition,
            'default' => NotificationDefinitions::default($slug),
            // an override row exists (comparing to the default never matched: resolve() adds slug/placeholders)
            'is_overridden' => NotificationMessage::query()->where('slug', $slug)->exists(),
        ];
    }

    /** @return array{status: string, definition: array<string, mixed>} */
    #[Permission('settings.notification_messages.update')]
    public function update(?string $slug = null): array
    {
        $slug ??= request()->string('slug');
        abort_if(NotificationDefinitions::default($slug) === null, 404, 'Notification definition not found.');

        $data = Validator::validate(request()->all(), [
            'subject' => ['required', 'string', 'max:255'],
            'mail' => ['required', 'string'],
            'sms' => ['nullable', 'string', 'max:1000'],
            'whatsapp' => ['nullable', 'string', 'max:2000'],
            'channels' => ['required', 'array', 'min:1'],
            'channels.*' => ['string', Rule::in(self::CHANNELS)],
            'action_label' => ['nullable', 'string', 'max:120'],
            'action_url' => ['nullable', 'string', 'max:255'],
        ]);

        // rich text from the editor: keep only the allow-listed tags
        $data['mail'] = MailHtml::sanitize($data['mail']);
        abort_if(MailHtml::toPlainText($data['mail']) === '', 422, 'The email body cannot be empty.');

        NotificationDefinitions::override($slug, $data);
        ShRepository::storeLog('notification_updated', "Updated the '{$slug}' notification");

        return [
            'status' => 'success',
            'definition' => NotificationDefinitions::resolve($slug),
        ];
    }

    /** @return array{status: string, definition: array<string, mixed>} */
    #[Permission('settings.notification_messages.update')]
    public function reset(?string $slug = null): array
    {
        $slug ??= request()->string('slug');
        abort_if(NotificationDefinitions::default($slug) === null, 404, 'Notification definition not found.');

        NotificationDefinitions::reset($slug);
        ShRepository::storeLog('notification_reset', "Reset the '{$slug}' notification to its default");

        return [
            'status' => 'success',
            'definition' => NotificationDefinitions::resolve($slug),
        ];
    }
}
