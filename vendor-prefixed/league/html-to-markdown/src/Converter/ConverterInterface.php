<?php

declare(strict_types=1);

namespace LLMark\Vendor\League\HTMLToMarkdown\Converter;

use LLMark\Vendor\League\HTMLToMarkdown\ElementInterface;

interface ConverterInterface
{
    public function convert(ElementInterface $element): string;

    /**
     * @return string[]
     */
    public function getSupportedTags(): array;
}
