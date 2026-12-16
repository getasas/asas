<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Core\Service\BaseCRUDService;
use App\Models\User;
use App\Support\Auth\AdminGuard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * User management service (read + toggle operations).
 *
 * Users aren't created/updated from admin — only listed, viewed,
 * and blocked/unblocked. Overrides index for custom search logic.
 *
 * @package App\Services\Admin
 */
class UserService extends BaseCRUDService
{
    public function __construct()
    {
        parent::__construct(new User);
    }

    # ── Custom Index ──────────────────────────────────────────────────────────

    /**
     * List users with advanced filters (search, is_active, user_type, date range).
     */
    public function index(Request $request, array $with, string $resource): JsonResponse
    {
        $this->query = $this->scopedQuery();

        if (! empty($with)) {
            $this->query->with($with);
        }

        # Search by name/email/phone
        if ($search = $request->get('search')) {
            $term = '%'.escape_like((string) $search).'%';
            $this->query->where(fn (Builder $q) => $q
                ->whereRaw("full_name LIKE ? ESCAPE '!'", [$term])
                ->orWhereRaw("email LIKE ? ESCAPE '!'", [$term])
                ->orWhereRaw("phone LIKE ? ESCAPE '!'", [$term])
            );
        }

        # Filters
        if ($request->filled('is_active')) {
            $this->query->where('is_active', (bool) $request->get('is_active'));
        }

        if ($request->filled('user_type')) {
            $this->query->where('user_type', $request->get('user_type'));
        }

        # Date range
        $this->query->filterByDate(
            $request->get('from'),
            $request->get('to'),
        );

        $this->query->latest();

        $perPage = max(1, min((int) ($request->get('per_page') ?? 15), 100));
        $result  = $this->query->paginate($perPage);

        return json($resource::collection($result)->response()->getData(), __('Users retrieved'));
    }

    # ── Toggle Active ─────────────────────────────────────────────────────────

    /**
     * Toggle user active status (block/unblock).
     */
    public function toggleActive(int $id): JsonResponse
    {
        $user = $this->resolveModelOrFail($id);

        AdminGuard::ensureCanActOn($user);

        $user->is_active = ! $user->is_active;
        $user->save();

        $message = $user->is_active
            ? __('User activated successfully')
            : __('User blocked successfully');

        return json($user->only(['id', 'full_name', 'is_active']), $message);
    }
}
