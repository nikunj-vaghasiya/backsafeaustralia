<?php
declare(strict_types=1);

namespace Digital\CategorySchema\ViewModel;

use Magento\Catalog\Model\Layer\Resolver;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\LayoutInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;

class CategorySchema implements ArgumentInterface
{
    public function __construct(
        private Resolver $layerResolver,
        private LayoutInterface $layout,
        private StoreManagerInterface $storeManager,
        private ScopeConfigInterface $scopeConfig,
        private CategoryCollectionFactory $categoryCollectionFactory
    ) {
    }

    public function getJsonLd(): string
    {
        $category = $this->layerResolver->get()->getCurrentCategory();
        if (!$category || !$category->getId()) {
            return '';
        }

        $store   = $this->storeManager->getStore();
        $baseUrl = rtrim($store->getBaseUrl(), '/') . '/';
        $pageUrl = $category->getUrl();
        $name    = (string)$category->getName();

        $websiteId = $baseUrl . '#website';
        $orgId     = $baseUrl . '#organization';
        $webpageId = $pageUrl . '#webpage';
        $listId    = $pageUrl . '#itemlist';
        $crumbId   = $pageUrl . '#breadcrumb';

        $description = $this->clean((string)$category->getDescription())
            ?: $this->clean((string)$category->getMetaDescription());

        $siteName = (string)$this->scopeConfig->getValue(
            'general/store_information/name',
            ScopeInterface::SCOPE_STORE
        ) ?: $store->getName();

        $webPage = [
            '@type'     => 'CollectionPage',
            '@id'       => $webpageId,
            'url'       => $pageUrl,
            'name'      => $name,
            'isPartOf'  => ['@id' => $websiteId],
            'publisher' => ['@id' => $orgId],
            'breadcrumb'=> ['@id' => $crumbId],
        ];
        if ($description) {
            $webPage['description'] = $description;
        }

        $graph = [$webPage];

        $itemList = $this->buildItemList($listId, $name);
        if ($itemList) {
            $webPage['mainEntity'] = ['@id' => $listId];
            $graph = [$webPage, $itemList];
        }

        $graph[] = $this->buildBreadcrumb($crumbId, $category, $baseUrl, $store->getRootCategoryId());
        $graph[] = [
            '@type'     => 'WebSite',
            '@id'       => $websiteId,
            'name'      => $siteName,
            'url'       => $baseUrl,
            'publisher' => ['@id' => $orgId],
        ];
        $graph[] = [
            '@type' => 'Organization',
            '@id'   => $orgId,
            'name'  => $siteName,
            'url'   => $baseUrl,
        ];

        return (string)json_encode(
            ['@context' => 'https://schema.org', '@graph' => $graph],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP
        );
    }

    private function buildItemList(string $listId, string $name): ?array
    {
        $listBlock  = $this->layout->getBlock('category.products.list');
        $collection = $listBlock ? $listBlock->getLoadedProductCollection() : null;
        if (!$collection || !$collection->getSize()) {
            return null;
        }

        // Pagination ma position sachi rakhva mate offset
        $offset = ((int)$collection->getCurPage() - 1) * (int)$collection->getPageSize();
        $items  = [];
        $pos    = $offset;

        foreach ($collection as $product) {
            $item = [
                '@type'    => 'ListItem',
                'position' => ++$pos,
                'name'     => (string)$product->getName(),
                'url'      => $product->getProductUrl(),
            ];
            $short = $this->clean((string)$product->getData('short_description'));
            if ($short) {
                $item['description'] = $short;
            }
            $items[] = $item;
        }

        return [
            '@type'           => 'ItemList',
            '@id'             => $listId,
            'name'            => $name,
            'numberOfItems'   => (int)$collection->getSize(),
            'itemListElement' => $items,
        ];
    }

    private function buildBreadcrumb($crumbId, $category, string $baseUrl, $rootId): array
    {
        $ids = array_filter(
            explode('/', (string)$category->getPath()),
            fn($id) => $id !== '1' && (int)$id !== (int)$rootId
        );

        $crumbs = [[
            '@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => $baseUrl,
        ]];

        if ($ids) {
            $collection = $this->categoryCollectionFactory->create()
                ->setStoreId((int)$this->storeManager->getStore()->getId())
                ->addAttributeToSelect(['name', 'url_key'])
                ->addIdFilter($ids)
                ->addUrlRewriteToResult()
                ->setOrder('level', 'ASC');

            $pos = 1;
            foreach ($collection as $cat) {
                $crumbs[] = [
                    '@type'    => 'ListItem',
                    'position' => ++$pos,
                    'name'     => (string)$cat->getName(),
                    'item'     => $cat->getUrl(),
                ];
            }
        }

        return ['@type' => 'BreadcrumbList', '@id' => $crumbId, 'itemListElement' => $crumbs];
    }

    private function clean(string $html): string
    {
        $html = preg_replace('/\{\{.*?\}\}/s', '', $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim((string)preg_replace('/\s+/u', ' ', $text));
    }
}