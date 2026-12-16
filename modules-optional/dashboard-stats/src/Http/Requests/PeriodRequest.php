<?php

declare(strict_types=1);

namespace Modules\DashboardStats\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use Modules\DashboardStats\Period;

/** from, to (Y-m-d, project timezone), group (day|month), series (bool). The default is the last 30 days by day. */
class PeriodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the route's middleware decides who may ask
    }

    public function rules(): array
    {
        return [
            'from'   => ['nullable', 'date_format:Y-m-d'],
            'to'     => ['nullable', 'date_format:Y-m-d'],
            'group'  => ['nullable', 'in:day,month'],
            'series' => ['nullable', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'from'   => __('From date'),
            'to'     => __('To date'),
            'group'  => __('Group by'),
            'series' => __('Series'),
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            [$from, $to] = $this->range();

            if ($from > $to) { // Y-m-d strings compare as dates
                $validator->errors()->add('from', __('The start date must not be after the end date.'));
            } elseif ((int) (new \DateTimeImmutable($from))->diff(new \DateTimeImmutable($to))->days + 1 > (int) config('dashboard-stats.max_days', 366)) {
                $validator->errors()->add('to', __('The range is longer than :days days.', ['days' => (int) config('dashboard-stats.max_days', 366)]));
            }
        }];
    }

    /** @return array{0: string, 1: string} Y-m-d, the defaults filled in */
    private function range(): array
    {
        $timezone = (string) config('dashboard-stats.timezone', 'UTC');
        $to       = $this->input('to') ?: Period::today($timezone)->format('Y-m-d');
        $from     = $this->input('from') ?: (new \DateTimeImmutable($to))->modify('-'.((int) config('dashboard-stats.default_days', 30) - 1).' days')->format('Y-m-d');

        return [$from, $to];
    }

    public function period(): Period
    {
        [$from, $to] = $this->range();

        return Period::make($from, $to, (string) ($this->input('group') ?: Period::DAY), (string) config('dashboard-stats.timezone', 'UTC'));
    }

    public function wantsSeries(): bool
    {
        return $this->boolean('series');
    }
}
