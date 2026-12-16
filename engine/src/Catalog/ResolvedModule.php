<?php

declare(strict_types=1);

namespace Kit\Catalog;

/**
 * One module or piece chosen for a project, as Resolve-KitModules returns it. Options are the option objects of its
 * module.json or piece.json. kind is module for a backend module, else ai, mcp, docs or tool (then type is piece).
 */
final class ResolvedModule
{
    /**
     * @param  list<\stdClass>  $env
     * @param  list<string>  $conflicts
     * @param  list<\stdClass>  $options
     * @param  list<string>  $integrations
     * @param  list<string>  $depends
     * @param  bool  $queue  module.json "queue": true (a queue worker must run)
     * @param  bool  $needsJwt  the module has a JWT_SECRET env key (the install runs jwt:secret)
     * @param  list<string>  $template  files of template/ a piece owns (a file, or a folder ending with /**)
     * @param  bool  $always  the piece cannot be left out
     * @param  list<string>  $machine  programs the developer's machine needs (piece.json requires.machine)
     * @param  list<string>  $secrets  names of keys the developer must supply (piece.json requires.secrets), never values
     */
    public function __construct(
        public readonly string $name,
        public readonly string $studly,
        public readonly string $version,
        public readonly string $dir,
        public readonly string $group,
        public readonly array $env,
        public readonly string $type,
        public readonly bool $legal,
        public readonly array $conflicts,
        public readonly array $options,
        public readonly array $integrations,
        public readonly array $depends,
        public readonly bool $queue = false,
        public readonly bool $needsJwt = false,
        public readonly string $kind = 'module',
        public readonly array $template = [],
        public readonly bool $always = false,
        public readonly array $machine = [],
        public readonly array $secrets = [],
    ) {
    }

    public function isModule(): bool
    {
        return $this->kind === 'module';
    }
}
