import { Bell, Mail, MessageCircle, MessageSquare } from '@lucide/vue';

// The channels a notification message can go out on (keys match the backend).
export const CHANNELS = [
    { key: 'database', label: 'In-app', icon: Bell, description: 'Shows in the bell menu, using the subject and email text.' },
    { key: 'mail', label: 'Email', icon: Mail, description: 'Subject, rich-text body and an optional button.' },
    { key: 'sms', label: 'SMS', icon: MessageSquare, description: 'Plain text; long messages are split into several SMS.' },
    { key: 'whatsapp', label: 'WhatsApp', icon: MessageCircle, description: 'Plain text, sent to the user\'s phone number.' },
];

// "password_reset" -> "Password reset"
export const messageName = (slug) => {
    const text = String(slug ?? '').replace(/[_-]+/g, ' ').trim();
    return text ? text[0].toUpperCase() + text.slice(1) : 'Notification';
};
