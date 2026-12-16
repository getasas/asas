<?php

declare(strict_types=1);

namespace Kit\Mcp;

/**
 * The Model Context Protocol over stdio, by hand: one JSON-RPC 2.0 message per line in, one per line out, nothing else
 * on the output stream (logs go to the log closure, which writes to stderr).
 *
 * It answers both kinds of client the specification describes (docs/pieces/build-notes/kit-mcp.md has the sources):
 *
 * - a client that opens with `initialize` (revisions 2025-11-25 and 2025-06-18): the handshake, then
 *   `notifications/initialized`, `ping`, `tools/list`, `tools/call`;
 * - a client of revision 2026-07-28, which sends no handshake: every request carries its version and capabilities in
 *   `params._meta`; `server/discover` is answered, results carry `resultType`, and an unknown version is refused with
 *   error -32022 and the list of versions.
 *
 * The server keeps no state between requests: a run is named by its id in every call.
 *
 * Supported versions: only the three revisions above, the ones that were read. Older revisions (2025-03-26,
 * 2024-11-05) were not read, so they are not listed; a client that asks for one in `initialize` is answered with the
 * newest handshake revision and decides itself whether to go on.
 */
final class Server
{
    /** The revision without a handshake. */
    public const MODERN = '2026-07-28';

    /** The revisions with the `initialize` handshake this server speaks, newest first. */
    public const LEGACY = ['2025-11-25', '2025-06-18'];

    public const NAME = 'starter-kit';

    /** The longest line read: a plan is at most 1 MB of text, sent inside a JSON string. */
    public const MAX_LINE = 8388608;

    private const META_VERSION = 'io.modelcontextprotocol/protocolVersion';

    private const META_CAPABILITIES = 'io.modelcontextprotocol/clientCapabilities';

    private const META_SERVER = 'io.modelcontextprotocol/serverInfo';

    /** How long a client may keep the tool list (2026-07-28 caching hints): the list only changes with the kit. */
    private const TTL_MS = 300000;

    private const JSON = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR;

    public const INSTRUCTIONS = 'Asas creates a ready Laravel API project from a plan. Order of work: '
        .'catalog (what can be installed), write the plan as JSON, plan_check until it has no errors, preview, show the user what will be installed, '
        .'then create and poll run_status until the state is done, error, cancelled or lost. '
        .'Paths must be full paths inside the folders the user allowed when starting the server. '
        .'This server never edits a plan. An E_ACK error means an item carries legal weight: do not add it to "acknowledged" yourself; ask the user, who confirms it with the client.';

    /** @param \Closure(string): void $log */
    public function __construct(private readonly Tools $tools, private readonly string $version, private readonly \Closure $log)
    {
    }

    /**
     * Reads messages until the input ends (the client closed it: the signal to stop).
     *
     * @param  resource  $in
     * @param  resource  $out
     */
    public function serve($in, $out): void
    {
        while (($line = fgets($in)) !== false) {
            $reply = $this->handleLine($line);
            if ($reply !== null) {
                fwrite($out, $reply."\n");
                fflush($out);
            }
            $this->tools->tick();
        }
    }

