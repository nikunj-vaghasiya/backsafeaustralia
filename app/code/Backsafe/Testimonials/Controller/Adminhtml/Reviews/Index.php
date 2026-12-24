<?php
declare(strict_types=1);
namespace Backsafe\Testimonials\Controller\Adminhtml\Reviews;
use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\View\Result\PageFactory;
class Index extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Backsafe_Testimonials::manage';
    public function __construct(Action\Context $context, private PageFactory $pageFactory) { parent::__construct($context); }
    public function execute()
    {
        $page = $this->pageFactory->create();
        $page->setActiveMenu(self::ADMIN_RESOURCE);
        $page->getConfig()->getTitle()->prepend(__('Backsafe Testimonials'));
        return $page;
    }
}
