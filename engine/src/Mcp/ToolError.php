<?php

declare(strict_types=1);

namespace Kit\Mcp;

/**
 * A tool call that was refused or failed: it becomes a tool result with isError true (the model can read it and try
 * again), never a JSON-RPC error.
 */
final class ToolError extends \RuntimeException
{
    /** @param array<string,mixed> $extra more fields of the "error" object (for example the live run id) */
    public function __construct(public readonly string $errorCode, string $message, public readonly array $extra = [])
    {
        parent::__construct($message);
    }
}
