<?php
declare(strict_types=1);
namespace Del001\TranslationManager\Model;
final class Scope
{
    public function __construct(public int $storeId, public string $locale, public int $themeId, public string $area = 'frontend')
    {
        if ($storeId < 0 || $themeId < 1 || !preg_match('/^[a-z]{2,3}(?:_[A-Z][a-z]{3})?_(?:[A-Z]{2}|[0-9]{3})(?:_[A-Za-z0-9]+)?$/D', $locale)
            || !in_array($area, ['frontend', 'adminhtml'], true) || ($area==='adminhtml' && $storeId!==0) || ($area==='frontend' && $storeId===0)) {
            throw new \InvalidArgumentException('Invalid translation scope.');
        }
    }
    public function hash(): string { return hash('sha256', json_encode($this->toArray(), JSON_THROW_ON_ERROR)); }
    public function toArray(): array { return ['store_id'=>$this->storeId, 'locale'=>$this->locale, 'theme_id'=>$this->themeId, 'area'=>$this->area]; }
    public static function fromArray(array $a): self { return new self((int)$a['store_id'], (string)$a['locale'], (int)$a['theme_id'], (string)$a['area']); }
}
