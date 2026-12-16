<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Middleware\ValidatePostSize;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Refuses a request that is too big or too deep before anything walks it (TrimStrings) and before validation
 * runs a rule per element. Takes ValidatePostSize's place in the global stack and does its check too.
 * Limits: config/security.php.
 */
class LimitRequestShape
{
    public function handle(Request $request, Closure $next): Response
    {
        $this->checkSize($request);

        $values = 0;
        $this->walk($request->query->all(), 1, $values);
        $this->walk($request->isJson() ? $request->json()->all() : $request->request->all(), 1, $values);

        return (new ValidatePostSize)->handle($request, $next);
    }

    private function checkSize(Request $request): void
    {
        # A file upload is bounded by its own rule, post_max_size and the web server.
        if (str_starts_with((string) $request->header('Content-Type'), 'multipart/form-data')) {
            return;
        }

        $limitKb = (int) config('security.limits.max_body_kb');
        $length  = $request->header('Content-Length');
        $size    = is_numeric($length) ? (int) $length : strlen((string) $request->getContent());

        if ($size > $limitKb * 1024) {
            throw new HttpException(413, __('The request is larger than :limit KB.', ['limit' => $limitKb]));
        }
    }

    /** @param  array<array-key, mixed>  $data */
    private function walk(array $data, int $depth, int &$values): void
    {
        $maxDepth = (int) config('security.limits.max_depth');
        $maxItems = (int) config('security.limits.max_items');
        $maxTotal = (int) config('security.limits.max_fields');

        if ($depth > $maxDepth) {
            $this->refuse(__('The request is nested deeper than :limit levels.', ['limit' => $maxDepth]));
        }

        if (count($data) > $maxItems) {
            $this->refuse(__('The request has a list with more than :limit items.', ['limit' => $maxItems]));
        }

        foreach ($data as $value) {
            if (is_array($value)) {
                $this->walk($value, $depth + 1, $values);
            } elseif (++$values > $maxTotal) {
                $this->refuse(__('The request has more than :limit values.', ['limit' => $maxTotal]));
            }
        }
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['request' => $message]);
    }
}
