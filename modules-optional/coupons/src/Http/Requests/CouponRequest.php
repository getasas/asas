<?php

declare(strict_types=1);

namespace Modules\Coupons\Http\Requests;

use App\Http\Requests\ApiMasterRequest;
use Illuminate\Validation\Rule;
use Modules\Coupons\Models\Coupon;
use Modules\Coupons\Support\Code;
use Modules\Coupons\Support\CouponTargets;
use Modules\Coupons\Support\FieldNames;

/** Create (POST: the main fields are required) and update (only what is sent). */
class CouponRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        $required = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'code'              => [$required, 'string', 'regex:'.Code::PATTERN, Rule::unique('coupons', 'code')->ignore($this->route('coupon'))],
            'description'       => ['sometimes', 'nullable', 'string', 'max:255'],
            'kind'              => [$required, Rule::in([Coupon::PERCENT, Coupon::FIXED])],
            'percent'           => ['required_if:kind,percent', 'prohibited_if:kind,fixed', 'regex:/^\d{1,3}(\.\d{1,2})?$/', 'numeric', 'min:0.01', 'max:100'],
            'amount'            => ['required_if:kind,fixed', 'prohibited_if:kind,percent', MoneyRules::positive()],
            'max_discount'      => ['sometimes', 'nullable', MoneyRules::positive()],
            'min_amount'        => ['sometimes', 'nullable', MoneyRules::positive()],
            'applies_to'        => ['sometimes', 'nullable', 'string', Rule::in(app(CouponTargets::class)->names())],
            'starts_at'         => ['sometimes', 'nullable', 'date'],
            'ends_at'           => ['sometimes', 'nullable', 'date'],
            'max_uses'          => ['sometimes', 'nullable', 'integer', 'min:1', 'max:1000000000'],
            'max_uses_per_user' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:1000000000'],
            'is_active'         => ['sometimes', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return FieldNames::all();
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => Code::normalize($this->input('code'))]);
        }

        // An update may send only the new percent or amount: it is checked against the coupon's own kind.
        if (! $this->has('kind') && $this->route('coupon') !== null && ($this->has('percent') || $this->has('amount'))) {
            $this->merge(['kind' => Coupon::query()->whereKey($this->route('coupon'))->value('kind')]);
        }
    }
}
