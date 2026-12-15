<?php

/*
|--------------------------------------------------------------------------
| Notification Definitions
|--------------------------------------------------------------------------
|
| Default notification definitions, keyed by slug. These are the shipped
| defaults. Admins may override any of them from the dashboard; an override
| is stored as a row in the `notification_messages` table and takes
| precedence over the matching definition here (see App\Services\
| NotificationDefinitions). Deleting the override ("reset") falls back to
| the default defined below.
|
| Each definition supports {placeholder} tokens in every text field. When
| sending, pass a key => value array to App\Services\Notifier::send() and
| every {key} occurrence is replaced.
|
| Channels:
|   - database : in-app notification shown in the dashboard dropdown
|   - mail     : email
|   - sms      : text message (channel is wired but currently a no-op)
|   - whatsapp : WhatsApp message (channel is wired but currently a no-op)
|
*/

$app = env('APP_NAME', 'Laravel');

return [
    'welcome' => [
        'subject' => "Welcome to {$app}, {name}",
        'mail' => "Hi {name},\n\nYour account is ready. We're glad to have you on board.\n\nIf you have any questions, just reply to this email.",
        'sms' => "Hi {name}, welcome to {$app}.",
        'whatsapp' => "Hi {name}, welcome to {$app}.",
        'channels' => ['database', 'mail'],
        'action_label' => 'Go to dashboard',
        'action_url' => '/profile',
        'placeholders' => ['name'],
    ],

    'password_reset' => [
        'subject' => 'Your password was changed',
        'mail' => "Hi {name},\n\nYour account password was just changed. If this wasn't you, please contact an administrator immediately.",
        'sms' => "Hi {name}, your {$app} password was just changed.",
        'whatsapp' => "Hi {name}, your {$app} password was just changed.",
        'channels' => ['database', 'mail'],
        'action_label' => 'Review your account',
        'action_url' => '/profile',
        'placeholders' => ['name'],
    ],

    'admin_added' => [
        'subject' => 'You have been added as an administrator',
        'mail' => "Hi {name},\n\nYou have been granted administrator access to {$app} for the {department} department by {added_by}.",
        'sms' => "Hi {name}, you are now an administrator on {$app}.",
        'whatsapp' => "Hi {name}, you are now an administrator on {$app}.",
        'channels' => ['database', 'mail'],
        'action_label' => 'Open dashboard',
        'action_url' => '/',
        'placeholders' => ['name', 'department', 'added_by'],
    ],

    'ethics_reviewer_invitation' => [
        'subject' => 'Invitation to review for Busara ISERC',
        'mail' => 'You have been invited to review for Busara ISERC. Open your invitation to set up reviewer access. The link expires in seven days.',
        'channels' => ['mail'],
        'action_label' => 'Accept reviewer invitation',
        'action_url' => '/reviewer-invitation/setup#code={code}',
        'placeholders' => ['code'],
    ],

    'ethics_reviewer_assigned' => [
        'subject' => 'A Busara ethics review has been assigned to you',
        'mail' => 'Open your review workspace to see the assignment and declare any conflict of interest.',
        'channels' => ['database', 'mail'],
        'action_label' => 'Open review assignment',
        'action_url' => '{url}',
        'placeholders' => ['url'],
    ],

    'ethics_reviewer_response' => [
        'subject' => 'An applicant has responded to an ethics review request',
        'mail' => 'Open the assigned application to read the applicant’s response and review the latest version.',
        'channels' => ['database', 'mail'],
        'action_label' => 'Review applicant response',
        'action_url' => '{url}',
        'placeholders' => ['url'],
    ],

    'ethics_response_needed' => [
        'subject' => 'Your ethics application needs a response',
        'mail' => 'Open your application to read the request and submit your response.',
        'channels' => ['database', 'mail'],
        'action_label' => 'Open application',
        'action_url' => '{url}',
        'placeholders' => ['url'],
    ],

    'ethics_decision' => [
        'subject' => 'A decision is available for your ethics application',
        'mail' => 'Open your application to read the decision and any instructions.',
        'channels' => ['database', 'mail'],
        'action_label' => 'Read the decision',
        'action_url' => '{url}',
        'placeholders' => ['url'],
    ],

];
