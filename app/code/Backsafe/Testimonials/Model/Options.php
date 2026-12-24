<?php
declare(strict_types=1);
namespace Backsafe\Testimonials\Model;

use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory as ProductCollectionFactory;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Framework\App\ResourceConnection;

final class Options
{
    public function __construct(
        private ProductCollectionFactory $products,
        private CategoryCollectionFactory $categories,
        private StoreManagerInterface $stores,
        private ResourceConnection $resource
    ) {}

    public function store(): \Magento\Store\Api\Data\StoreInterface
    {
        $store = $this->stores->getDefaultStoreView();
        if (!$store) { throw new \RuntimeException('No default storefront store view found.'); }
        return $store;
    }

    public function productOptions(): array
    {
        $store = $this->store();
        $collection = $this->products->create();
        $collection->setStoreId((int)$store->getId());
        $collection->addStoreFilter($store);
        $collection->addAttributeToSelect('name');
        $collection->addAttributeToFilter('status', 1);
        $collection->addAttributeToFilter('visibility', ['in' => [2, 3, 4]]);
        $collection->addAttributeToSort('name', 'ASC');
        $out = [];
        foreach ($collection as $p) {
            $out[(string)$p->getSku()] = $p->getName() . ' (' . $p->getSku() . ')';
        }
        return $out;
    }

    public function categoryOptions(): array
    {
        $store = $this->store();
        $rootId = (int)$store->getRootCategoryId();
        $collection = $this->categories->create();
        $collection->setStoreId((int)$store->getId());
        $collection->addAttributeToSelect(['name', 'is_active']);
        $collection->addAttributeToFilter('path', ['like' => '1/' . $rootId . '/%']);
        $collection->addAttributeToSort('path', 'ASC');
        $names = $rows = [];
        foreach ($collection as $cat) {
            $id = (string)$cat->getId();
            $names[$id] = (string)$cat->getName();
            $rows[$id] = ['path' => $cat->getPath(), 'active' => (bool)$cat->getIsActive()];
        }
        $out = [];
        foreach ($rows as $id => $row) {
            if (!$row['active']) { continue; }
            $labels = [];
            foreach (explode('/', $row['path']) as $ancestor) {
                if (isset($names[$ancestor])) { $labels[] = $names[$ancestor]; }
            }
            $out[(string)$id] = implode(' / ', $labels) . ' (ID ' . $id . ')';
        }
        return $out;
    }

    public function categoryIdFromUrl(string $url): ?string
    {
        $host = strtolower((string)parse_url($url, PHP_URL_HOST));
        if (!in_array($host, ['www.backsafeaustralia.com.au', 'backsafeaustralia.com.au'], true)) {
            return null;
        }
        $path = trim((string)parse_url($url, PHP_URL_PATH), '/');
        if ($path === '') { return null; }
        $db = $this->resource->getConnection();
        $query = $db->select()->from($this->resource->getTableName('url_rewrite'), ['entity_id'])
            ->where('store_id = ?', (int)$this->store()->getId())
            ->where('request_path = ?', $path)
            ->where('entity_type = ?', 'category')->where('redirect_type = ?', 0);
        $ids = array_unique($db->fetchCol($query));
        return count($ids) === 1 ? (string)reset($ids) : null;
    }
}
