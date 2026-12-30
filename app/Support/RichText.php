<?php

namespace App\Support;

use App\Models\MetaParam;
use DOMDocument;
use DOMNode;
use Illuminate\Support\Collection;

/**
 * Text editor fields (render_type "editor", a text column): formatted text kept as HTML of a few
 * tags. What is sent is cleaned to those before it is stored, so no script or style gets in; text
 * without any of them (typed before the field was an editor, imported from Excel) is plain text.
 */
class RichText
{
    public const RENDER_TYPE = 'editor';

    private const TAGS = ['p', 'br', 'b', 'strong', 'i', 'em', 'u', 's', 'strike', 'h1', 'h2', 'h3', 'h4', 'ul', 'ol', 'li', 'blockquote', 'a', 'pre', 'code', 'table', 'thead', 'tbody', 'tr', 'th', 'td'];

    /** Tags left out with what is in them; any other tag gives way to its content. */
    private const DROPPED = ['script', 'style', 'head', 'title', 'template', 'noscript', 'iframe', 'object', 'svg', 'math', 'textarea', 'select'];

    private const ALIGNED = ['p', 'h1', 'h2', 'h3', 'h4', 'li', 'blockquote', 'th', 'td'];

    /**
     * The values as they are stored: text editors' cleaned.
     *
     * @param  Collection<int, MetaParam>  $params
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function cleaned(Collection $params, array $data): array
    {
        foreach ($params->where('render_type', self::RENDER_TYPE)->pluck('field_path') as $field) {
            if (is_string($data[$field] ?? null)) {
                $data[$field] = self::clean($data[$field]);
            }
        }

        return $data;
    }

    public static function clean(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }
        if (! preg_match('/<\/?('.implode('|', self::TAGS).'|div|span)\b[^>]*>/i', $html)) {
            return implode('', array_map(fn ($p) => '<p>'.preg_replace('/\R/', '<br>', e($p)).'</p>', preg_split('/\R\s*\R/', trim($html))));
        }
        $document = new DOMDocument;
        $document->loadHTML('<?xml encoding="utf-8"?><html><body>'.$html.'</body></html>', LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);

        return self::children($document->getElementsByTagName('body')->item(0));
    }

    /** The text alone, a line per paragraph, for grids' exports, lines and documents' text. */
    public static function plain(string $html): string
    {
        $text = preg_replace(['/<li\b[^>]*>/', '/<\/t[dh]>/', '/<br>|<\/(p|h[1-4]|li|blockquote|pre|tr)>/'], ['• ', ' ', "\n"], self::clean($html));

        return trim(preg_replace('/\n{3,}/', "\n\n", html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5)));
    }

    private static function children(?DOMNode $node): string
    {
        $html = '';
        foreach ($node?->childNodes ?? [] as $child) {
            $tag = strtolower($child->nodeName);
            $html .= match (true) {
                $child->nodeType === XML_TEXT_NODE => e($child->nodeValue),
                $child->nodeType !== XML_ELEMENT_NODE, in_array($tag, self::DROPPED, true) => '',
                $tag === 'br' => '<br>',
                in_array($tag, self::TAGS, true) => "<{$tag}".self::attributes($child, $tag).'>'.self::children($child)."</{$tag}>",
                default => self::children($child),
            };
        }

        return $html;
    }

    private static function attributes(DOMNode $node, string $tag): string
    {
        $given = fn (string $name) => trim($node->attributes->getNamedItem($name)?->nodeValue ?? '');
        $out = '';
        if ($tag === 'a' && preg_match('/^(https?:|mailto:|tel:)/i', $given('href'))) {
            $out .= ' href="'.e($given('href')).'" target="_blank" rel="noopener noreferrer"';
        }
        if (in_array($tag, self::ALIGNED, true)) {
            $align = preg_match('/text-align:\s*(center|right|justify)\b/i', $given('style'), $m) ? $m[1] : $given('align');
            $out .= in_array(strtolower($align), ['center', 'right', 'justify'], true) ? ' style="text-align: '.strtolower($align).'"' : '';
        }
        foreach ($tag === 'td' || $tag === 'th' ? ['colspan', 'rowspan'] : [] as $span) {
            $out .= preg_match('/^[1-9]\d?$/', $given($span)) ? " {$span}=\"{$given($span)}\"" : '';
        }

        return $out;
    }
}
