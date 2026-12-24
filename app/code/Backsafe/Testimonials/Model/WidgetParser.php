<?php
declare(strict_types=1);
namespace Backsafe\Testimonials\Model;

/** Qwik's serialized data is not a public API. Reject unsupported shapes instead of wiping data. */
final class WidgetParser
{
    private array $objects = [];

    public function parse(string $html): array
    {
        if (strlen($html) > 16 * 1024 * 1024 ||
            !preg_match('~<script\b[^>]*\btype=["\']qwik/json["\'][^>]*>(.*?)</script>~is', $html, $m)) {
            throw new \RuntimeException('Widget data was not found, or response is too large.');
        }
        $state = json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
        $this->objects = $state['objs'] ?? [];
        if (!is_array($this->objects) || !$this->objects) {
            throw new \RuntimeException('Invalid Qwik object table.');
        }
        $refs = null;
        foreach ($this->objects as $object) {
            if (is_array($object) && array_key_exists('allTestimonials', $object)) {
                $refs = $this->dereference($object['allTestimonials']);
                break;
            }
        }
        if (!is_array($refs) || !$refs || !array_is_list($refs)) {
            throw new \RuntimeException('Empty or unsupported testimonial list. Nothing changed.');
        }
        $result = [];
        foreach ($refs as $index => $ref) {
            $raw = $this->decode($ref);
            if (!is_array($raw)) {
                throw new \RuntimeException('Invalid testimonial record.');
            }
            $record = $this->normalize($raw, $index);
            if (isset($result[$record['review_id']])) {
                throw new \RuntimeException('Duplicate testimonial ID in source snapshot.');
            }
            $result[$record['review_id']] = $record;
        }
        return array_values($result);
    }

    private function dereference(mixed $ref): mixed
    {
        if (is_string($ref) && preg_match('/^[0-9a-z]{1,8}$/D', $ref)) {
            $index = (int)base_convert($ref, 36, 10);
            if (array_key_exists($index, $this->objects)) {
                return $this->objects[$index];
            }
        }
        // Qwik special markers (e.g. undefined) must not become visible text.
        if (is_string($ref)) {
            throw new \RuntimeException('Unsupported Qwik reference in testimonial data.');
        }
        return $ref;
    }

    private function decode(mixed $ref, int $depth = 0): mixed
    {
        if ($depth > 24) {
            throw new \RuntimeException('Unexpected nested Qwik reference.');
        }
        // Decode only referenced objects; primitive leaf strings are returned untouched.
        $value = $this->dereference($ref);
        if (is_array($value)) {
            $out = [];
            foreach ($value as $key => $entry) {
                $out[$key] = $this->decode($entry, $depth + 1);
            }
            return $out;
        }
        return $value;
    }

    public static function plainText(mixed $value): string
    {
        if (!is_string($value)) { return ''; }
        $value = preg_replace('~<br\s*/?>|</(?:p|div|li)>~i', "\n", $value) ?? $value;
        return trim(html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    public static function safeUrl(mixed $url): string
    {
        if (!is_string($url) || !filter_var($url, FILTER_VALIDATE_URL)) { return ''; }
        return in_array(strtolower((string)parse_url($url, PHP_URL_SCHEME)), ['https', 'http'], true) ? $url : '';
    }

    private function normalize(array $r, int $order): array
    {
        $id = $r['id'] ?? '';
        if (!is_string($id) || !preg_match('/^[A-Za-z0-9_-]{1,128}$/D', $id)) {
            throw new \RuntimeException('Invalid testimonial ID.');
        }
        $person = $r['sentBy'] ?? $r['user'] ?? $r['author'] ?? [];
        $person = is_array($person) ? $person : [];
        $name = $person['name'] ?? $r['name'] ?? '';
        $source = $r['source'] ?? ((($r['type'] ?? '') === 'text') ? 'Inbox' : '');
        if (!is_string($source) || trim($source) === '' || !is_string($name) || trim($name) === '') {
            throw new \RuntimeException('Missing source or reviewer for ' . $id);
        }
        $message = $r['extracted_snippet']['original'] ?? $r['snippet'] ?? $r['message'] ?? $r['text'] ?? $r['content'] ?? '';
        $text = self::plainText($message);
        $rating = $r['rating'] ?? null;
        $rating = is_numeric($rating) && (float)$rating === (float)(int)$rating && (int)$rating >= 1 && (int)$rating <= 5
            ? (int)$rating : null;
        if ($text === '' && $rating === null) {
            throw new \RuntimeException('Unsupported or empty review content for ' . $id);
        }
        $date = $r['iso_date'] ?? $r['date'] ?? '';
        if (!$date && is_numeric($r['createdAt'] ?? null)) {
            $date = gmdate('Y-m-d\TH:i:s\Z', (int)floor($r['createdAt'] / 1000));
        }
        $links = is_array($r['attachedImages'] ?? null) ? $r['attachedImages'] : [];
        $images = array_values(array_filter(array_map([self::class, 'safeUrl'], $links)));
        $tags = $r['tags'] ?? [];
        if (is_array($tags)) { $tags = implode(', ', array_filter($tags, 'is_string')); }
        return [
            'review_id' => $id, 'source' => substr($source, 0, 64),
            'reviewer' => mb_substr(trim($name), 0, 255), 'title' => self::plainText($person['title'] ?? ''),
            'review_text' => $text, 'rating' => $rating, 'review_date' => substr((string)$date, 0, 64),
            'source_url' => self::safeUrl($r['link'] ?? $r['sourceUrl'] ?? $r['url'] ?? ''),
            'profile_url' => self::safeUrl($person['link'] ?? $person['socialLink'] ?? ''),
            'image_urls' => json_encode($images, JSON_THROW_ON_ERROR),
            'tags' => is_string($tags) ? $tags : '', 'sort_order' => $order,
        ];
    }
}
