<?php

namespace Werneck\LlmRelay\Exceptions;

use RuntimeException;

class BudgetExceeded extends RuntimeException
{
    public function __construct(public readonly float $spentUsd, public readonly float $limitUsd)
    {
        parent::__construct(sprintf(
            'Daily LLM budget reached: spent US$ %.4f of US$ %.4f.',
            $spentUsd,
            $limitUsd,
        ));
    }
}
