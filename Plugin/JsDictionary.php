<?php
declare(strict_types=1);
namespace Del001\TranslationManager\Plugin;
/** js-translation.json is a static file shared by Store Views: an override written there would outlive its removal. */
class JsDictionary
{
    public function __construct(private Translate $runtime) {}
    public function aroundGetData(\Magento\Translation\Model\Js\DataProviderInterface $subject, callable $proceed, $themePath)
    { return $this->runtime->withoutOverrides(static fn()=>$proceed($themePath)); }
}
