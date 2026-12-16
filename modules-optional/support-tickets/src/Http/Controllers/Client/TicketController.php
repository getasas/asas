<?php

declare(strict_types=1);

namespace Modules\SupportTickets\Http\Controllers\Client;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\SupportTickets\Enums\TicketStatus;
use Modules\SupportTickets\Http\Requests\OpenTicketRequest;
use Modules\SupportTickets\Http\Requests\ReplyTicketRequest;
use Modules\SupportTickets\Http\Resources\MessageResource;
use Modules\SupportTickets\Http\Resources\TicketResource;
use Modules\SupportTickets\Models\Ticket;
use Modules\SupportTickets\Models\TicketCategory;
use Modules\SupportTickets\Services\TicketService;
use Modules\SupportTickets\SupportTickets;

/** The user's own tickets. Somebody else's ticket is a 404. */
class TicketController
{
    public function __construct(private readonly TicketService $tickets) {}

    /** What the "new ticket" screen needs. */
    public function form(): JsonResponse
    {
        return json([
            'categories' => TicketCategory::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()
                ->map(fn (TicketCategory $c) => ['id' => $c->getKey(), 'name' => $c->name()])->all(),
            'record_types'    => SupportTickets::aliases(),
            'max_attachments' => (int) config('support-tickets.max_attachments', 5),
            'max_length'      => (int) config('support-tickets.max_length', 5000),
        ]);
    }

    /** GET ?status=&per_page= : newest activity first. */
    public function index(Request $request): JsonResponse
    {
        $request->validate(['status' => ['sometimes', Rule::enum(TicketStatus::class)], 'per_page' => ['sometimes', 'integer', 'min:1']], [], ['status' => __('Status')]);

        $page = Ticket::query()->where('user_id', $this->user($request)->getKey())->with('category')
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->orderByDesc('last_message_at')->orderByDesc('id')
            ->paginate($this->perPage($request));

        return json([
            'items' => TicketResource::collection($page->getCollection()),
            'meta'  => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function store(OpenTicketRequest $request): JsonResponse
    {
        $ticket = $this->tickets->open($this->user($request), $request->validated());

        return json(TicketResource::make($ticket->load('category')), __('Your ticket was opened.'), headerStatus: 201);
    }

    /** GET {ticket}?page=&per_page= : the ticket and its messages, oldest first. */
    public function show(Request $request, int $ticket): JsonResponse
    {
        $request->validate(['per_page' => ['sometimes', 'integer', 'min:1']]);

        $model = $this->tickets->ownedBy($this->user($request), $ticket);
        $page  = $model->messages()->with(['author', 'media'])->paginate($this->perPage($request, 50));

        return json([
            'ticket'   => TicketResource::make($model->load('category')),
            'messages' => MessageResource::collection($page->getCollection()),
            'meta'     => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function reply(ReplyTicketRequest $request, int $ticket): JsonResponse
    {
        $user    = $this->user($request);
        $message = $this->tickets->reply($user, $this->tickets->ownedBy($user, $ticket), $request->validated('message'), $request->validated('attachments') ?? [], $request->validated('client_token'));

        return json(MessageResource::make($message->load(['author', 'media'])), __('Reply sent.'), headerStatus: 201);
    }

    public function close(Request $request, int $ticket): JsonResponse
    {
        $model = $this->tickets->close($this->tickets->ownedBy($this->user($request), $ticket), 'user');

        return json(TicketResource::make($model->load('category')), __('Ticket closed.'));
    }

    private function perPage(Request $request, ?int $default = null): int
    {
        return max(1, min(100, (int) $request->query('per_page', (string) ($default ?? config('support-tickets.page_size', 20)))));
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
