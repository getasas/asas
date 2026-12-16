<?php

declare(strict_types=1);

namespace App\Support\Postman;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayItem;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\Float_;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;

/**
 * Reads the validation rules a controller method writes inline (`$request->validate([...])`, `$this->validate($request, [...])`,
 * `Validator::make($data, [...])`) from its source, so the Postman collection can document an endpoint that has no FormRequest.
 * It only reads the code: it never runs it. A rule it cannot read (a variable, a call) is left out and the result says so.
 */
final class InlineRuleReader
{
    /** @var array<string, list<Node\Stmt>> parsed files by path */
    private array $parsed = [];

    /**
     * @return array{rules: array<string, list<string>>, complete: bool}|null null when the method validates nothing inline
     */
    public function read(string $class, string $method): ?array
    {
        try {
            $reflection = new \ReflectionMethod($class, $method);
        } catch (\Throwable) {
            return null;
        }
        $file = $reflection->getFileName();
        if ($file === false || ! is_file($file)) {
            return null;
        }

        $finder = new NodeFinder;
        $stmts = $this->parse($file);
        $declaring = $reflection->getDeclaringClass()->getName();
        /** @var Class_|null $classNode */
        $classNode = $finder->findFirst($stmts, fn (Node $n): bool => $n instanceof Class_ && $n->namespacedName?->toString() === $declaring);
        $methodNode = $classNode?->getMethod($method);
        if (! $methodNode instanceof ClassMethod) {
            return null;
        }

        $rules = [];
        $complete = true;
        $found = false;
        foreach ($finder->find((array) $methodNode->stmts, fn (Node $n): bool => $this->isValidationCall($n)) as $call) {
            $array = $this->rulesArgument($call, $methodNode);
            if ($array === null) {
                $complete = false;

                continue;
            }
            $found = true;
            foreach ($this->readArray($array, $complete) as $field => $list) {
                $rules[$field] = $list;
            }
        }

        return $found ? ['rules' => $rules, 'complete' => $complete] : null;
    }

    /** @return list<Node\Stmt> */
    private function parse(string $file): array
    {
        if (! isset($this->parsed[$file])) {
            $stmts = (new ParserFactory)->createForHostVersion()->parse((string) file_get_contents($file)) ?? [];
            $traverser = new NodeTraverser(new NameResolver);
            $this->parsed[$file] = $traverser->traverse($stmts);
        }

        return $this->parsed[$file];
    }

    private function isValidationCall(Node $node): bool
    {
        if ($node instanceof MethodCall) {
            return $node->name instanceof Identifier && $node->name->toString() === 'validate';
        }
        if ($node instanceof StaticCall) {
            return $node->class instanceof Name && $node->name instanceof Identifier
                && $node->name->toString() === 'make' && str_ends_with($node->class->toString(), 'Validator');
        }
        if ($node instanceof FuncCall) {
            return $node->name instanceof Name && $node->name->toString() === 'validator';
        }

        return false;
    }

    /** The array literal that holds the rules: the first array argument of validate(), the second argument of Validator::make(). */
    private function rulesArgument(Node $call, ClassMethod $method): ?Array_
    {
        $args = array_values(array_filter($call->args, fn ($a): bool => ! $a->unpack));
        $candidates = $call instanceof MethodCall ? $args : array_slice($args, 1, 1);
        foreach ($candidates as $arg) {
            $value = $arg->value;
            if ($value instanceof Variable && is_string($value->name)) {
                $value = $this->assignedArray($method, $value->name) ?? $value;
            }
            if ($value instanceof Array_) {
                return $value;
            }
        }

        return null;
    }

    private function assignedArray(ClassMethod $method, string $name): ?Array_
    {
        $assign = (new NodeFinder)->findFirst((array) $method->stmts, fn (Node $n): bool => $n instanceof Expr\Assign
            && $n->var instanceof Variable && $n->var->name === $name && $n->expr instanceof Array_);

        return $assign?->expr;
    }

    /** @return array<string, list<string>> */
    private function readArray(Array_ $array, bool &$complete): array
    {
        $rules = [];
        foreach ($array->items as $item) {
            if (! $item instanceof ArrayItem || $item->unpack || ! $item->key instanceof String_) {
                $complete = false;

                continue;
            }
            $rules[$item->key->value] = $this->readRuleList($item->value, $complete);
        }

        return $rules;
    }

    /** @return list<string> */
    private function readRuleList(Expr $value, bool &$complete): array
    {
        if ($value instanceof String_) {
            return [$value->value];
        }
        if (! $value instanceof Array_) {
            $complete = false;

            return [];
        }
        $list = [];
        foreach ($value->items as $item) {
            if (! $item instanceof ArrayItem || $item->unpack) {
                $complete = false;

                continue;
            }
            $rule = $this->readRule($item->value);
            if ($rule === null) {
                $complete = false;

                continue;
            }
            $list[] = $rule;
        }

        return $list;
    }

    private function readRule(Expr $node): ?string
    {
        if ($node instanceof String_) {
            return $node->value;
        }
        if ($node instanceof New_ && $node->class instanceof Name) {
            return 'custom:'.$node->class->getLast();
        }
        if ($node instanceof Expr\Closure || $node instanceof Expr\ArrowFunction) {
            return 'custom:Closure';
        }
        if ($node instanceof StaticCall && $node->class instanceof Name && $node->name instanceof Identifier) {
            $name = $node->name->toString();
            $isRule = $node->class->getLast() === 'Rule';
            if ($isRule && in_array($name, ['in', 'notIn'], true)) {
                $values = $this->values($node->args[0]->value ?? null);

                return $values === null ? strtolower($name) : strtolower($name).':'.implode(',', $values);
            }
            if ($isRule && $name === 'enum') {
                $first = $node->args[0]->value ?? null;
                if ($first instanceof ClassConstFetch && $first->class instanceof Name && enum_exists($first->class->toString())) {
                    return 'in:'.implode(',', array_map(fn ($case) => (string) $case->value, ($first->class->toString())::cases()));
                }

                return 'enum';
            }
            if ($isRule) {
                return strtolower($name);
            }
        }

        return null;
    }

    /** @return list<string>|null the plain values of an array literal, or of Enum::cases()/values(), null when not readable */
    private function values(?Expr $node): ?array
    {
        if ($node instanceof Array_) {
            $out = [];
            foreach ($node->items as $item) {
                $v = $item->value ?? null;
                if (! $v instanceof String_ && ! $v instanceof Int_ && ! $v instanceof Float_) {
                    return null;
                }
                $out[] = (string) $v->value;
            }

            return $out;
        }
        if ($node instanceof StaticCall && $node->class instanceof Name && $node->name instanceof Identifier && enum_exists($node->class->toString())) {
            $enum = $node->class->toString();
            if ($node->name->toString() === 'cases') {
                return array_map(fn ($case) => (string) $case->value, $enum::cases());
            }
            if (method_exists($enum, $node->name->toString()) && $node->args === []) {
                try {
                    return array_map('strval', array_values($enum::{$node->name->toString()}()));
                } catch (\Throwable) {
                    return null;
                }
            }
        }

        return null;
    }
}
