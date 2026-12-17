<?php

declare(strict_types=1);

use TwigCsFixer\Config\Config;
use TwigCsFixer\Ruleset\Ruleset;
use TwigCsFixer\Standard\Twig;

return (new Config())->setRuleset((new Ruleset())->addStandard(new Twig()));
