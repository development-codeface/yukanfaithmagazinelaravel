<?php

namespace App\Support;

class ArticlePreview
{
    public static function split(string $html): array
    {
        $document = new \DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><div id="article-preview-root">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $root = $document->getElementById('article-preview-root');
        if (!$root) return ['', ''];

        $limit = (int) floor(mb_strlen($root->textContent) * 0.4);
        $offset = 0;
        $split = function (\DOMNode $node) use (&$split, &$offset, $limit): array {
            if ($node instanceof \DOMText) {
                $length = mb_strlen($node->nodeValue);
                $visible = max(0, min($length, $limit - $offset));
                $offset += $length;
                return [mb_substr($node->nodeValue, 0, $visible), mb_substr($node->nodeValue, $visible)];
            }
            $before = $node->cloneNode(false);
            $after = $node->cloneNode(false);
            foreach ($node->childNodes as $child) {
                [$left, $right] = $split($child);
                if ($left instanceof \DOMNode) $before->appendChild($left);
                elseif (is_string($left) && $left !== '') $before->appendChild($node->ownerDocument->createTextNode($left));
                if ($right instanceof \DOMNode) $after->appendChild($right);
                elseif (is_string($right) && $right !== '') $after->appendChild($node->ownerDocument->createTextNode($right));
            }
            if (!$node->hasChildNodes()) return $offset < $limit ? [$before, null] : [null, $after];
            return [$before->hasChildNodes() ? $before : null, $after->hasChildNodes() ? $after : null];
        };
        [$before, $after] = $split($root);
        $inner = static function ($node) use ($document): string {
            $html = '';
            if ($node) foreach ($node->childNodes as $child) $html .= $document->saveHTML($child);
            return $html;
        };
        return [$inner($before), $inner($after)];
    }
}
