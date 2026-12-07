<?php
declare(strict_types=1);

namespace Digital\JsonLd\Block\Category;

use Magento\Catalog\Model\Layer\Resolver;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;

class JsonLd extends Template
{
    public function __construct(
        Context $context,
        private Resolver $layerResolver,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function getJsonLd(): string
    {
        $category = $this->layerResolver->get()->getCurrentCategory();
        $raw = trim((string) $category->getData('json_ld_schema'));
        if ($raw === '') {
            return '';
        }
        $decoded = json_decode($raw, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return '';
        }
        // HEX flags prevent "</script>" breaking out of the tag
        return (string) json_encode(
            $decoded,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP
        );
    }
}