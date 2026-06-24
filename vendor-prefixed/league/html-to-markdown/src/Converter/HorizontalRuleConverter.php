<?php

declare(strict_types=1);

namespace Tokenwise\Vendor\League\HTMLToMarkdown\Converter;

use Tokenwise\Vendor\League\HTMLToMarkdown\ElementInterface;

class HorizontalRuleConverter implements ConverterInterface
{
    public function convert(ElementInterface $element): string
    {
        return "---\n\n";
    }

    /**
     * @return string[]
     */
    public function getSupportedTags(): array
    {
        return ['hr'];
    }
}
