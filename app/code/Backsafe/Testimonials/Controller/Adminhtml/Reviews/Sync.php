<?php
declare(strict_types=1);
namespace Backsafe\Testimonials\Controller\Adminhtml\Reviews;
use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Backsafe\Testimonials\Model\Sync as SyncService;
use Backsafe\Testimonials\Model\Settings;
use Psr\Log\LoggerInterface;
class Sync extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Backsafe_Testimonials::manage';
    public function __construct(Action\Context $context, private SyncService $sync, private Settings $settings, private LoggerInterface $logger) { parent::__construct($context); }
    public function execute()
    {
        try {
            $r = $this->sync->run((bool)$this->getRequest()->getParam('allow_missing'));
            $this->messageManager->addSuccessMessage(__('Received: %1. New: %2. Changed (approval reset): %3. Hidden: %4.', $r['received'],$r['new'],$r['changed'],$r['hidden']));
            $this->settings->clearPages();
        } catch (\Throwable $e) {
            $this->logger->error('Backsafe review sync: ' . $e->getMessage());
            $this->messageManager->addErrorMessage(__('Sync could not complete: %1', $e->getMessage()));
        }
        return $this->resultRedirectFactory->create()->setPath('*/*/index');
    }
}
