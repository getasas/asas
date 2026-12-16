<?php

declare(strict_types=1);

namespace Modules\Contact\Services;

use App\Core\Service\BaseCRUDService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Contact\Models\ContactMessage;

/**
 * Contact message service — read + reply operations.
 *
 * Messages are submitted by clients (guest endpoint). Admin can:
 * - list (with filters)
 * - show (auto-marks as read)
 * - reply
 * - delete
 *
 * @package Modules\Contact\Services
 */
class ContactMessageService extends BaseCRUDService
{
    public function __construct()
    {
        parent::__construct(new ContactMessage);
    }

    # ── Custom Show (auto-mark as read) ───────────────────────────────────────

    /**
     * Show a contact message and mark it as read.
     */
    public function show(int|string $id, array $load, string $resource): JsonResponse
    {
        $model = $this->resolveModelOrFail($id);

        if (! $model->is_read) {
            $model->update(['is_read' => true]);
        }

        if (! empty($load)) {
            $model->load($load);
        }

        return json($resource::make($model), __('Data retrieved successfully'));
    }

    # ── Reply ─────────────────────────────────────────────────────────────────

    /**
     * Reply to a contact message.
     */
    public function reply(Request $request, int $id): JsonResponse
    {
        $model = $this->resolveModelOrFail($id);

        $model->update([
            'reply'      => $request->input('reply'),
            'replied_by' => auth('api')->id(),
            'replied_at' => now(),
            'is_read'    => true,
        ]);

        return json(null, __('Reply sent successfully'));
    }
}
