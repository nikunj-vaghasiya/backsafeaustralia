<?php
declare(strict_types=1);

namespace Digital\JsonLd\Setup\Patch\Data;

use Magento\Catalog\Model\Category;
use Magento\Catalog\Setup\CategorySetupFactory;
use Magento\Eav\Model\Entity\Attribute\ScopedAttributeInterface;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

class AddCategoryJsonLdAttribute implements DataPatchInterface
{
    public function __construct(
        private ModuleDataSetupInterface $setup,
        private CategorySetupFactory $categorySetupFactory
    ) {}

    public function apply(): self
    {
        $this->setup->getConnection()->startSetup();
        $categorySetup = $this->categorySetupFactory->create(['setup' => $this->setup]);
        $categorySetup->addAttribute(Category::ENTITY, 'json_ld_schema', [
            'type' => 'text',
            'label' => 'JSON-LD Schema',
            'input' => 'textarea',
            'required' => false,
            'sort_order' => 100,
            'global' => ScopedAttributeInterface::SCOPE_STORE,
            'group' => 'Search Engine Optimization',
            'visible' => true,
        ]);
        $this->setup->getConnection()->endSetup();
        return $this;
    }

    public static function getDependencies(): array { return []; }
    public function getAliases(): array { return []; }
}