<?php
declare(strict_types=1);
namespace Backsafe\Testimonials\Model;

use Magento\Framework\App\ResourceConnection;

final class Repository
{
    public function __construct(private ResourceConnection $resource, private Options $options) {}
    private function db() { return $this->resource->getConnection(); }
    private function reviews(): string { return $this->resource->getTableName('backsafe_testimonial'); }
    private function maps(): string { return $this->resource->getTableName('backsafe_testimonial_map'); }

    public function all(): array
    {
        $db = $this->db();
        $rows = $db->fetchAll($db->select()->from($this->reviews())->order(['present DESC', 'sort_order ASC', 'reviewer ASC']));
        $counts = $db->fetchPairs($db->select()->from($this->maps(), ['review_id', 'total' => 'COUNT(*)'])->group('review_id'));
        foreach ($rows as &$row) { $row['mapping_count'] = $counts[$row['review_id']] ?? 0; }
        unset($row);
        return $rows;
    }

    public function find(string $id): ?array
    {
        $row = $this->db()->fetchRow($this->db()->select()->from($this->reviews())->where('review_id = ?', $id));
        return $row ?: null;
    }

    public function mappings(string $id): array
    {
        $rows = $this->db()->fetchAll($this->db()->select()->from($this->maps())->where('review_id = ?', $id));
        $out = ['product' => [], 'category' => []];
        foreach ($rows as $r) { $out[$r['target_type']][(string)$r['target_key']] = (int)$r['approved']; }
        return $out;
    }

    public function eligible(?string $type = null, ?string $key = null): array
    {
        $db = $this->db();
        $query = $db->select()->from(['r' => $this->reviews()])
            ->where('r.approved = ?', 1)->where('r.present = ?', 1)
            ->order(['r.sort_order ASC','r.review_id ASC']);
        if ($type !== null && $key !== null) {
            $query->joinInner(['m' => $this->maps()], 'm.review_id = r.review_id', [])
                ->where('m.target_type = ?', $type)->where('m.target_key = ?', $key)
                ->where('m.approved = ?', 1);
        }
        return $db->fetchAll($query);
    }

    public function saveReview(string $id, bool $approved, array $products, array $categories, bool $approveMappings): void
    {
        if (!$this->find($id)) { throw new \RuntimeException('Review not found.'); }
        $old = $this->mappings($id);
        $options = ['product' => $this->options->productOptions(), 'category' => $this->options->categoryOptions()];
        $selected = ['product' => $products, 'category' => $categories];
        $db = $this->db();
        $new = [];
        foreach ($selected as $type => $keys) {
            foreach (array_unique($keys) as $key) {
                if (!is_string($key) && !is_int($key)) { throw new \RuntimeException('Invalid target key.'); }
                $key = (string)$key;
                if (!isset($options[$type][$key]) && !array_key_exists($key, $old[$type])) {
                    throw new \RuntimeException('Unknown or unavailable target: ' . $key);
                }
                // Keep saved approval unless explicitly approving remaining selections.
                $new[] = ['review_id' => $id, 'target_type' => $type, 'target_key' => $key,
                    'approved' => $approveMappings ? 1 : ($old[$type][$key] ?? 0)];
            }
        }
        $db->beginTransaction();
        try {
            $db->update($this->reviews(), ['approved' => (int)$approved], ['review_id = ?' => $id]);
            $db->delete($this->maps(), ['review_id = ?' => $id]);
            foreach ($new as $row) { $db->insert($this->maps(), $row); }
            $db->commit();
        } catch (\Throwable $e) { $db->rollBack(); throw $e; }
    }

