<?php

namespace App\Support;

final class HtmlSanitizer
{
    private const ALLOWED_TAGS = '<p><br><b><strong><i><em><u><ul><ol><li><h3><h4><h5><blockquote><span>';

    public static function clean(?string $html): string
    {
        if ($html === null || $html === '') {
            return '';
        }

        // Remove executable tag blocks together with their inner content first.
        $cleaned = preg_replace(
            '#<(script|style|iframe|object|embed|svg|math|form)[^>]*>.*?</\1>#is',
            '',
            $html
        ) ?? '';
        $cleaned = strip_tags($cleaned, self::ALLOWED_TAGS);

        // Strip inline event handlers and dangerous URI schemes on remaining tags.
        $cleaned = preg_replace('/\s+on[a-zA-Z0-9_-]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $cleaned) ?? '';
        $cleaned = preg_replace('/\s+(href|src|action|xlink:href)\s*=\s*("|\')?\s*(javascript:|vbscript:|data:)[^"\'>\s]*/i', '', $cleaned) ?? '';

        return $cleaned;
    }
}
