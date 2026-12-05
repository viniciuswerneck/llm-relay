<?php

namespace Werneck\LlmRelay\Facades;

use Illuminate\Support\Facades\Facade;
use Werneck\LlmRelay\Relay;
use Werneck\LlmRelay\RelayResponse;

/**
 * @method static RelayResponse chat(array|string $messages, ?string $profile = null, array $options = [])
 * @method static \Werneck\LlmRelay\Stats stats()
 *
 * @see Relay
 */
class LlmRelay extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return Relay::class;
    }
}
