<?php
declare(strict_types=1);
namespace Backsafe\Testimonials\Controller\Adminhtml\Reviews;
use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Backsafe\Testimonials\Model\Settings;
class SaveSettings extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Backsafe_Testimonials::manage';
    public function __construct(Action\Context $context, private Settings $settings) { parent::__construct($context); }
    public function execute()
    {
        try {
            $r = $this->getRequest();
            $this->settings->save((bool)$r->getParam('enabled'),(bool)$r->getParam('home_enabled'),(bool)$r->getParam('fallback'));
            $this->messageManager->addSuccessMessage(__('Display settings saved.'));
        } catch (\Throwable $e) { $this->messageManager->addErrorMessage(__('Could not save settings: %1', $e->getMessage())); }
        return $this->resultRedirectFactory->create()->setPath('*/*/index');
    }
}
