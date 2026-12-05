<?php

namespace Werneck\LlmRelay;

/**
 * Estimates the cost of a call from a price table in US dollars
 * per 1 million tokens.
 */
class CostCalculator
{
    /**
     * @param  array<string, array{input: float, output: float}>  $prices
     */
    public function __construct(private array $prices = []) {}

    public function estimate(string $model, int $promptTokens, int $completionTokens): ?float
    {
        $price = $this->prices[$model] ?? null;

        if ($price === null) {
            return null;
        }

        return ($promptTokens * (float) $price['input'] + $completionTokens * (float) $price['output']) / 1_000_000;
    }
}
