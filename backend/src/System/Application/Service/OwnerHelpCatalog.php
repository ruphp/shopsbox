<?php

declare(strict_types=1);

namespace App\System\Application\Service;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;
use InvalidArgumentException;
use stdClass;

final class OwnerHelpCatalog
{
    public const MAX_BYTES = 524288;

    public function parse(string $json, string $pathname): array
    {
        $this->require(strlen($json) <= self::MAX_BYTES && isset(OwnerHelpPages::TARGETS[$pathname]));
        $data = $this->fields(json_decode($json, false, 16, JSON_THROW_ON_ERROR), ['version', 'pathname', 'categories', 'articles', 'hints', 'tours']);
        $this->require($data['version'] === 1 && $data['pathname'] === $pathname);
        $categories = $this->items($data['categories'], 20, ['id', 'title']);
        $articles = $this->items($data['articles'], 60, ['id', 'categoryId', 'title', 'html']);
        $hints = $this->items($data['hints'], 40, ['id', 'title', 'text', 'selector', 'articleId']);
        $tours = $this->items($data['tours'], 20, ['id', 'title', 'screen', 'steps']);
        $categoryIds = array_column($categories, 'id');
        $articleIds = array_column($articles, 'id');
        foreach ($articles as &$article) {
            $this->require($article['categoryId'] === null || in_array($article['categoryId'], $categoryIds, true));
            $article['html'] = $this->html($article['html']);
        }
        unset($article);
        foreach ($hints as $hint) {
            $this->text($hint['text'], 2000);
            $this->selector($hint['selector'], $pathname);
            $this->require($hint['articleId'] === null || in_array($hint['articleId'], $articleIds, true));
        }
        foreach ($tours as &$tour) {
            $this->require($tour['screen'] === ($pathname === '/owner/store/appearance' ? 'home' : null));
            $tour['steps'] = $this->items($tour['steps'], 16, ['id', 'text', 'selector', 'position'], false);
            $this->require($tour['steps'] !== []);
            foreach ($tour['steps'] as $step) {
                $this->text($step['text'], 2000);
                $this->selector($step['selector'], $pathname);
                $this->require(is_int($step['position']) && $step['position'] >= 0 && $step['position'] <= 3);
            }
        }
        unset($tour);

        $result = ['version' => 1, 'pathname' => $pathname, 'categories' => $categories, 'articles' => $articles, 'hints' => $hints, 'tours' => $tours];
        $this->require(strlen(json_encode($result, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE)) <= self::MAX_BYTES);
        return $result;
    }

    private function fields(mixed $value, array $keys): array
    {
        $this->require($value instanceof stdClass);
        $data = get_object_vars($value);
        $this->require(count($data) === count($keys) && array_diff(array_keys($data), $keys) === []);
        return $data;
    }

    private function items(mixed $items, int $max, array $keys, bool $titles = true): array
    {
        $this->require(is_array($items) && array_is_list($items) && count($items) <= $max);
        $result = [];
        $ids = [];
        foreach ($items as $item) {
            $data = $this->fields($item, $keys);
            $this->require(is_int($data['id']) && $data['id'] > 0 && $data['id'] <= 9007199254740991 && !isset($ids[$data['id']]));
            $ids[$data['id']] = true;
            if ($titles) $this->text($data['title'], 255);
            $result[] = $data;
        }
        return $result;
    }

    private function selector(mixed $selector, string $pathname): void
    {
        $allowed = array_map(static fn (string $name): string => '[data-help="'.$name.'"]', OwnerHelpPages::TARGETS[$pathname]);
        $this->require(is_string($selector) && in_array($selector, $allowed, true));
    }

    private function text(mixed $value, int $max): void
    {
        $this->require(is_string($value) && trim($value) !== '' && mb_check_encoding($value, 'UTF-8') && mb_strlen($value, 'UTF-8') <= $max);
    }

    private function html(mixed $value): string
    {
        $this->require(is_string($value) && strlen($value) <= 32768 && mb_check_encoding($value, 'UTF-8'));
        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            $this->require($document->loadHTML('<?xml encoding="UTF-8"><html><body>'.$value.'</body></html>', LIBXML_NONET | LIBXML_HTML_NODEFDTD));
            $this->require(libxml_get_errors() === []);
            $body = $document->getElementsByTagName('body')->item(0);
            $this->require($body instanceof DOMElement);
            foreach ($document->getElementsByTagName('*') as $element) {
                $this->require($element->attributes->length === 0 && in_array($element->tagName, ['html', 'body', 'p', 'br', 'h2', 'h3', 'h4', 'ul', 'ol', 'li', 'strong', 'em', 'b', 'i', 'code', 'pre', 'blockquote'], true));
            }
            $nodes = 0;
            $inspect = function (DOMNode $node, int $depth) use (&$inspect, &$nodes): void {
                $this->require(++$nodes <= 5000 && $depth <= 32 && ($node instanceof DOMElement || $node instanceof DOMText));
                foreach ($node->childNodes as $child) $inspect($child, $depth + 1);
            };
            $inspect($body, 0);
            $html = '';
            foreach ($body->childNodes as $node) $html .= $document->saveHTML($node);
            $this->require(strlen($html) <= 32768);
            return $html;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private function require(bool $condition): void
    {
        if (!$condition) throw new InvalidArgumentException('Invalid help catalog.');
    }
}