    /** One line in, one line out (without the newline); null when nothing is answered (a notification, an empty line). */
    public function handleLine(string $line): ?string
    {
        $line = trim($line);
        if ($line === '') {
            return null;
        }
        if (strlen($line) > self::MAX_LINE) {
            return $this->error(null, RpcError::INVALID_REQUEST, 'The message is too long.');
        }
        try {
            $message = json_decode($line, false, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            return $this->error(null, RpcError::PARSE, 'Parse error: '.$e->getMessage());
        }
        if (is_array($message)) {
            return $this->error(null, RpcError::INVALID_REQUEST, 'Batches are not supported: send one message per line.');
        }
        if (! $message instanceof \stdClass) {
            return $this->error(null, RpcError::INVALID_REQUEST, 'A message must be a JSON object.');
        }
        if (! property_exists($message, 'method')) {
            if (property_exists($message, 'result') || property_exists($message, 'error')) {
                return null; // an answer: this server asks the client nothing
            }

            return $this->error(null, RpcError::INVALID_REQUEST, 'A message needs a "method".');
        }

        $hasId = property_exists($message, 'id');
        $id = $hasId ? $message->id : null;
        if ($hasId && ! is_string($id) && ! is_int($id)) {
            return $this->error(null, RpcError::INVALID_REQUEST, 'The "id" must be text or a whole number.');
        }
        if (($message->jsonrpc ?? null) !== '2.0' || ! is_string($message->method)) {
            return $hasId ? $this->error($id, RpcError::INVALID_REQUEST, 'Not a JSON-RPC 2.0 request.') : null;
        }
        if (! $hasId) {
            return null; // notifications/initialized, notifications/cancelled and any other: nothing to answer
        }

        try {
            $params = $message->params ?? new \stdClass();
            if (! $params instanceof \stdClass) {
                throw new RpcError(RpcError::INVALID_PARAMS, '"params" must be a JSON object.');
            }

            return $this->encode(['jsonrpc' => '2.0', 'id' => $id, 'result' => $this->dispatch($message->method, $params)]);
        } catch (RpcError $e) {
            return $this->error($id, $e->rpcCode, $e->getMessage(), $e->data);
        } catch (\Throwable $e) {
            ($this->log)($message->method.' failed: '.$e::class.': '.$e->getMessage().' at '.$e->getFile().':'.$e->getLine());

            return $this->error($id, RpcError::INTERNAL, 'Internal error: '.$e->getMessage());
        }
    }

    /** @return array<string,mixed>|\stdClass the result object */
    private function dispatch(string $method, \stdClass $params): array|\stdClass
    {
        if ($method === 'initialize') {
            return $this->initialize($params);
        }

        $modern = $this->modern($method, $params);
        $result = match ($method) {
            'ping' => [],
            'server/discover' => [
                'supportedVersions' => array_merge([self::MODERN], self::LEGACY),
                'capabilities' => $this->capabilities(),
                'instructions' => self::INSTRUCTIONS,
                'ttlMs' => self::TTL_MS,
                'cacheScope' => 'public',
            ],
            'tools/list' => ['tools' => $this->tools->definitions()] + ($modern ? ['ttlMs' => self::TTL_MS, 'cacheScope' => 'public'] : []),
            'tools/call' => $this->callTool($params),
            default => throw new RpcError(RpcError::METHOD_NOT_FOUND, 'Method not found: '.$method),
        };
        if ($modern) {
            $result = ['resultType' => 'complete'] + $result + ['_meta' => [self::META_SERVER => $this->serverInfo()]];
        }

        return $result === [] ? new \stdClass() : $result;
    }

    /** The handshake of the revisions before 2026-07-28: the client's version when this server speaks it, else its newest. */
    private function initialize(\stdClass $params): array
    {
        $requested = $params->protocolVersion ?? null;
        if (! is_string($requested)) {
            throw new RpcError(RpcError::INVALID_PARAMS, 'initialize needs "protocolVersion". This server speaks '.implode(', ', array_merge([self::MODERN], self::LEGACY)).'.');
        }

        return [
            'protocolVersion' => in_array($requested, self::LEGACY, true) ? $requested : self::LEGACY[0],
            'capabilities' => $this->capabilities(),
            'serverInfo' => $this->serverInfo(),
            'instructions' => self::INSTRUCTIONS,
        ];
    }

    /**
     * Whether the request is of the revision without a handshake: it names its version in params._meta. Such a request
     * must name a version this server speaks that way and carry the client capabilities.
     */
    private function modern(string $method, \stdClass $params): bool
    {
        $meta = $params->_meta ?? null;
        $has = $meta instanceof \stdClass && property_exists($meta, self::META_VERSION);
        if (! $has) {
            if ($method === 'server/discover') {
                throw new RpcError(RpcError::INVALID_PARAMS, 'server/discover needs params._meta with "'.self::META_VERSION.'" and "'.self::META_CAPABILITIES.'".');
            }

            return false;
        }
        $version = $meta->{self::META_VERSION};
        if ($version !== self::MODERN) {
            throw new RpcError(RpcError::UNSUPPORTED_VERSION, 'Unsupported protocol version', [
                'supported' => array_merge([self::MODERN], self::LEGACY),
                'requested' => is_string($version) ? $version : '',
            ]);
        }
        if (! ($meta->{self::META_CAPABILITIES} ?? null) instanceof \stdClass) {
            throw new RpcError(RpcError::INVALID_PARAMS, 'The request needs params._meta "'.self::META_CAPABILITIES.'" (an object).');
        }

        return true;
    }

    private function callTool(\stdClass $params): array
    {
        $name = $params->name ?? null;
        if (! is_string($name) || ! $this->tools->has($name)) {
            throw new RpcError(RpcError::INVALID_PARAMS, 'Unknown tool: '.(is_string($name) ? $name : '(no name)'));
        }
        $arguments = $params->arguments ?? new \stdClass();
        if (! $arguments instanceof \stdClass) {
            throw new RpcError(RpcError::INVALID_PARAMS, 'The tool "arguments" must be a JSON object.');
        }

        [$data, $isError] = $this->tools->call($name, $arguments);
        if (is_array($data) && $data === []) {
            $data = new \stdClass();
        }

        return [
            'content' => [['type' => 'text', 'text' => json_encode($data, self::JSON)]],
            'structuredContent' => $data,
            'isError' => $isError,
        ];
    }

    private function capabilities(): array
    {
        return ['tools' => new \stdClass()];
    }

    private function serverInfo(): array
    {
        return ['name' => self::NAME, 'title' => 'Asas', 'version' => $this->version];
    }

    private function error(string|int|null $id, int $code, string $message, mixed $data = null): string
    {
        $error = ['code' => $code, 'message' => $message];
        if ($data !== null) {
            $error['data'] = $data;
        }

        return $this->encode(['jsonrpc' => '2.0', 'id' => $id, 'error' => $error]);
    }

    /** One message as one line: json_encode without pretty print never writes a raw newline. */
    private function encode(array $message): string
    {
        return json_encode($message, self::JSON);
    }
}
