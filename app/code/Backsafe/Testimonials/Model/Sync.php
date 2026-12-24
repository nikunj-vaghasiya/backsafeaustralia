<?php
declare(strict_types=1);
namespace Backsafe\Testimonials\Model;

use Magento\Framework\HTTP\Client\Curl;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Lock\LockManagerInterface;

final class Sync
{
    public const URL = 'https://embed-v2.testimonial.to/carousel/all/backsafe/?theme=light&autoplay=off&showmore=on&one-row=on&hideDate=on&hideSource&same-height=off&tag=all&arrowColor=9BA9B4&minimizeAttachedImages';

    public function __construct(
        private Curl $http,
        private WidgetParser $parser,
        private ResourceConnection $resource,
        private LockManagerInterface $lock
    ) {}

    /**
     * Follows redirects by hand: Magento's Curl client keeps the first status line, so
     * CURLOPT_FOLLOWLOCATION would still report 302. Only the widget's own HTTPS host is allowed.
     */
    private function fetch(): string
    {
        $origin = 'https://' . parse_url(self::URL, PHP_URL_HOST);
        $url = self::URL;
        for ($attempt = 0; $attempt < 4; $attempt++) {
            $this->http->get($url);
            $status = (int)$this->http->getStatus();
            if ($status === 200) { return (string)$this->http->getBody(); }
            if (!in_array($status, [301, 302, 303, 307, 308], true)) {
                throw new \RuntimeException('Widget returned HTTP ' . $status);
            }
            $headers = array_change_key_case($this->http->getHeaders(), CASE_LOWER);
            $location = trim((string)($headers['location'] ?? ''));
            if (preg_match('~^/(?!/)~', $location)) { $location = $origin . $location; }
            if (!str_starts_with($location, $origin . '/')) {
                throw new \RuntimeException('Widget returned HTTP ' . $status . ' to an unexpected address: ' . ($location ?: 'none'));
            }
            $url = $location;
        }
        throw new \RuntimeException('Widget redirected too many times.');
    }

    public function run(bool $allowMissing): array
    {
        if (!$this->lock->lock('backsafe_testimonials_sync', 0)) {
            throw new \RuntimeException('Another review sync is running. Try again later.');
        }
        try {
            $this->http->setTimeout(25);
            $this->http->setOption(CURLOPT_CONNECTTIMEOUT, 10);
            $this->http->setOption(CURLOPT_FOLLOWLOCATION, false);
            $this->http->setOption(CURLOPT_SSL_VERIFYPEER, true);
            $this->http->setOption(CURLOPT_SSL_VERIFYHOST, 2);
            $rows = $this->parser->parse($this->fetch());
            $db = $this->resource->getConnection();
            $table = $this->resource->getTableName('backsafe_testimonial');
            $db->beginTransaction();
            try {
                $old = [];
                foreach ($db->fetchAll($db->select()->from($table)->forUpdate(true)) as $row) {
                    $old[$row['review_id']] = $row;
                }
                $ids = array_column($rows, 'review_id');
                $missing = array_diff(array_keys(array_filter($old, static fn($r) => (int)$r['present'] === 1)), $ids);
                if ($missing && !$allowMissing) {
                    throw new \RuntimeException(count($missing) . ' previously visible reviews are missing. Verify the widget, then re-sync with the removal confirmation.');
                }
                $new = $changed = 0;
                foreach ($rows as $row) {
                    $id = $row['review_id'];
                    $previous = $old[$id] ?? null;
                    $row['present'] = 1;
                    $row['synced_at'] = gmdate('Y-m-d H:i:s');
                    $row['approved'] = $previous ? (int)$previous['approved'] : 0;
                    if (!$previous) { $new++; }
                    elseif (
                        (string)$previous['review_text'] !== (string)$row['review_text']
                        || (string)$previous['reviewer'] !== (string)$row['reviewer']
                        || (string)$previous['rating'] !== (string)$row['rating']
                        || (string)$previous['title'] !== (string)$row['title']
                        || (string)$previous['source'] !== (string)$row['source']
                        || (string)$previous['source_url'] !== (string)$row['source_url']
                        || (string)$previous['image_urls'] !== (string)$row['image_urls']
                    ) {
                        $row['approved'] = 0; // Content changed: renew publication approval.
                        $changed++;
                    }
                    $db->insertOnDuplicate($table, $row, array_values(array_diff(array_keys($row), ['review_id'])));
                }
                foreach ($missing as $id) {
                    $db->update($table, ['present' => 0], ['review_id = ?' => $id]);
                }
                $db->commit();
                return ['received' => count($rows), 'new' => $new, 'changed' => $changed, 'hidden' => count($missing)];
            } catch (\Throwable $e) {
                $db->rollBack();
                throw $e;
            }
        } finally {
            $this->lock->unlock('backsafe_testimonials_sync');
        }
    }
}