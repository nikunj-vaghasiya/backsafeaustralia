<?php
declare(strict_types=1);
namespace Backsafe\Testimonials\Block\Adminhtml;
use Magento\Backend\Block\Template;
use Backsafe\Testimonials\Model\Repository;
use Backsafe\Testimonials\Model\Options;
use Backsafe\Testimonials\Model\Settings;

class Manage extends Template
{
    public function __construct(Template\Context $context, private Repository $repo, private Options $options, private Settings $settings, array $data=[]) { parent::__construct($context,$data); }
    public function rows(): array { return $this->repo->all(); }
    public function selected(): ?array { return $this->repo->find((string)$this->getRequest()->getParam('review_id','')); }
    public function assignments(string $id): array { return $this->repo->mappings($id); }
    public function productOptions(): array { return $this->options->productOptions(); }
    public function categoryOptions(): array { return $this->options->categoryOptions(); }
    public function settings(): Settings { return $this->settings; }
    public function postUrl(string $action): string { return $this->getUrl('backsafe_testimonials/reviews/' . $action); }
    // The parent block already owns $formKey; redeclaring it here is a PHP fatal error.
    public function formKey(): string { return $this->getFormKey(); }
}
