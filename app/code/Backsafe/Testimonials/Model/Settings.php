<?php
declare(strict_types=1);
namespace Backsafe\Testimonials\Model;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\App\Cache\TypeListInterface;

final class Settings
{
    private const PREFIX = 'backsafe_testimonials/display/';
    public function __construct(
        private ScopeConfigInterface $config,
        private WriterInterface $writer,
        private TypeListInterface $cache
    ) {}
    public function enabled(): bool { return $this->config->isSetFlag(self::PREFIX . 'enabled'); }
    public function homepage(): bool { return $this->config->isSetFlag(self::PREFIX . 'home_enabled'); }
    public function fallback(): bool { return $this->config->isSetFlag(self::PREFIX . 'fallback'); }
    public function save(bool $enabled, bool $homepage, bool $fallback): void
    {
        foreach (['enabled'=>$enabled,'home_enabled'=>$homepage,'fallback'=>$fallback] as $key=>$value) {
            $this->writer->save(self::PREFIX . $key, (string)(int)$value);
        }
        $this->cache->cleanType('config');
        $this->clearPages();
    }
    public function clearPages(): void
    {
        $this->cache->cleanType('block_html');
        $this->cache->cleanType('full_page');
    }
}
