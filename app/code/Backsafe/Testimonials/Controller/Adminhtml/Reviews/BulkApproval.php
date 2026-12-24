<?php
declare(strict_types=1);
namespace Backsafe\Testimonials\Controller\Adminhtml\Reviews;
use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\ResourceConnection;
use Backsafe\Testimonials\Model\Settings;

class BulkApproval extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Backsafe_Testimonials::manage';
    public function __construct(Action\Context $context, private ResourceConnection $resource, private Settings $settings) { parent::__construct($context); }
    public function execute()
    {
        try {
            $ids = array_values(array_filter((array)$this->getRequest()->getParam('review_ids', []), static fn($x) => is_string($x) && preg_match('/^[A-Za-z0-9_-]{1,128}$/D', $x)));
            if (!$ids) { throw new \RuntimeException('Select at least one review.'); }
            $mode = (string)$this->getRequest()->getParam('approval_action');
            if (!in_array($mode,['approve','revoke'],true)) { throw new \RuntimeException('Choose an approval action.'); }
            $db = $this->resource->getConnection();
            $db->update($this->resource->getTableName('backsafe_testimonial'), ['approved'=>(int)($mode==='approve')], ['review_id IN (?)'=>$ids]);
            $this->settings->clearPages();
            $this->messageManager->addSuccessMessage(__('Review publication approvals updated. Page mapping approvals are unchanged.'));
        } catch (\Throwable $e) { $this->messageManager->addErrorMessage(__('Could not update approvals: %1', $e->getMessage())); }
        return $this->resultRedirectFactory->create()->setPath('*/*/index');
    }
}
