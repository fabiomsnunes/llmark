<?php

declare (strict_types=1);
namespace Tokenwise\Vendor\League\HTMLToMarkdown;

interface PreConverterInterface
{
    public function preConvert(ElementInterface $element): void;
}
