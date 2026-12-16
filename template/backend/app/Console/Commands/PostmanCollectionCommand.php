<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Auth\GenericUser;
use Illuminate\Console\Command;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Str;
use App\Support\Postman\InlineRuleReader;

/**
 * Generates a detailed Postman collection with full payloads, query params,
 * filter examples, and pagination params for every endpoint.
 */
class PostmanCollectionCommand extends Command
{
    protected $signature = 'postman:generate
                            {--output= : Output file path, from the app folder (default: the one ../.docs/*.postman_collection.json, else ../.docs/postman-collection.json)}
                            {--name=API : Collection name}
                            {--overlay=../.docs/postman-overlay.json : Hand-written fixes applied on every run}';

    /** @var array<string, array<string, mixed>> overlay entries by "METHOD uri" */
    private array $overlay = [];

    /** @var list<string> */
    private array $overlayUsed = [];

    private ?InlineRuleReader $inlineReader = null;

    /** @var array<string, array{rules: array<string, string>, complete: bool, source: string}|null> */
    private array $inlineCache = [];

    /** @var array{0: string, 1: string}|null */
    private ?array $phoneSample = null;

    protected $description = 'Generate a detailed Postman collection with full payloads and filter params';

    private const DEFAULT_HEADERS = [
        ['key' => 'Accept', 'value' => 'application/json'],
        ['key' => 'Content-Type', 'value' => 'application/json'],
        ['key' => 'Accept-Language', 'value' => '{{locale}}'],
    ];

    private const AUTH_HEADER = ['key' => 'Authorization', 'value' => 'Bearer {{token}}'];

    public function handle(Router $router): int
    {
        $routes = collect($router->getRoutes()->getRoutes())
            ->filter(fn (Route $route) => Str::startsWith($route->uri(), 'api/v1'))
            ->values();

        if ($routes->isEmpty()) {
            $this->components->error('No API v1 routes found.');

            return self::FAILURE;
        }

        $outputPath = $this->resolveOutputPath();
        if ($outputPath === null) {
            return self::FAILURE;
        }

        $this->loadOverlay();
        $collection = $this->buildCollection($routes);
        $this->reportOverlay();
        $directory = dirname($outputPath);

        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        file_put_contents(
            $outputPath,
            json_encode($collection, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        );

        $this->components->info("Postman collection generated: {$outputPath}");
        $this->components->info("Routes exported: {$routes->count()}");

        return self::SUCCESS;
    }

    /**
     * The collection lives in the project .docs folder beside the app (../.docs from the app folder).
     * An explicit --output wins. Otherwise the one existing ../.docs/*.postman_collection.json is rewritten, so adding a
     * module never leaves a second collection behind. Several of them is an error: the command cannot know which is real.
     */
    private function resolveOutputPath(): ?string
    {
        $option = (string) $this->option('output');
        if ($option !== '') {
            return base_path($option);
        }

        $existing = glob(base_path('../.docs/*.postman_collection.json')) ?: [];
        if (count($existing) > 1) {
            $this->components->error('Several collections in ../.docs/ ('.implode(', ', array_map('basename', $existing)).'). Keep one, or pass --output=.');

            return null;
        }

        return $existing[0] ?? base_path('../.docs/postman-collection.json');
    }

    /**
     * Hand-written fixes live in the overlay file, never in the generated collection (it is rewritten on every run).
     * {"requests": {"POST api/v1/client/auth/login": {"body": {...}, "event": [...], "description": "...", "name": "..."}}}
     * `body` is an object (sent as raw JSON) or a full Postman body array; `event` sets the request's scripts.
     */
    private function loadOverlay(): void
    {
        $this->overlay = [];
        $path          = base_path((string) $this->option('overlay'));
        if (! is_file($path)) {
            return;
        }

        $data = json_decode((string) file_get_contents($path), true);
        if (! is_array($data) || ! is_array($data['requests'] ?? null)) {
            $this->components->warn('Overlay ignored: expected {"requests": {...}}.');

            return;
        }

        $this->overlay = $data['requests'];
    }

    private function reportOverlay(): void
    {
        foreach (array_diff(array_keys($this->overlay), $this->overlayUsed) as $stale) {
            $this->components->warn("Overlay key matches no route (renamed or removed?): {$stale}");
        }
        if ($this->overlay !== []) {
            $this->components->info(count($this->overlayUsed).' overlay entries applied.');
        }
    }

    private function applyOverlayToItem(array $item, string $method, string $uri): array
    {
        $key = "{$method} {$uri}";
        if (! isset($this->overlay[$key])) {
            return $item;
        }
        $this->overlayUsed[] = $key;
        $fix                 = $this->overlay[$key];

        if (isset($fix['name'])) {
            $item['name'] = (string) $fix['name'];
        }
        if (isset($fix['description'])) {
            $item['request']['description'] = (string) $fix['description'];
        }
        if (isset($fix['body'])) {
            $body                    = $fix['body'];
            $item['request']['body'] = is_array($body) && isset($body['mode']) ? $body : [
                'mode'    => 'raw',
                'raw'     => json_encode($body, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                'options' => ['raw' => ['language' => 'json']],
            ];
        }
        if (isset($fix['event'])) {
            $item['event'] = $fix['event'];
        }

        return $item;
    }

    private function buildCollection($routes): array
    {
        $collectionName = $this->option('name');

        return [
            'info' => [
                'name'        => $collectionName,
                '_postman_id' => Str::uuid()->toString(),
                'description' => "Auto-generated API documentation. Do not edit by hand: put fixes in .docs/postman-overlay.json.\nGenerated: ".now()->toDateTimeString(),
                'schema'      => 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
            ],
            'variable' => $this->getVariables(),
            'auth'     => ['type' => 'bearer', 'bearer' => [['key' => 'token', 'value' => '{{token}}', 'type' => 'string']]],
            'item'     => $this->organizeIntoFolders($routes),
        ];
    }

    private function organizeIntoFolders($routes): array
    {
        $folders = [];

        foreach ($routes as $route) {
            $folderPath      = $this->resolveFolderPathWithAuth($route);
            $item            = $this->buildRequestItem($route);
            $key             = implode('/', $folderPath);
            $folders[$key][] = $item;
        }

        return $this->formatFolders($folders);
    }

    private function resolveFolderPath(string $uri): array
    {
        $parts = explode('/', str_replace('api/v1/', '', $uri));

        $context = match ($parts[0] ?? '') {
            'admin'  => 'Admin',
            'client' => 'Client',
            default  => 'Shared',
        };

        if ($context === 'Shared') {
            return [$context, ucfirst($parts[0] ?? 'General')];
        }

        return [$context, ucfirst(str_replace('-', ' ', $parts[1] ?? 'General'))];
    }

    /**
     * Resolve the collection area from route ownership and authentication.
     *
     * Route names are authoritative for Admin and Shared ownership. Client
     * routes are split into Guest and Client using authentication middleware.
     */
    private function resolveFolderPathWithAuth(Route $route): array
    {
        $uri    = $route->uri();
        $parts  = explode('/', str_replace('api/v1/', '', $uri));
        $prefix = $parts[0]         ?? '';
        $name   = $route->getName() ?? '';

        if (Str::startsWith($name, 'admin.')) {
            $resource = $this->resourceFolderName($parts[1] ?? 'General');

            return ['Admin', $this->resolveDomainFolder($resource), $resource];
        }

        if (Str::startsWith($name, 'shared.')) {
            $resource = $this->resourceFolderName($parts[0] ?? 'General');

            if ($resource === 'Media') {
                return ['Shared', 'Media'];
            }

            return ['Shared', $this->resolveDomainFolder($resource), $resource];
        }

        # Keep unnamed/root endpoints in Shared unless they belong to Client.
        if ($prefix !== 'client') {
            $resource = $this->resourceFolderName($prefix);

            return ['Shared', $this->resolveDomainFolder($resource), $resource];
        }

        # Client routes are split into public Guest and authenticated Client.
        $resource = $this->resourceFolderName($parts[1] ?? 'General');
        $context  = $this->isProtectedRoute($route) ? 'Client' : 'Guest';

        return [$context, $this->resolveDomainFolder($resource), $resource];
    }

    private function resourceFolderName(string $resource): string
    {
        return ucfirst(str_replace('-', ' ', $resource));
    }

    private function resolveDomainFolder(string $resource): string
    {
        return match (strtolower($resource)) {
            'countries', 'regions', 'cities', 'districts', 'shipping zones'            => 'Geo',
            'faqs', 'pages', 'sliders', 'categories'                                   => 'Content',
            'users', 'supervisors', 'roles', 'permissions'                             => 'Access',
            'auth', 'profile', 'addresses'                                             => 'Account',
            'notifications', 'contact messages'                                        => 'Communication',
            'search'                                                                   => 'Search',
            'upload'                                                                   => 'Media',
            'contact'                                                                  => 'Communication',
            'settings', 'feature flags', 'audit logs', 'dashboard', 'config', 'health' => 'System',
            default                                                                    => 'General',
        };
    }

    private function formatFolders(array $folders): array
    {
        $tree = [];
        foreach ($folders as $path => $items) {
            $node = &$tree;
            foreach (explode('/', $path) as $part) {
                $node[$part] ??= ['items' => [], 'children' => []];
                $current = &$node[$part];
                $node    = &$current['children'];
            }

            $current['items'] = array_merge($current['items'], $items);
        }

        return $this->renderFolderTree($tree);
    }

    private function renderFolderTree(array $tree): array
    {
        $folders = [];

        foreach ($tree as $name => $node) {
            $items = $this->renderFolderTree($node['children']);
            $items = array_merge($items, $node['items']);

            $folders[] = [
                'name' => $name,
                'item' => $items,
            ];
        }

        return $folders;
    }

    private function buildRequestItem(Route $route): array
    {
        $methods     = collect($route->methods())->reject(fn ($m) => $m === 'HEAD')->values()->all();
        $method      = $methods[0] ?? 'GET';
        $uri         = $route->uri();
        $name        = $this->buildRequestName($route);
        $isProtected = $this->isProtectedRoute($route);

        $headers = self::DEFAULT_HEADERS;
        if ($isProtected) {
            $headers[] = self::AUTH_HEADER;
        }

        $body = in_array($method, ['POST', 'PUT', 'PATCH']) ? $this->buildBody($route) : null;
        if (($body['mode'] ?? null) === 'formdata') {
            $headers = collect($headers)
                ->reject(fn (array $header): bool => $header['key'] === 'Content-Type')
                ->values()
                ->all();
        }

        $item = [
            'name'    => $name,
            'request' => [
                'method'      => $method,
                'header'      => $headers,
                'url'         => $this->buildUrl($uri, $method, $route),
                'description' => $this->buildDescription($route),
            ],
        ];

        if ($body !== null) {
            $item['request']['body'] = $body;
        }

        return $this->applyOverlayToItem($item, $method, $uri);
    }

    private function buildRequestName(Route $route): string
    {
        $name = $route->getName();
        if (! $name) {
            $method = collect($route->methods())->reject(fn ($m) => $m === 'HEAD')->first();

            return strtoupper($method).' '.$route->uri();
        }

        $parts  = explode('.', $name);
        $action = end($parts);

        return match ($action) {
            'index'             => 'List All',
            'view', 'show'      => 'Show Details',
            'create', 'store'   => 'Create New',
            'update'            => 'Update',
            'delete', 'destroy' => 'Delete',
            'toggle'            => 'Toggle Status',
            default             => Str::title(str_replace(['.', '-', '_'], ' ', $action)),
        };
    }

    private function buildUrl(string $uri, string $method, Route $route): array
    {
        $path     = preg_replace('/\{(\w+)\??\}/', ':$1', $uri);
        $segments = explode('/', $path);

        $variables = [];
        preg_match_all('/\{(\w+)\??\}/', $uri, $matches);
        foreach ($matches[1] ?? [] as $param) {
            $variables[] = ['key' => $param, 'value' => '1', 'description' => ucfirst($param).' ID'];
        }

        $url = [
            'raw'  => "{{base_url}}/{$path}",
            'host' => ['{{base_url}}'],
            'path' => $segments,
        ];

        if (! empty($variables)) {
            $url['variable'] = $variables;
        }

        # Query params: the list parameters of an index route and every field the route validates (a GET has no body).
        $query = $this->queryParams($route, $method);
        if ($query !== []) {
            $url['query'] = $query;
            $url['raw'] .= '?'.collect($query)->map(fn ($q) => $q['key'].'='.$q['value'])->implode('&');
        }

        return $url;
    }

    /** @return array<int, array<string, mixed>> */
    private function queryParams(Route $route, string $method): array
    {
        if ($method !== 'GET') {
            return [];
        }
        $params = $this->isIndexRoute($route) ? $this->getIndexQueryParams($route) : [];
        $keys   = array_column($params, 'key');
        foreach ($this->ruleQueryParams($route) as $param) {
            if (! in_array($param['key'], $keys, true)) {
                $params[] = $param;
            }
        }

        return $params;
    }

    /**
     * One query parameter for each field the route validates; a required one is switched on, the others are off.
     *
     * @return array<int, array<string, mixed>>
     */
    private function ruleQueryParams(Route $route): array
    {
        $rules      = $this->resolveValidationRules($route);
        $attributes = $rules === [] ? [] : $this->resolveValidationAttributes($route);
        $params     = [];
        foreach ($rules as $field => $rule) {
            if (Str::contains($field, '.')) {
                continue;
            }
            $isArray = Str::contains($rule, 'array');
            $value   = $isArray ? $this->guessValueFromRules($field, $rules[$field.'.*'] ?? 'integer') : $this->guessValueFromRules($field, $rule);
            $required = Str::contains($rule, 'required') && ! Str::contains($rule, ['sometimes', 'required_with', 'required_without', 'required_if', 'required_unless']);
            $params[] = [
                'key'         => $isArray ? $field.'[]' : $field,
                'value'       => is_bool($value) ? ($value ? 'true' : 'false') : (string) $value,
                'description' => ($attributes[$field] ?? $this->humanizeField($field)).' ('.($required ? 'required' : 'optional').'): '.$rule,
                'disabled'    => ! $required,
            ];
        }

        return $params;
    }

    private function isIndexRoute(Route $route): bool
    {
        $name   = $route->getName() ?? '';
        $method = collect($route->methods())->reject(fn ($m) => $m === 'HEAD')->first();

        # Standard index routes
        if (Str::endsWith($name, '.index') || Str::endsWith($name, '.list')) {
            return true;
        }

        # Client GET endpoints that support query params
        $queryableEndpoints = [
            'client.geo.countries', 'client.geo.regions', 'client.geo.cities', 'client.geo.districts',
            'client.content.faqs', 'client.content.sliders',
        ];

        return $method === 'GET' && in_array($name, $queryableEndpoints);
    }

    private function getIndexQueryParams(Route $route): array
    {
        $name = $route->getName() ?? '';

        # Base pagination + sorting params (always present on index)
        $params = [
            ['key' => 'page', 'value' => '1', 'description' => 'Page number', 'disabled' => false],
            ['key' => 'per_page', 'value' => '15', 'description' => 'Items per page (max: 100)', 'disabled' => true],
            ['key' => 'search', 'value' => '', 'description' => 'Search term (searches across searchable fields)', 'disabled' => true],
            ['key' => 'sort[created_at]', 'value' => 'desc', 'description' => 'Sort by field: asc or desc', 'disabled' => true],
            ['key' => 'paginate', 'value' => 'false', 'description' => 'Set to false to disable pagination', 'disabled' => true],
        ];

        # Entity-specific filters
        $filters = $this->getEntityFilters($name);
        foreach ($filters as $filter) {
            $params[] = $filter;
        }

        return $params;
    }

    private function getEntityFilters(string $routeName): array
    {
        if (Str::contains($routeName, 'countries')) {
            return [
                ['key' => 'filters[is_active]', 'value' => '1', 'description' => 'Filter by active status: 1 or 0', 'disabled' => true],
                ['key' => 'filters[continent]', 'value' => 'asia', 'description' => 'Filter by continent', 'disabled' => true],
            ];
        }

        if (Str::startsWith($routeName, ['admin.regions', 'admin.cities'])) {
            return [
                ['key' => 'filters[is_active]', 'value' => '1', 'description' => 'Filter by active status', 'disabled' => true],
                ['key' => 'filters[country_id]', 'value' => '1', 'description' => 'Filter by country ID', 'disabled' => true],
            ];
        }

        if (Str::startsWith($routeName, 'admin.districts')) {
            return [
                ['key' => 'filters[is_active]', 'value' => '1', 'description' => 'Filter by active status', 'disabled' => true],
                ['key' => 'filters[city_id]', 'value' => '1', 'description' => 'Filter by city ID', 'disabled' => true],
            ];
        }

        if (Str::contains($routeName, 'shipping-zones')) {
            return [
                ['key' => 'filters[is_active]', 'value' => '1', 'description' => 'Filter by active status', 'disabled' => true],
                ['key' => 'filters[country_id]', 'value' => '1', 'description' => 'Filter by country ID', 'disabled' => true],
            ];
        }

        if (Str::contains($routeName, 'users')) {
            return [
                ['key' => 'filters[is_active]', 'value' => '1', 'description' => 'Filter by active status', 'disabled' => true],
                ['key' => 'filters[user_type]', 'value' => 'client', 'description' => 'Filter by user type', 'disabled' => true],
                ['key' => 'from', 'value' => '2024-01-01', 'description' => 'Filter from date', 'disabled' => true],
                ['key' => 'to', 'value' => '2024-12-31', 'description' => 'Filter to date', 'disabled' => true],
            ];
        }

        if (Str::contains($routeName, 'roles')) {
            return [
                ['key' => 'filters[is_active]', 'value' => '1', 'description' => 'Filter by active status', 'disabled' => true],
            ];
        }

        if (Str::contains($routeName, 'audit-logs')) {
            return [
                ['key' => 'model', 'value' => 'App\\Models\\User', 'description' => 'Filter by model class', 'disabled' => true],
                ['key' => 'actor_id', 'value' => '1', 'description' => 'Filter by actor user ID', 'disabled' => true],
                ['key' => 'action', 'value' => 'created', 'description' => 'Filter by action: created, updated, deleted', 'disabled' => true],
                ['key' => 'from', 'value' => '2024-01-01', 'description' => 'Filter from date', 'disabled' => true],
                ['key' => 'to', 'value' => '2024-12-31', 'description' => 'Filter to date', 'disabled' => true],
            ];
        }

        if (Str::contains($routeName, 'contact-messages')) {
            return [
                ['key' => 'filters[is_read]', 'value' => '0', 'description' => 'Filter by read status: 0 or 1', 'disabled' => true],
            ];
        }

        # ── Client-side query params ─────────────────────────────────────────

        if (Str::contains($routeName, 'client.geo.countries')) {
            return [
                ['key' => 'filters[is_active]', 'value' => '1', 'description' => 'Only active countries', 'disabled' => true],
                ['key' => 'filters[continent]', 'value' => 'asia', 'description' => 'Filter by continent', 'disabled' => true],
            ];
        }

        if (Str::contains($routeName, ['client.geo.regions', 'client.geo.cities'])) {
            return [
                ['key' => 'country_id', 'value' => '1', 'description' => 'Filter by country ID', 'disabled' => false],
            ];
        }

        if (Str::contains($routeName, 'client.geo.districts')) {
            return [
                ['key' => 'city_id', 'value' => '1', 'description' => 'Filter by city ID', 'disabled' => false],
            ];
        }

        if (Str::contains($routeName, 'client.content')) {
            return []; // Content endpoints don't need extra filters
        }

        # Default: just is_active filter
        return [
            ['key' => 'filters[is_active]', 'value' => '1', 'description' => 'Filter by active status: 1 or 0', 'disabled' => true],
        ];
    }

    private function buildBody(Route $route): array
    {
        $definition = $this->getBodyDefinition($route);

        if ($definition['multipart']) {
            return [
                'mode'     => 'formdata',
                'formdata' => $definition['formdata'],
            ];
        }

        return [
            'mode'    => 'raw',
            'raw'     => json_encode($definition['example'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'options' => ['raw' => ['language' => 'json']],
        ];
    }

    private function getDetailedBody(Route $route): array
    {
        return $this->getBodyDefinition($route)['example'];
    }

    /**
     * @return array{example: array<string, mixed>, multipart: bool, formdata: array<int, array<string, mixed>>, rules: array<string, string>, attributes: array<string, string>, undetected: bool, incomplete: bool}
     */
    private function getBodyDefinition(Route $route): array
    {
        $rules      = $this->resolveValidationRules($route);
        $undetected = false;
        if ($rules !== []) {
            $example = $this->buildExampleFromRules($rules);
        } else {
            $example = $this->guessBody($route->getName() ?? '', $route->uri());
            if ($example === null) {
                $example    = [];
                $undetected = true;
            }
        }
        // A controller method may state its own example for rules the exporter cannot read (a list built at run time).
        $stated = $this->statedExample($route);
        if ($stated !== null) {
            $example    = $stated;
            $undetected = false;
        }
        $multipart = collect($rules)->contains(fn (string $rule): bool => $this->isMultipartRule($rule));

        return [
            'example'    => $example,
            'multipart'  => $multipart,
            'formdata'   => $multipart ? $this->buildFormData($rules) : [],
            'rules'      => $rules,
            'attributes' => $this->resolveValidationAttributes($route),
            'undetected' => $undetected,
            'incomplete' => $stated === null && $rules !== [] && ($this->inlineRules($route)['complete'] ?? true) === false,
        ];
    }

    /**
     * The example body a controller method states in its doc comment, one line: `@postman-body {"source_type":"booking"}`.
     * For rules whose allowed values are built at run time, which the exporter cannot read. Null when there is none.
     *
     * @return array<string, mixed>|null
     */
    private function statedExample(Route $route): ?array
    {
        $controller = $route->getAction()['controller'] ?? null;
        if (! is_string($controller)) {
            return null;
        }
        [$class, $method] = array_pad(explode('@', $controller, 2), 2, '__invoke');

        try {
            $doc = (new \ReflectionMethod($class, $method))->getDocComment();
        } catch (\Throwable) {
            return null;
        }
        if (! is_string($doc) || preg_match('/@postman-body\s+(\{.*\})\s*$/m', $doc, $found) !== 1) {
            return null;
        }
        $decoded = json_decode($found[1], true);

        return is_array($decoded) ? $decoded : null;
    }
    private function resolveFromFormRequest(Route $route): array
    {
        $rules = $this->resolveValidationRules($route);

        return $rules === [] ? [] : $this->buildExampleFromRules($rules);
    }

    private function buildBodyFromRules(string $requestClass): array
    {
        try {
            $request = new $requestClass;
            $rules   = method_exists($request, 'rules') ? $request->rules() : [];

            return $this->buildExampleFromRules($this->normalizeRules($rules));
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @return array<string, string>
     */
    private function resolveValidationRules(Route $route): array
    {
        $requestClass = $this->resolveFormRequestClass($route);

        if (! $requestClass) {
            return $this->inlineRules($route)['rules'] ?? [];
        }

        try {
            $request = $this->makeFormRequest($requestClass, $route);
            $rules   = $this->normalizeRules($request->rules());

            # Update endpoints validate only submitted CRUD fields.
            if (($route->getActionMethod() ?? '') === 'update') {
                $rules = collect($rules)
                    ->map(fn (string $rules): string => preg_replace('/(^|\|)required(?=\||$)/', '$1sometimes', $rules))
                    ->all();
            }

            return $rules;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * The rules a controller method writes inline, read from its source (no FormRequest class on the route).
     *
     * @return array{rules: array<string, string>, complete: bool, source: string}|null
     */
    private function inlineRules(Route $route): ?array
    {
        $key = $route->uri().'|'.implode(',', $route->methods());
        if (array_key_exists($key, $this->inlineCache)) {
            return $this->inlineCache[$key];
        }

        $controller = $route->getAction()['controller'] ?? null;
        $result     = null;
        if (is_string($controller) && Str::contains($controller, '@')) {
            [$class, $method] = explode('@', $controller, 2);
            $read = ($this->inlineReader ??= new InlineRuleReader)->read($class, $method);
            if ($read !== null) {
                $rules = $this->normalizeRules($read['rules']);
                if (($route->getActionMethod() ?? '') === 'update') {
                    $rules = array_map(fn (string $r): string => preg_replace('/(^|\|)required(?=\||$)/', '$1sometimes', $r), $rules);
                }
                $result = ['rules' => $rules, 'complete' => $read['complete'], 'source' => $class.'@'.$method];
            }
        } elseif (is_string($controller)) {
            $read = ($this->inlineReader ??= new InlineRuleReader)->read($controller, '__invoke');
            if ($read !== null) {
                $result = ['rules' => $this->normalizeRules($read['rules']), 'complete' => $read['complete'], 'source' => $controller.'@__invoke'];
            }
        }

        return $this->inlineCache[$key] = $result;
    }

    /** The controller method that handles the route, for the note on an endpoint whose rules cannot be read. */
    private function controllerSource(Route $route): string
    {
        $controller = $route->getAction()['controller'] ?? null;

        return is_string($controller) ? (Str::contains($controller, '@') ? $controller : $controller.'@__invoke') : 'its controller';
    }

    /**
     * Resolve display names declared by the request's attributes method.
     *
     * @return array<string, string>
     */
    private function resolveValidationAttributes(Route $route): array
    {
        $requestClass = $this->resolveFormRequestClass($route);

        if (! $requestClass) {
            return [];
        }

        try {
            $request = $this->makeFormRequest($requestClass, $route);

            return method_exists($request, 'attributes') ? $request->attributes() : [];
        } catch (\Throwable) {
            return [];
        }
    }

    private function resolveFormRequestClass(Route $route): ?string
    {
        $action     = $route->getAction();
        $controller = $action['controller'] ?? null;

        if (is_array($controller)) {
            $controllerClass = is_object($controller[0] ?? null)
                ? $controller[0]::class
                : ($controller[0] ?? null);
            $method = $controller[1] ?? null;
        } elseif (is_string($controller) && Str::contains($controller, '@')) {
            [$controllerClass, $method] = explode('@', $controller, 2);
        } else {
            $controllerClass = null;
            $method          = null;
        }

        if (! $controllerClass || ! $method) {
            return $this->resolveAdminRequestClass($controllerClass, $method);
        }

        try {
            $reflection = new \ReflectionMethod($controllerClass, $method);
            foreach ($reflection->getParameters() as $param) {
                $type = $param->getType();
                if ($type instanceof \ReflectionNamedType && ! $type->isBuiltin()) {
                    $className = $type->getName();
                    if (is_subclass_of($className, FormRequest::class)) {
                        return $className;
                    }
                }
            }
        } catch (\Throwable) {
        }

        return $this->resolveAdminRequestClass($controllerClass, $method);
    }

    private function resolveAdminRequestClass(?string $controllerClass, ?string $method): ?string
    {
        if (! $controllerClass) {
            return null;
        }

        try {
            # Config-driven CRUD controllers (the admin layer's BaseCRUDController) declare their request classes.
            if (property_exists($controllerClass, 'storeRequest') && property_exists($controllerClass, 'updateRequest')) {
                if (! in_array($method, ['store', 'update'], true)) {
                    return null;
                }

                $instance  = app($controllerClass);
                $reflector = new \ReflectionClass($instance);
                $property  = $method === 'update' ? 'updateRequest' : 'storeRequest';
                $prop      = $reflector->getProperty($property);
                $prop->setAccessible(true);
                $requestClass = $prop->getValue($instance);

                return $requestClass && class_exists($requestClass) ? $requestClass : null;
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }

    /**
     * Build a request instance with the route context required by dynamic rules.
     *
     * @param  class-string  $requestClass
     */
    private function makeFormRequest(string $requestClass, Route $route): FormRequest
    {
        $route      = clone $route;
        $parameters = array_fill_keys($route->parameterNames(), null);
        (new \ReflectionProperty(Route::class, 'parameters'))->setValue($route, $parameters);

        $request = new $requestClass;
        $request->setRouteResolver(fn (): Route => $route);
        # The configured user model when accounts is installed, a plain user otherwise.
        $userModel = (string) config('auth.providers.users.model');
        $request->setUserResolver(fn (): Authenticatable => class_exists($userModel) ? new $userModel(['id' => 1]) : new GenericUser(['id' => 1]));

        return $request;
    }

    /**
     * @param  array<string, mixed>  $rules
     * @return array<string, string>
     */
    private function normalizeRules(array $rules): array
    {
        $normalized = [];

        foreach ($rules as $field => $fieldRules) {
            $parts              = is_array($fieldRules) ? $fieldRules : [$fieldRules];
            $normalized[$field] = collect($parts)
                ->map(fn (mixed $rule): string => $this->stringifyRule($rule))
                ->filter()
                ->implode('|');
        }

        return $normalized;
    }

    private function stringifyRule(mixed $rule): string
    {
        if (is_string($rule)) {
            return $rule;
        }

        if (is_object($rule) && method_exists($rule, '__toString')) {
            return (string) $rule;
        }

        if (is_object($rule)) {
            return 'custom:'.class_basename($rule);
        }

        return is_scalar($rule) ? (string) $rule : '';
    }

    /**
     * @param  array<string, string>  $rules
     * @return array<string, mixed>
     */
    private function buildExampleFromRules(array $rules): array
    {
        $body = [];
        foreach ($this->exampleFields($rules) as $field => $ruleString) {
            $body[$field] = $this->guessValueFromRules($field, $ruleString);
            if (preg_match('/(^|\\|)confirmed(\\||:|$)/', $ruleString) === 1) {
                $body[$field.'_confirmation'] = $body[$field];
            }
        }

        return $this->nestDottedKeys($body);
    }

    /**
     * The fields an example body carries: the required ones, and the conditionally required ones (`required_without:phone`). An optional field with a made-up value can break a
     * request that works without it (a coupon code sent to an app with no coupons), so it is left out and the
     * description lists it. A body whose fields are all optional keeps them all, and a field inside an array
     * (`items.*.id`) follows the field it belongs to.
     *
     * @param  array<string, string>  $rules
     * @return array<string, string>
     */
    private function exampleFields(array $rules): array
    {
        $required = [];
        foreach ($rules as $field => $ruleString) {
            if (! str_contains($field, '.') && preg_match('/(^|\\|)required(_(if|unless|with|with_all|without|without_all))?(:|\\||$)/', $ruleString) === 1) {
                $required[$field] = true;
            }
        }
        if ($required === []) {
            return $rules;
        }

        return array_filter($rules, fn (string $ruleString, string $field): bool => isset($required[explode('.', $field)[0]]), ARRAY_FILTER_USE_BOTH);
    }
    /**
     * @param  array<string, string>  $rules
     * @return array<int, array<string, mixed>>
     */
    private function buildFormData(array $rules): array
    {
        return collect($rules)->map(function (string $ruleString, string $field): array {
            $key    = str_replace('.*', '.0', $field);
            $isFile = $this->isFileRule($ruleString);

            return [
                'key'         => $key,
                'type'        => $isFile ? 'file' : 'text',
                'src'         => $isFile ? '' : (string) $this->guessValueFromRules($field, $ruleString),
                'description' => $this->describeField($field, $ruleString),
            ];
        })->values()->all();
    }

    private function isFileRule(string $rules): bool
    {
        return preg_match('/(^|\\|)(file|image)(:|\\||$)/', $rules) === 1;
    }

    private function isMultipartRule(string $rules): bool
    {
        return $this->isFileRule($rules)
            || preg_match('/(^|\\|)mimes(?::|\\||$)/', $rules) === 1;
    }

    private function guessValueFromRules(string $field, string $rules): mixed
    {
        # A value the rule itself allows: the first of in:a,b,c.
        if (preg_match('/(?:^|\\|)in:([^|]+)/', $rules, $in) === 1) {
            $first = explode(',', $in[1])[0];

            return is_numeric($first) ? $first + 0 : $first;
        }
        if (Str::endsWith($field, 'phone_code')) {
            return $this->phoneSample()[0];
        }
        if (Str::contains($rules, 'custom:MobileNumber') || (Str::contains($field, 'phone') && ! Str::contains($rules, ['integer', 'numeric']))) {
            return $this->phoneSample()[1];
        }
        if (preg_match('/date_format:([^|]+)/', $rules, $format) === 1) {
            return now()->addDay()->setTime(10, 0)->format($format[1]);
        }
        if (Str::contains($rules, 'boolean')) {
            return true;
        }
        if (Str::contains($rules, 'integer')) {
            return 1;
        }
        if (Str::contains($rules, 'numeric') || Str::contains($rules, 'decimal')) {
            return 10.00;
        }
        if (Str::contains($rules, 'array')) {
            return [];
        }
        if (Str::contains($rules, 'email')) {
            return 'user@example.com';
        }
        if (Str::contains($rules, 'url')) {
            return 'https://example.com';
        }
        if (Str::contains($rules, 'date')) {
            return Str::contains($field, 'birth') ? '1990-01-15' : now()->addDay()->setTime(10, 0)->format('Y-m-d H:i');
        }

        if (Str::contains($field, 'password')) {
            return 'Password123!';
        }
        if (Str::contains($field, 'name')) {
            return 'Example Name';
        }
        if (Str::contains($field, 'slug')) {
            return 'example-slug';
        }
        if (Str::contains($field, 'title')) {
            return 'Example Title';
        }
        if (Str::contains($field, 'content') || Str::contains($field, 'description')) {
            return 'Example content text';
        }
        if (Str::contains($field, 'question')) {
            return 'What is this?';
        }
        if (Str::contains($field, 'answer')) {
            return 'This is the answer.';
        }
        if (Str::contains($field, 'currency')) {
            return (string) config('project.currency', 'SAR');
        }
        if (Str::contains($field, 'nationality')) {
            return 'Egyptian';
        }
        if (Str::contains($field, 'lat')) {
            return 30.0444;
        }
        if (Str::contains($field, 'lng')) {
            return 31.2357;
        }
        if (Str::endsWith($field, '_id')) {
            return 1;
        }

        return 'value';
    }

    /**
     * A phone number the app accepts: [country code, national number]. Taken from the app's own phone rules (the first accepted
     * country, a number that matches its pattern), so the example never drifts from what validation allows.
     *
     * @return array{0: string, 1: string}
     */
    private function phoneSample(): array
    {
        if ($this->phoneSample !== null) {
            return $this->phoneSample;
        }
        $sample = ['966', '512345678'];
        $rules  = 'Modules\\Verification\\Support\\PhoneRules';
        if (class_exists($rules)) {
            $code = $rules::default();
            foreach ([9, 8, 10, 7, 11] as $length) {
                foreach (['5', '50', '51', '55', '7', '77', '1', '10', '11', '12', '9', '6', '3', '4', '2', '8'] as $prefix) {
                    $candidate = substr($prefix.'123456789012', 0, $length);
                    if (preg_match($rules::pattern($code), $candidate) === 1) {
                        return $this->phoneSample = [$code, $candidate];
                    }
                }
            }
            $sample = [$code, $sample[1]];
        }

        return $this->phoneSample = $sample;
    }

    private function nestDottedKeys(array $flat): array
    {
        $nested = [];
        foreach ($flat as $key => $value) {
            $keys    = explode('.', $key);
            $current = &$nested;
            foreach ($keys as $i => $k) {
                if ($k === '*') {
                    $k = '0';
                }
                if ($i === count($keys) - 1) {
                    $current[$k] = $value;
                } else {
                    if (! isset($current[$k]) || ! is_array($current[$k])) {
                        $current[$k] = [];
                    }
                    $current = &$current[$k];
                }
            }
            unset($current);
        }

        return $nested;
    }

    /** A body for the few routes the exporter knows by name; null when it knows nothing (the collection then says so, it never invents a field). */
    private function guessBody(string $name, string $uri): ?array
    {
        # ── Admin Auth ────────────────────────────────────────────────────────
        if (Str::contains($name, 'auth.login')) {
            return ['email' => 'admin@example.com', 'password' => 'Password123!'];
        }
        if (Str::contains($name, 'auth.register')) {
            return [
                'full_name'             => 'John Doe',
                'email'                 => 'john@example.com',
                'phone'                 => $this->phoneSample()[1],
                'phone_code'            => $this->phoneSample()[0],
                'password'              => 'Password123!',
                'password_confirmation' => 'Password123!',
                'device_id'             => 'device-uuid-123',
                'device_token'          => 'fcm-token-here',
                'device_type'           => 'ios',
            ];
        }
        if (Str::contains($name, 'auth.verify')) {
            return ['login' => 'john@example.com', 'code' => '111111', 'token' => 'verification-token-uuid'];
        }
        if (Str::contains($name, 'auth.resend')) {
            return ['login' => 'john@example.com', 'token' => 'verification-token-uuid'];
        }
        if (Str::contains($name, 'auth.forgot')) {
            return ['login' => 'john@example.com'];
        }
        if (Str::contains($name, 'auth.reset')) {
            return ['token' => 'reset-token-uuid', 'password' => 'NewPassword123!', 'password_confirmation' => 'NewPassword123!'];
        }
        if (Str::contains($name, 'auth.logout')) {
            return ['device_id' => 'device-uuid-123'];
        }
        if (Str::contains($name, 'auth.refresh')) {
            return [];
        }

        # ── Client Profile ────────────────────────────────────────────────────
        # Email and phone are not changed here (422): they change with a code, through profile.contact.
        if (Str::contains($name, 'profile.contact.confirm')) {
            return ['token' => 'contact-change-token-uuid', 'code' => '111111'];
        }
        if (Str::contains($name, 'profile.contact')) {
            return ['type' => 'email', 'value' => 'new-address@example.com'];
        }
        if (Str::contains($name, 'profile.update')) {
            return [
                'full_name'  => 'John Doe',
                'gender'     => 'male',
                'birth_date' => '1990-01-15',
                'locale'     => 'en',
                'image'      => 'media-hash-uuid',
            ];
        }

        # ── Client Notifications ──────────────────────────────────────────────
        if (Str::contains($name, 'notifications.read')) {
            return ['ids' => ['notification-uuid-1', 'notification-uuid-2']];
        }
        if (Str::contains($name, 'notifications.preferences')) {
            return [
                'push_enabled'  => true,
                'email_enabled' => true,
                'sms_enabled'   => false,
            ];
        }
        if (Str::contains($name, 'notifications.device')) {
            return [
                'device_id'    => 'device-uuid-123',
                'device_token' => 'fcm-token-here',
                'device_type'  => 'ios',
            ];
        }

        # ── Client Addresses ──────────────────────────────────────────────────
        if (Str::contains($name, 'addresses.default')) {
            return [];
        }
        if (Str::contains($name, 'addresses')) {
            # One <level>_id per installed geo module (country_id, region_id, city_id, district_id).
            # These routes exist only with the addresses layer, which brings the class.
            $address = 'App\\Models\\Address';
            $levels  = method_exists($address, 'geoRelations') ? $address::geoRelations() : [];
            $geo     = array_fill_keys(array_map(fn (string $level): string => "{$level}_id", $levels), 1);

            return [
                'name'    => 'Home',
                'address' => '123 Main Street, Apt 4B',
            ] + $geo + [
                'lat'        => 30.0444,
                'lng'        => 31.2357,
                'phone'      => $this->phoneSample()[1],
                'phone_code' => $this->phoneSample()[0],
                'is_default' => true,
                'notes'      => 'Ring the doorbell twice',
            ];
        }

        # ── Admin Settings ────────────────────────────────────────────────────
        if (Str::contains($name, 'settings')) {
            return [
                'settings' => [
                    ['key' => 'app_name', 'value' => 'My App'],
                    ['key' => 'support_email', 'value' => 'support@app.com'],
                    ['key' => 'support_phone', 'value' => '+201234567890'],
                ],
            ];
        }

        # ── Admin Notifications ───────────────────────────────────────────────
        if (Str::contains($name, 'notifications') && Str::contains($name, 'send')) {
            return [
                'title'    => 'New Announcement',
                'body'     => 'We have exciting news to share!',
                'target'   => 'all',
                'user_ids' => [1, 2, 3],
            ];
        }

        # ── Admin Contact Messages ────────────────────────────────────────────
        if (Str::contains($name, 'contact-messages') && Str::contains($name, 'reply')) {
            return ['reply' => 'Thank you for reaching out. We will address your concern shortly.'];
        }

        # ── Admin Change Password ─────────────────────────────────────────────
        if (Str::contains($name, 'change-password')) {
            return [
                'current_password'      => 'OldPassword123!',
                'password'              => 'NewPassword123!',
                'password_confirmation' => 'NewPassword123!',
            ];
        }

        # ── Toggle / Mark-all (empty body) ────────────────────────────────────
        if (Str::contains($uri, 'toggle') || Str::contains($uri, 'mark-all')) {
            return [];
        }

        return null;
    }

    private function buildDescription(Route $route): string
    {
        $lines = [];
        $name  = $route->getName();

        if ($name) {
            $lines[] = "**Route:** `{$name}`";
        }

        $middleware = collect($route->middleware())->filter(fn ($m) => ! Str::contains($m, 'Illuminate'))->implode(', ');
        if ($middleware) {
            $lines[] = "**Middleware:** `{$middleware}`";
        }

        $method     = collect($route->methods())->reject(fn (string $method): bool => $method === 'HEAD')->first();
        $definition = in_array($method, ['POST', 'PUT', 'PATCH'], true)
            ? $this->getBodyDefinition($route)
            : null;

        $lines[] = '';
        $lines[] = '**Payload:**';
        if ($definition === null) {
            $lines[] = 'No request body. Use the documented path and query parameters.';
        } elseif ($definition['rules'] !== []) {
            $lines[] = $definition['multipart']
                ? 'Send as `multipart/form-data`. Select a local file for fields marked as `file`.'
                : 'Send as `application/json`.';
            if ($definition['incomplete']) {
                $lines[] = '';
                $lines[] = 'Some rules are written in a way the exporter cannot read (a variable or a call): check `'.$this->controllerSource($route).'` for the full list.';
            }
            $lines[] = '';
            $lines[] = '**Field documentation:**';
            foreach ($definition['rules'] as $field => $rules) {
                $lines[] = $this->describeField(
                    $field,
                    $rules,
                    $definition['attributes'][$field] ?? null,
                    data_get($definition['example'], str_replace('.*', '.0', $field)),
                );
            }
        } else {
            if ($definition['undetected']) {
                $lines[] = 'The accepted fields could not be read from the code, so the body is empty. Read `'.$this->controllerSource($route).'` for them.';
            } elseif ($definition['example'] === []) {
                $lines[] = 'No fields. Send an empty JSON object `{}`.';
            } else {
                $lines[] = 'Example payload is included in the request body. The rules of this route could not be read, so the fields are the ones written by hand in the exporter for it: check '.$this->controllerSource($route).'.';
                foreach ($this->flattenExample($definition['example']) as $field => $example) {
                    $lines[] = $this->describeField($field, 'not specified', null, $example);
                }
            }
        }

        $query = $this->queryParams($route, (string) $method);
        if ($query !== []) {
            $lines[] = '';
            $lines[] = '**Query parameters:**';
            foreach ($query as $parameter) {
                $required = ($parameter['disabled'] ?? false) ? 'optional' : 'supported';
                $lines[]  = '- `'.$parameter['key'].'` — '.$parameter['description']." ({$required})";
            }
        }

        # Add response format hint
        $lines[] = '';
        $lines[] = '**Response Format:**';
        $lines[] = '```json';
        $lines[] = '{ "status": "success", "message": "...", "data": {...} }';
        $lines[] = '```';

        return implode("\n", $lines);
    }

    private function describeField(string $field, string $rules, ?string $attribute = null, mixed $example = null): string
    {
        $type = match (true) {
            Str::contains($rules, ['file', 'image'])                        => 'file',
            Str::contains($rules, 'boolean')                                => 'boolean',
            Str::contains($rules, 'integer')                                => 'integer',
            Str::contains($rules, ['numeric', 'decimal'])                   => 'number',
            Str::contains($rules, 'exists') || Str::endsWith($field, '_id') => 'integer',
            Str::contains($rules, 'array')                                  => 'array',
            Str::contains($rules, ['email', 'url', 'date'])                 => 'string',
            default                                                         => 'string',
        };
        $required = match (true) {
            Str::contains($rules, ['required_if', 'required_unless', 'required_with', 'required_without']) => 'conditional',
            Str::contains($rules, ['required', 'present']) && ! Str::contains($rules, 'sometimes')         => 'required',
            default                                                                                        => 'optional',
        };
        $label       = $attribute ?: $this->humanizeField($field);
        $exampleText = is_array($example)
            ? json_encode($example, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            : (is_bool($example) ? ($example ? 'true' : 'false') : (string) ($example ?? 'null'));
        $ruleDetails = collect(explode('|', $rules))
            ->map(fn (string $rule): string => '- `'.$rule.'` — '.$this->explainRule($rule))
            ->implode("\n");

        return "### `{$field}`\n"
            ."- **Description:** {$label}\n"
            ."- **Type:** `{$type}`\n"
            ."- **Required:** {$required}\n"
            ."- **Example:** `{$exampleText}`\n"
            ."- **Validation rules:** `{$rules}`\n"
            .$ruleDetails;
    }

    private function explainRule(string $rule): string
    {
        [$name, $parameters] = array_pad(explode(':', $rule, 2), 2, null);
        $values              = $parameters ? str_replace(',', ', ', $parameters) : null;

        return match ($name) {
            'required'         => 'must be provided.',
            'sometimes'        => 'validated only when the field is present.',
            'nullable'         => 'may be null.',
            'required_if'      => "required when {$values}.",
            'required_unless'  => "required unless {$values}.",
            'required_with'    => "required when {$values} is present.",
            'required_without' => "required when {$values} is missing.",
            'string'           => 'must be text.',
            'integer'          => 'must be a whole number.',
            'numeric'          => 'must be numeric.',
            'boolean'          => 'must be true, false, 1, or 0.',
            'array'            => 'must be an array.',
            'email'            => 'must be a valid email address.',
            'url'              => 'must be a valid URL.',
            'date'             => 'must be a valid date.',
            'confirmed'        => 'requires a matching *_confirmation field.',
            'max'              => "must not exceed {$values}.",
            'min'              => "must be at least {$values}.",
            'between'          => "must be between {$values}.",
            'in'               => "must be one of: {$values}.",
            'exists'           => "must reference an existing record ({$values}).",
            'unique'           => "must be unique ({$values}).",
            default            => $name === 'not specified' ? 'no validation rule was declared.' : 'custom validation rule.',
        };
    }

    private function humanizeField(string $field): string
    {
        $field = str_replace(['.*', '_', '.', '-'], [' item', ' ', ' ', ' '], $field);

        return ucfirst($field);
    }

    /**
     * @param  array<string, mixed>  $example
     * @return array<string, scalar|null>
     */
    private function flattenExample(array $example, string $prefix = ''): array
    {
        $flat = [];
        foreach ($example as $key => $value) {
            $path = $prefix === '' ? (string) $key : "{$prefix}.{$key}";
            if (is_array($value)) {
                $flat += $this->flattenExample($value, $path);
            } else {
                $flat[$path] = is_scalar($value) || $value === null ? $value : json_encode($value);
            }
        }

        return $flat;
    }

    private function isProtectedRoute(Route $route): bool
    {
        return collect($route->middleware())->contains(fn ($m) => Str::contains($m, 'auth'));
    }

    private function getVariables(): array
    {
        return [
            ['key' => 'base_url', 'value' => 'http://localhost:8000', 'type' => 'string'],
            ['key' => 'token', 'value' => '', 'type' => 'string'],
            ['key' => 'locale', 'value' => 'en', 'type' => 'string'],
        ];
    }
}
