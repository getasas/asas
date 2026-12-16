<?php

declare(strict_types=1);

namespace Modules\Coupons\Http\Requests;

use App\Http\Requests\ApiMasterRequest;
use Illuminate\Validation\Rule;
use Modules\Coupons\Support\CouponTargets;
use Modules\Coupons\Support\FieldNames;

class CheckCouponRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        return [
            'code'   => ['required', 'string', 'max:40'],
            'amount' => ['required', MoneyRules::positive()],
            'target' => ['sometimes', 'nullable', 'string', Rule::in(app(CouponTargets::class)->names())],
        ];
    }

    public function attributes(): array
    {
        return FieldNames::all();
    }
}
