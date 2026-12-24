<?php
declare(strict_types=1);
namespace Backsafe\Testimonials\Block;
use Magento\Framework\View\Element\Template;
use Magento\Framework\Registry;
use Backsafe\Testimonials\Model\Repository;
use Backsafe\Testimonials\Model\Settings;

class Carousel extends Template
{
    private ?array $result = null;
    public function __construct(Template\Context $context, private Registry $registry, private Repository $repo, private Settings $settings, array $data=[]) { parent::__construct($context,$data); }

    public function reviews(): array
    {
        if ($this->result !== null) { return $this->result; }
        if (!$this->settings->enabled()) { return $this->result = []; }
        $action = $this->getRequest()->getFullActionName();
        if ($action === 'cms_index_index') {
            return $this->result = $this->settings->homepage() ? $this->repo->eligible() : [];
        }
        if ($action === 'catalog_product_view') {
            $entity = $this->registry->registry('current_product');
            if (!$entity || !$entity->getSku()) { return $this->result = []; }
            $rows = $this->repo->eligible('product',(string)$entity->getSku());
        } elseif ($action === 'catalog_category_view') {
            $entity = $this->registry->registry('current_category');
            if (!$entity || !$entity->getId()) { return $this->result = []; }
            $rows = $this->repo->eligible('category',(string)$entity->getId());
        } else { return $this->result = []; }
        // Fallback means no eligible approved mapped review, not merely zero mapping rows.
        return $this->result = $rows ?: ($this->settings->fallback() ? $this->repo->eligible() : []);
    }
}
