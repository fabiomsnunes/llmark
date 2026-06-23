<?php

declare (strict_types=1);
namespace Tokenwise\Vendor\League\HTMLToMarkdown;

interface ConfigurationAwareInterface
{
    public function setConfig(Configuration $config): void;
}
