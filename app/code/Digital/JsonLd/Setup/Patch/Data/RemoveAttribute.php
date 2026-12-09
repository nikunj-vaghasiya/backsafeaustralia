<?php
declare(strict_types=1);

namespace Digital\JsonLd\Setup\Patch\Data;

use Magento\Catalog\Model\Category;
use Magento\Catalog\Setup\CategorySetupFactory;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

class RemoveAttribute implements DataPatchInterface
{
    public function __construct(
        private ModuleDataSetupInterface $setup,
        private CategorySetupFactory $categorySetupFactory
    ) {}

    public function apply(): self
    {
        $this->setup->getConnection()->startSetup();
        $categorySetup = $this->categorySetupFactory->create(['setup' => $this->setup]);
        $categorySetup->removeAttribute(Category::ENTITY, 'json_ld_schema');
        $this->setup->getConnection()->endSetup();
        return $this;
    }

    public static function getDependencies(): array
    {
        return [AddCategoryJsonLdAttribute::class];
    }

    public function getAliases(): array { return []; }
}