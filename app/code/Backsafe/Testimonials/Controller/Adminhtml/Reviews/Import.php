<?php
declare(strict_types=1);
namespace Backsafe\Testimonials\Controller\Adminhtml\Reviews;
use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Backsafe\Testimonials\Model\Repository;
use Backsafe\Testimonials\Model\Settings;
use Backsafe\Testimonials\Model\CsvUpload;
class Import extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Backsafe_Testimonials::manage';
    public function __construct(Action\Context $context, private Repository $repo, private Settings $settings, private CsvUpload $csv) { parent::__construct($context); }
    public function execute()
    {
        try {
            $r = $this->getRequest();
            $files = $r->getFiles();
            $file = $files['csv'] ?? null;
            if ($r->getParam('kind') === 'inventory') {
                $rows = $this->csv->read($file, ['review_id','source','reviewer','title','review_text','rating','review_date','source_url','profile_url','image_urls','tags','consent']);
                $count = $this->repo->importInventory($rows);
                $this->messageManager->addSuccessMessage(__('Imported %1 new inventory records. Existing records were not overwritten.', $count));
            } elseif ($r->getParam('kind') === 'mapping') {
                $rows = $this->csv->read($file, ['page_type','page_key','review_id','approval_status']);
                $result = $this->repo->importMappings($rows);
                $this->messageManager->addSuccessMessage(__('Processed %1 mappings.', $result['count']));
                foreach ($result['errors'] as $error) { $this->messageManager->addWarningMessage(__($error)); }
            } else { throw new \RuntimeException('Unknown import type.'); }
            $this->settings->clearPages();
        } catch (\Throwable $e) { $this->messageManager->addErrorMessage(__('Import could not complete: %1', $e->getMessage())); }
        return $this->resultRedirectFactory->create()->setPath('*/*/index');
    }
}
