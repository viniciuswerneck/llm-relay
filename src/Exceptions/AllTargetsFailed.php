<?php

namespace Werneck\LlmRelay\Exceptions;

use RuntimeException;
use Werneck\LlmRelay\Attempt;

class AllTargetsFailed extends RuntimeException
{
    /**
     * @param  Attempt[]  $attempts
     */
    public function __construct(public readonly string $profile, public readonly array $attempts)
    {
        $summary = implode('; ', array_map(
            fn (Attempt $a) => $a->target->label().' => '.$a->status.($a->error ? " ({$a->error})" : ''),
            $attempts,
        ));

        parent::__construct("Every target of profile [{$profile}] failed. {$summary}");
    }
}
