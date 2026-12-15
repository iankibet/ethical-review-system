// Display helpers shared by the activity-log table and its details popup.

const regionNames = (() => {
    try {
        return new Intl.DisplayNames(['en'], { type: 'region' });
    } catch {
        return null;
    }
})();

export const countryName = (code) => {
    if (!code) return null;
    try {
        return regionNames?.of(code.toUpperCase()) ?? code;
    } catch {
        return code;
    }
};

const day = new Intl.DateTimeFormat(undefined, { day: 'numeric', month: 'short', year: 'numeric' });
const time = new Intl.DateTimeFormat(undefined, { hour: 'numeric', minute: '2-digit', second: '2-digit' });
const full = new Intl.DateTimeFormat(undefined, { dateStyle: 'full', timeStyle: 'long' });

const toDate = (value) => (value ? new Date(value) : null);

export const formatDay = (value) => (value ? day.format(toDate(value)) : '');
export const formatTime = (value) => (value ? time.format(toDate(value)) : '');
export const formatFull = (value) => (value ? full.format(toDate(value)) : '');

const relative = new Intl.RelativeTimeFormat(undefined, { numeric: 'auto' });
const UNITS = [
    ['year', 31536000],
    ['month', 2592000],
    ['week', 604800],
    ['day', 86400],
    ['hour', 3600],
    ['minute', 60],
];

export const timeAgo = (value) => {
    if (!value) return '';
    const seconds = Math.round((toDate(value).getTime() - Date.now()) / 1000);
    for (const [unit, size] of UNITS) {
        if (Math.abs(seconds) >= size) {
            return relative.format(Math.round(seconds / size), unit);
        }
    }
    return 'just now';
};

// "department_updated" -> "Department updated"
export const eventLabel = (slug) => {
    const text = String(slug ?? '').replace(/[_-]+/g, ' ').trim();
    return text ? text[0].toUpperCase() + text.slice(1) : 'Activity';
};

// Whole class strings so Tailwind picks them up
const DOTS = {
    danger: 'bg-rose-500',
    create: 'bg-sky-500',
    update: 'bg-amber-500',
    auth: 'bg-primary',
    neutral: 'bg-fg-subtle',
};
const TEXT = {
    danger: 'text-rose-700 dark:text-rose-300',
    create: 'text-sky-700 dark:text-sky-300',
    update: 'text-amber-700 dark:text-amber-300',
    auth: 'text-primary-strong',
    neutral: 'text-fg-muted',
};

const eventKind = (slug) => {
    const s = String(slug ?? '').toLowerCase();
    if (/delete|destroy|remove|revoke|suspend|fail/.test(s)) return 'danger';
    if (/create|store|add|register|invite/.test(s)) return 'create';
    if (/update|edit|change|reset|save/.test(s)) return 'update';
    if (/login|logout|sign|passkey|auth/.test(s)) return 'auth';
    return 'neutral';
};

// status dot / coloured label text for an event
export const eventDot = (slug) => DOTS[eventKind(slug)];
export const eventText = (slug) => TEXT[eventKind(slug)];

// Logos for the operating system / browser a log entry was recorded from
// (public/images/devices). The names are what shbackend stores: jenssegers/agent's
// platform() and browser(), e.g. "OS X", "AndroidOS", "Windows NT", "Edge".
// First match wins, so the specific names sit above the ones they contain.
// The optional third item is a class for marks too dark to read in dark mode.
const OS_LOGOS = [
    [/windows/i, 'os/windows'],
    [/android/i, 'os/android'],
    [/^(ios|ipados)$|os x|mac/i, 'os/apple', 'dark:invert'],
    [/chromeos|cros/i, 'browsers/chrome'],
    [/ubuntu/i, 'os/ubuntu'],
    [/debian/i, 'os/debian', 'dark:brightness-200'],
    [/linux/i, 'os/linux'],
];
const BROWSER_LOGOS = [
    [/edge/i, 'browsers/edge'],
    [/opera/i, 'browsers/opera'],
    [/vivaldi/i, 'browsers/vivaldi'],
    [/brave/i, 'browsers/brave'],
    [/samsung/i, 'browsers/samsung-internet'],
    [/uc ?browser/i, 'browsers/uc'],
    [/chrome/i, 'browsers/chrome'],
    [/firefox/i, 'browsers/firefox'],
    [/safari/i, 'browsers/safari'],
    [/^ie$|internet explorer/i, 'browsers/ie'],
];

// { src, class } for a known device name, null when there is no logo for it
export const deviceLogo = (kind, name) => {
    const match = (kind === 'os' ? OS_LOGOS : BROWSER_LOGOS).find(([pattern]) => pattern.test(String(name ?? '').trim()));
    return match ? { src: `/images/devices/${match[1]}.svg`, class: match[2] ?? '' } : null;
};
