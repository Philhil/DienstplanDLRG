<?php

namespace App;

class PlainText
{
    /** Text of the editor without HTML, paragraphs and lists as lines. Null if nothing is left. */
    public static function fromHtml(?string $html): ?string
    {
        $text = preg_replace('/>\s+</u', '><', (string) $html);
        $text = preg_replace('/<br[^>]*>/i', "\n", $text);
        $text = preg_replace('/<\/(p|h[1-6]|div|li|ul|ol)[^>]*>/i', "\n", $text);
        $text = preg_replace('/<(p|h[1-6]|div|li|ul|ol)[^>]*>/i', '', $text);
        $text = strip_tags($text);
        $text = str_replace('&nbsp;', ' ', $text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace("\u{00A0}", ' ', $text);
        $text = preg_replace('/^[ \t]+$/m', '', $text);
        $text = preg_replace("/\n{3,}/", "\n\n", $text);
        $text = trim($text);

        return $text === '' ? null : $text;
    }
}
