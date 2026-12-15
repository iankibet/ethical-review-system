<?php

namespace App\Support;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Notification mail bodies are edited as rich text (TipTap) and stored as HTML.
 * Shipped defaults in config/notifications.php are plain text, so everything
 * goes through here: plain text is upgraded to HTML, admin HTML is sanitized
 * to a small allow-list, and a plain-text version is derived for the in-app
 * message and SMS-like previews.
 */
class MailHtml
{
    private const BLOCK_TAGS = '/<(p|br|ul|ol|li|h[1-6]|blockquote|div)\b/i';

    public static function sanitize(string $html): string
    {
        $config = (new HtmlSanitizerConfig)
            ->allowElement('p')
            ->allowElement('br')
            ->allowElement('strong')
            ->allowElement('b')
            ->allowElement('em')
            ->allowElement('i')
            ->allowElement('u')
            ->allowElement('s')
            ->allowElement('ul')
            ->allowElement('ol')
            ->allowElement('li')
            ->allowElement('h2')
            ->allowElement('h3')
            ->allowElement('blockquote')
            ->allowElement('code')
            ->allowElement('a', ['href'])
            ->allowLinkSchemes(['https', 'http', 'mailto'])
            ->allowRelativeLinks()
            ->forceAttribute('a', 'rel', 'noopener noreferrer');

        return trim((new HtmlSanitizer($config))->sanitize($html));
    }

    /** HTML for a stored body: sanitized HTML as-is, plain text upgraded to paragraphs. */
    public static function fromStored(?string $body): string
    {
        $body = (string) $body;

        if (preg_match(self::BLOCK_TAGS, $body)) {
            return static::sanitize($body);
        }

        return collect(preg_split('/\R{2,}/', trim($body)))
            ->filter(fn (string $paragraph): bool => trim($paragraph) !== '')
            ->map(fn (string $paragraph): string => '<p>'.nl2br(e(trim($paragraph)), false).'</p>')
            ->implode('');
    }

    /** Readable plain text (paragraphs → blank lines, list items → "- "). */
    public static function toPlainText(?string $html): string
    {
        $text = preg_replace(
            ['/<br\s*\/?>/i', '/<\/(p|h[1-6]|blockquote|div)>/i', '/<li[^>]*>/i', '/<\/li>/i'],
            ["\n", "\n\n", '- ', "\n"],
            (string) $html,
        );

        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5);

        return trim(preg_replace("/\n{3,}/", "\n\n", $text));
    }
}