    /** CSV import adds only previously unknown reviews; sync is the authoritative update. */
    public function importInventory(array $rows): int
    {
        $db = $this->db(); $n = 0;
        $db->beginTransaction();
        try {
            foreach ($rows as $row) {
                $id = $row['review_id'];
                if (!preg_match('/^[A-Za-z0-9_-]{1,128}$/D', $id) || str_starts_with($id, 'LINKEDIN-PENDING-')) {
                    throw new \RuntimeException('Invalid or temporary review ID: ' . $id);
                }
                $existing = $this->find($id);
                if ($existing) {
                    if (empty($existing['consent']) && $row['consent'] !== '') {
                        $db->update($this->reviews(), ['consent'=>$row['consent']], ['review_id = ?'=>$id]);
                    }
                    continue;
                }
                $name = trim($row['reviewer']);
                $text = $row['review_text'];
                $rating = $row['rating'] === '' ? null : filter_var($row['rating'], FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>5]]);
                if (!$name || $rating === false || (trim($text) === '' && $rating === null)) {
                    throw new \RuntimeException('Invalid inventory row: ' . $id);
                }
                $images = json_decode($row['image_urls'] ?: '[]', true, 512, JSON_THROW_ON_ERROR);
                if (!is_array($images)) { throw new \RuntimeException('Invalid images for ' . $id); }
                $images = array_values(array_filter(array_map([WidgetParser::class,'safeUrl'], $images)));
                $db->insert($this->reviews(), [
                    'review_id'=>$id, 'source'=>mb_substr($row['source'],0,64), 'reviewer'=>mb_substr($name,0,255),
                    'title'=>$row['title'], 'review_text'=>$text, 'rating'=>$rating, 'review_date'=>mb_substr($row['review_date'],0,64),
                    'source_url'=>WidgetParser::safeUrl($row['source_url']), 'profile_url'=>WidgetParser::safeUrl($row['profile_url']),
                    'image_urls'=>json_encode($images, JSON_THROW_ON_ERROR), 'tags'=>$row['tags'], 'consent'=>$row['consent'],
                    'present'=>0, 'approved'=>0
                ]);
                $n++;
            }
            $db->commit(); return $n;
        } catch (\Throwable $e) { $db->rollBack(); throw $e; }
    }

    /** Non-destructive upsert of draft/approved selections. Existing approvals survive draft re-import. */
    public function importMappings(array $rows): array
    {
        $db = $this->db(); $count = 0; $errors = [];
        $prod = $this->options->productOptions(); $cats = $this->options->categoryOptions();
        $resolved = [];
        $db->beginTransaction();
        try {
            foreach ($rows as $i => $r) {
                $id = $r['review_id']; $type = strtolower(trim($r['page_type']));
                $target = trim($r['page_key']); $status = strtolower(trim($r['approval_status']));
                if ($id === '' || $type === 'homepage' || in_array($status, ['rejected','not applicable'], true)) { continue; }
                if (!in_array($status, ['pending','approved'], true) || !in_array($type,['product','category'],true)) {
                    $errors[] = 'Row ' . ($i+2) . ': invalid status or page type.'; continue;
                }
                if (!$this->find($id)) {
                    $errors[] = 'Row ' . ($i+2) . ': review ID not found: ' . $id; continue;
                }
                if ($type === 'category') {
                    if (!array_key_exists($target, $resolved)) { $resolved[$target] = $this->options->categoryIdFromUrl($target); }
                    $key = $resolved[$target];
                    $valid = $key !== null && isset($cats[$key]);
                } else { $key = $target; $valid = isset($prod[$key]); }
                if (!$valid) {
                    $errors[] = 'Row ' . ($i+2) . ': no active target ' . $target; continue;
                }
                $data = ['review_id'=>$id, 'target_type'=>$type, 'target_key'=>$key, 'approved'=>(int)($status==='approved')];
                // Pending does not downgrade a previously approved mapping.
                $db->insertOnDuplicate($this->maps(), $data, $status==='approved' ? ['approved'] : ['review_id']);
                $count++;
            }
            $db->commit(); return ['count'=>$count,'errors'=>$errors];
        } catch (\Throwable $e) { $db->rollBack(); throw $e; }
    }
}
