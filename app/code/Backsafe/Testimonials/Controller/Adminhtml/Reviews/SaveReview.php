<?php
declare(strict_types=1);
namespace Backsafe\Testimonials\Controller\Adminhtml\Reviews;
use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Backsafe\Testimonials\Model\Repository;
use Backsafe\Testimonials\Model\Settings;
class SaveReview extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Backsafe_Testimonials::manage';
    public function __construct(Action\Context $context, private Repository $repo, private Settings $settings) { parent::__construct($context); }
    public function execute()
    {
        $r = $this->getRequest(); $id = (string)$r->getParam('review_id');
        try {
            $this->repo->saveReview($id,(bool)$r->getParam('approved'),(array)$r->getParam('products',[]),(array)$r->getParam('categories',[]),(bool)$r->getParam('approve_mappings'));
            $this->settings->clearPages();
            $this->messageManager->addSuccessMessage(__('Review and page assignments saved.'));
        } catch (\Throwable $e) { $this->messageManager->addErrorMessage(__('Could not save review: %1', $e->getMessage())); }
        return $this->resultRedirectFactory->create()->setPath('*/*/index',['review_id'=>$id]);
    }
}
