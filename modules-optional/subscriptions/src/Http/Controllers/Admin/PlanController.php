<?php

declare(strict_types=1);

namespace Modules\Subscriptions\Http\Controllers\Admin;

use App\Support\ProjectCurrency;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Subscriptions\Models\Plan;
use Modules\Subscriptions\Support\FieldNames;
use Modules\Subscriptions\Support\Present;

/**
 * Platform staff manage plans (`rbac.auto`: the route name is the permission). A plan is never deleted (subscriptions
 * keep their snapshot and point at it): archive it, and it leaves the public list. Editing a plan never changes a
 * running subscription.
 */
class PlanController
{
    public function index(Request $request): JsonResponse
    {
        $request->validate(['status' => ['sometimes', Rule::in([Plan::ACTIVE, Plan::ARCHIVED])]], [], FieldNames::all());

        $plans = Plan::query()->when($request->query('status'), fn ($q, $v) => $q->where('status', $v))->orderBy('sort_order')->orderBy('id')->get();

        return json($plans->map(fn (Plan $p) => Present::plan($p, true))->all());
    }

    public function show(int $plan): JsonResponse
    {
        return json(Present::plan(Plan::query()->findOrFail($plan), true));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules(true), [], FieldNames::all());
        $plan = new Plan;
        $plan->forceFill($this->values($data) + ['currency' => ProjectCurrency::code()])->save();

        return json(Present::plan($plan, true), __('Plan created.'), 'success', 201);
    }

    public function update(Request $request, int $plan): JsonResponse
    {
        $model = Plan::query()->findOrFail($plan);
        $data  = $request->validate($this->rules(false), [], FieldNames::all());

        $model->forceFill($this->values($data))->save();

        return json(Present::plan($model->refresh(), true), __('Plan updated.'));
    }

    /** @return array<string, mixed> */
    private function rules(bool $create): array
    {
        $req = $create ? 'required' : 'sometimes';

        return [
            'name_ar'            => [$req, 'string', 'max:150'],
            'name_en'            => [$req, 'string', 'max:150'],
            'description_ar'     => ['sometimes', 'nullable', 'string', 'max:2000'],
            'description_en'     => ['sometimes', 'nullable', 'string', 'max:2000'],
            'price_minor'        => [$req, 'integer', 'min:1', 'max:100000000'],
            'period'             => [$req, Rule::in([Plan::MONTHLY, Plan::YEARLY, Plan::DAYS])],
            'period_days'        => ['required_if:period,days', 'nullable', 'integer', 'min:1', 'max:3650'],
            'trial_days'         => ['sometimes', 'integer', 'min:0', 'max:365'],
            'status'             => ['sometimes', Rule::in([Plan::ACTIVE, Plan::ARCHIVED])],
            'sort_order'         => ['sometimes', 'integer', 'min:0'],
            'commission_percent' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100'],
            'features'           => ['sometimes', 'nullable', 'array', 'max:50', function (string $attribute, mixed $value, \Closure $fail): void {
                foreach ((array) $value as $key => $item) {
                    if (! is_string($key) || ! preg_match('/^[a-z0-9_.-]{1,60}$/i', $key) || ! (is_bool($item) || is_int($item) || is_float($item) || (is_string($item) && mb_strlen($item) <= 200))) {
                        $fail(__('Features are a map of a short key to a true/false, a number or a short text.'));

                        return;
                    }
                }
            }],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function values(array $data): array
    {
        if (($data['period'] ?? null) !== null && $data['period'] !== Plan::DAYS) {
            $data['period_days'] = null;
        }

        return $data;
    }
}
