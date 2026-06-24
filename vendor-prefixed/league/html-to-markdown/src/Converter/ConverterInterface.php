<?php

declare(strict_types=1);

namespace Tokenwise\Vendor\League\HTMLToMarkdown\Converter;

use Tokenwise\Vendor\League\HTMLToMarkdown\ElementInterface;

interface ConverterInterface
{
    public function convert(ElementInterface $element): string;

    /**
     * @return string[]
     */
    public function getSupportedTags(): array;
}
