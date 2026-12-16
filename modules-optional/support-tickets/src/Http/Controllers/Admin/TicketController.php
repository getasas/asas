<?php

declare(strict_types=1);

namespace Modules\SupportTickets\Http\Controllers\Admin;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\SupportTickets\Enums\TicketPriority;
use Modules\SupportTickets\Enums\TicketStatus;
use Modules\SupportTickets\Exceptions\TicketException;
use Modules\SupportTickets\Http\Requests\ReplyTicketRequest;
use Modules\SupportTickets\Http\Resources\AdminMessageResource;
use Modules\SupportTickets\Http\Resources\AdminTicketResource;
use Modules\SupportTickets\Http\Resources\NoteResource;
use Modules\SupportTickets\Models\Ticket;
use Modules\SupportTickets\Services\SupportStaff;
use Modules\SupportTickets\Services\TicketService;

/** The staff inbox. */
class TicketController
{
    public function __construct(private readonly TicketService $tickets) {}

    /** GET ?status=&category_id=&priority=&assignee=me|none|<id>&user_id=&record_type=&record_id=&search=&per_page= */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status'      => ['sometimes', Rule::enum(TicketStatus::class)],
            'priority'    => ['sometimes', Rule::enum(TicketPriority::class)],
            'category_id' => ['sometimes', 'integer'],
            'assignee'    => ['sometimes', 'string', 'max:20'],
            'user_id'     => ['sometimes', 'integer'],
            'record_type' => ['sometimes', 'string', 'max:60'],
            'record_id'   => ['sometimes', 'integer'],
            'search'      => ['sometimes', 'string', 'max:200'],
            'per_page'    => ['sometimes', 'integer', 'min:1'],
        ], [], ['status' => __('Status'), 'priority' => __('Priority'), 'category_id' => __('Category'), 'assignee' => __('Assignee')]);

        $query = Ticket::query()->with(['category', 'user', 'assignee']);

        foreach (['status', 'priority', 'category_id', 'user_id', 'record_type', 'record_id'] as $column) {
            if (isset($filters[$column])) {
                $query->where($column, $filters[$column]);
            }
        }

        if (isset($filters['assignee'])) {
            match ($filters['assignee']) {
                'none'  => $query->whereNull('assignee_id'),
                'me'    => $query->where('assignee_id', $this->user($request)->getKey()),
                default => $query->where('assignee_id', (int) $filters['assignee']),
            };
        }

        if (isset($filters['search'])) {
            $search = trim($filters['search']);

            if (preg_match('/^TK-0*(\d+)$/i', $search, $reference)) {
                $query->whereKey((int) $reference[1]);
            } else {
                $query->where('subject', 'like', '%'.addcslashes($search, '%_\\').'%');
            }
        }

        $page = $query->orderByDesc('last_message_at')->orderByDesc('id')
            ->paginate(max(1, min(100, (int) ($filters['per_page'] ?? config('support-tickets.page_size', 20)))));

        return json([
            'items'  => AdminTicketResource::collection($page->getCollection()),
            'meta'   => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
            'counts' => array_merge(
                array_fill_keys(array_map(fn (TicketStatus $s) => $s->value, TicketStatus::cases()), 0),
                Ticket::query()->toBase()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status')->map(fn ($n) => (int) $n)->all(),
            ),
        ]);
    }

    /** Who a ticket can be assigned to. */
    public function assignees(SupportStaff $staff): JsonResponse
    {
        return json($staff->all(true)->map(fn (User $u) => ['id' => $u->getKey(), 'name' => $u->full_name])->all());
    }

    public function show(Request $request, int $ticket): JsonResponse
    {
        $model = $this->find($ticket);
        $this->tickets->assertNotOwn($this->user($request), $model);

        return json([
            'ticket'   => AdminTicketResource::make($model->load(['category', 'user', 'assignee'])),
            'messages' => AdminMessageResource::collection($model->messages()->with(['author', 'media'])->get()),
            'notes'    => NoteResource::collection($model->notes()->with('author')->get()),
        ]);
    }

    public function update(Request $request, int $ticket): JsonResponse
    {
        $data = $request->validate([
            'priority'    => ['sometimes', Rule::enum(TicketPriority::class)],
            'category_id' => ['sometimes', 'integer', Rule::exists('support_ticket_categories', 'id')],
        ], [], ['priority' => __('Priority'), 'category_id' => __('Category')]);

        $model = $this->tickets->update($this->user($request), $this->find($ticket), $data);

        return $this->one($model, __('Ticket updated.'));
    }

    public function reply(ReplyTicketRequest $request, int $ticket): JsonResponse
    {
        $message = $this->tickets->staffReply($this->user($request), $this->find($ticket), $request->validated('message'), $request->validated('attachments') ?? [], $request->validated('client_token'));

        return json(AdminMessageResource::make($message->load(['author', 'media'])), __('Reply sent.'), headerStatus: 201);
    }

    public function note(Request $request, int $ticket): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:'.(int) config('support-tickets.max_length', 5000)]], [], ['body' => __('Note')]);
        $note = $this->tickets->note($this->user($request), $this->find($ticket), $data['body']);

        return json(NoteResource::make($note->load('author')), __('Note added.'), headerStatus: 201);
    }

    /** POST {ticket}/assign : assignee_id, or null to leave it to everybody. */
    public function assign(Request $request, int $ticket): JsonResponse
    {
        $data  = $request->validate(['assignee_id' => ['present', 'nullable', 'integer']], [], ['assignee_id' => __('Assignee')]);
        $model = $this->tickets->assign($this->user($request), $this->find($ticket), $data['assignee_id'] === null ? null : (int) $data['assignee_id']);

        return $this->one($model, __('Ticket assigned.'));
    }

    public function close(Request $request, int $ticket): JsonResponse
    {
        $model = $this->find($ticket);
        $this->tickets->assertNotOwn($this->user($request), $model);

        return $this->one($this->tickets->close($model, 'staff'), __('Ticket closed.'));
    }

    public function reopen(Request $request, int $ticket): JsonResponse
    {
        return $this->one($this->tickets->reopen($this->user($request), $this->find($ticket)), __('Ticket reopened.'));
    }

    private function one(Ticket $ticket, string $message): JsonResponse
    {
        return json(AdminTicketResource::make($ticket->load(['category', 'user', 'assignee'])), $message);
    }

    private function find(int $id): Ticket
    {
        return Ticket::query()->find($id) ?? throw TicketException::notFound();
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
