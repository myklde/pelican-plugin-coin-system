<?php

namespace CoinSystem\Support;

final class SafeText
{
    /**
     * Escape user/admin supplied text, keep line breaks, and turn safe
     * http(s), www and e-mail addresses into external links.
     */
    public static function linkify(?string $text): string
    {
        $text = trim((string) $text);

        if ($text === '') {
            return '';
        }

        $escaped = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $linked = preg_replace_callback(
            '~(https?://[^\s<]+|www\.[^\s<]+|[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,})~iu',
            function (array $match): string {
                $value = $match[0];
                $trailing = '';

                while ($value !== '' && str_contains('.,;:!?', substr($value, -1))) {
                    $trailing = substr($value, -1) . $trailing;
                    $value = substr($value, 0, -1);
                }

                if ($value === '') {
                    return $match[0];
                }

                if (filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    return '<a href="mailto:' . $value . '" rel="noopener noreferrer">' . $value . '</a>' . $trailing;
                }

                $href = str_starts_with(strtolower($value), 'www.') ? 'https://' . $value : $value;

                if (! filter_var($href, FILTER_VALIDATE_URL)) {
                    return $match[0];
                }

                return '<a href="' . $href . '" target="_blank" rel="noopener noreferrer">' . $value . '</a>' . $trailing;
            },
            $escaped
        ) ?? $escaped;

        return nl2br($linked, false);
    }
}
