<?php

namespace App\Support;

class PlanDescription
{
    public static function render(?string $html): string
    {
        if (trim((string) $html) === '') return '';
        $document = new \DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><div id="plan-description-root">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $root = $document->getElementById('plan-description-root');
        if (!$root) return '';
        $allowed = ['p', 'br', 'ul', 'ol', 'li', 'strong', 'b', 'em', 'i', 'u'];
        $clean = function (\DOMNode $node) use (&$clean, $allowed) {
            foreach (iterator_to_array($node->childNodes) as $child) {
                if ($child instanceof \DOMElement) {
                    $tag = strtolower($child->tagName);
                    if (in_array($tag, ['script', 'style', 'iframe', 'object', 'svg'], true)) { $node->removeChild($child); continue; }
                    $clean($child);
                    if (!in_array($tag, $allowed, true)) {
                        while ($child->firstChild) $node->insertBefore($child->firstChild, $child);
                        $node->removeChild($child);
                        continue;
                    }
                    while ($child->attributes->length) $child->removeAttributeNode($child->attributes->item(0));
                } elseif (!($child instanceof \DOMText)) {
                    $node->removeChild($child);
                }
            }
        };
        $clean($root);
        $result = '';
        foreach ($root->childNodes as $child) $result .= $document->saveHTML($child);
        return $result;
    }
}
