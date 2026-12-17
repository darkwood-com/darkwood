<?php

declare(strict_types=1);
use PhpCsFixer\Config;

return (new Config())->setRules([
    'full_opening_tag' => true,
    'lowercase_keywords' => true,
    'no_extra_blank_lines' => true,
    'no_trailing_whitespace' => true,
    'no_trailing_whitespace_in_comment' => true,
    'no_unused_imports' => true,
    'single_blank_line_at_eof' => true,
]);
