<?php

declare(strict_types=1);

namespace Kit\Mcp;

/** A JSON-RPC error answer: the message itself is wrong (unknown method, unknown tool, bad params, bad version). */
final class RpcError extends \RuntimeException
{
    public const PARSE = -32700;

    public const INVALID_REQUEST = -32600;

    public const METHOD_NOT_FOUND = -32601;

    public const INVALID_PARAMS = -32602;

    public const INTERNAL = -32603;

    /** UnsupportedProtocolVersion of the 2026-07-28 revision. */
    public const UNSUPPORTED_VERSION = -32022;

    public function __construct(public readonly int $rpcCode, string $message, public readonly mixed $data = null)
    {
        parent::__construct($message);
    }
}
