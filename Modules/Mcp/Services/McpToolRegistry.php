<?php

namespace Modules\Mcp\Services;

use App\Conversation;
use App\Customer;
use App\Mailbox;
use App\Thread;
use App\User;

/**
 * Tool definitions (JSON Schema) and implementations for the FreeScout MCP
 * server. Every method here runs as the FreeScout user tied to the caller's
 * MCP token (see McpAuthenticate) and goes through the same model methods
 * the FreeScout UI uses (Conversation::create(), Thread::createExtended(),
 * changeStatus(), changeUser(), moveToMailbox()) so events, notifications and
 * outgoing emails fire exactly as they would from the web app.
 */
class McpToolRegistry
{
    const TAG_CLASS = 'Modules\Tags\Entities\Tag';

    private static $statusMap = [
        'active' => Conversation::STATUS_ACTIVE,
        'pending' => Conversation::STATUS_PENDING,
        'closed' => Conversation::STATUS_CLOSED,
        'spam' => Conversation::STATUS_SPAM,
    ];

    private static $threadTypeNames = [
        Thread::TYPE_CUSTOMER => 'customer',
        Thread::TYPE_MESSAGE => 'message',
        Thread::TYPE_NOTE => 'note',
        Thread::TYPE_LINEITEM => 'lineitem',
    ];

    public static function definitions()
    {
        return [
            [
                'name' => 'list_mailboxes',
                'description' => 'List the mailboxes the authenticated MCP user can access.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => new \stdClass(),
                ],
            ],
            [
                'name' => 'list_conversations',
                'description' => 'List conversations (tickets) in a mailbox, optionally filtered by folder, status, or a subject search.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'mailbox_id' => ['type' => 'integer', 'description' => 'Mailbox ID to list conversations from.'],
                        'folder' => ['type' => 'string', 'enum' => ['unassigned', 'mine', 'assigned', 'closed', 'all'], 'description' => 'Defaults to all open (non-closed, non-spam) conversations.'],
                        'status' => ['type' => 'string', 'enum' => ['active', 'pending', 'closed', 'spam']],
                        'query' => ['type' => 'string', 'description' => 'Free-text search within the conversation subject.'],
                        'page' => ['type' => 'integer', 'minimum' => 1],
                        'per_page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                    ],
                    'required' => ['mailbox_id'],
                ],
            ],
            [
                'name' => 'get_conversation',
                'description' => 'Get full details of a conversation (ticket), including its message/note history and current tags (if the Tags module is installed).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'integer', 'description' => 'Conversation ID.'],
                    ],
                    'required' => ['id'],
                ],
            ],
            [
                'name' => 'create_conversation',
                'description' => 'Create a new conversation (ticket) in a mailbox, addressed to a customer email, with an initial message from the acting user.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'mailbox_id' => ['type' => 'integer'],
                        'customer_email' => ['type' => 'string'],
                        'customer_name' => ['type' => 'string'],
                        'subject' => ['type' => 'string'],
                        'body' => ['type' => 'string', 'description' => 'HTML or plain text body of the first message.'],
                        'status' => ['type' => 'string', 'enum' => ['active', 'pending', 'closed'], 'description' => 'Defaults to active.'],
                        'assignee_user_id' => ['type' => 'integer'],
                    ],
                    'required' => ['mailbox_id', 'customer_email', 'subject', 'body'],
                ],
            ],
            [
                'name' => 'reply_to_conversation',
                'description' => 'Send a reply to the customer on an existing conversation, as the acting user. This sends a real email to the customer.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'conversation_id' => ['type' => 'integer'],
                        'body' => ['type' => 'string', 'description' => 'HTML or plain text body of the reply.'],
                        'status' => ['type' => 'string', 'enum' => ['active', 'pending', 'closed'], 'description' => 'Status to set after replying. Defaults to pending.'],
                    ],
                    'required' => ['conversation_id', 'body'],
                ],
            ],
            [
                'name' => 'add_note',
                'description' => 'Add an internal note to a conversation. Notes are only visible to FreeScout users, never sent to the customer.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'conversation_id' => ['type' => 'integer'],
                        'body' => ['type' => 'string'],
                    ],
                    'required' => ['conversation_id', 'body'],
                ],
            ],
            [
                'name' => 'assign_conversation',
                'description' => 'Assign a conversation to a user, or unassign it by omitting user_id / passing null.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'conversation_id' => ['type' => 'integer'],
                        'user_id' => ['type' => ['integer', 'null'], 'description' => 'User to assign to. Omit or set null to unassign.'],
                    ],
                    'required' => ['conversation_id'],
                ],
            ],
            [
                'name' => 'move_conversation',
                'description' => 'Move a conversation to a different mailbox.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'conversation_id' => ['type' => 'integer'],
                        'mailbox_id' => ['type' => 'integer', 'description' => 'Target mailbox ID.'],
                    ],
                    'required' => ['conversation_id', 'mailbox_id'],
                ],
            ],
            [
                'name' => 'change_status',
                'description' => 'Change the status of a conversation (active, pending, closed, spam).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'conversation_id' => ['type' => 'integer'],
                        'status' => ['type' => 'string', 'enum' => ['active', 'pending', 'closed', 'spam']],
                    ],
                    'required' => ['conversation_id', 'status'],
                ],
            ],
            [
                'name' => 'tag_conversation',
                'description' => 'Add tags to a conversation. Requires the FreeScout Tags module to be installed; returns an error otherwise.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'conversation_id' => ['type' => 'integer'],
                        'tags' => ['type' => 'array', 'items' => ['type' => 'string']],
                    ],
                    'required' => ['conversation_id', 'tags'],
                ],
            ],
            [
                'name' => 'untag_conversation',
                'description' => 'Remove tags from a conversation. Requires the FreeScout Tags module to be installed; returns an error otherwise.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'conversation_id' => ['type' => 'integer'],
                        'tags' => ['type' => 'array', 'items' => ['type' => 'string']],
                    ],
                    'required' => ['conversation_id', 'tags'],
                ],
            ],
            [
                'name' => 'has_new_tickets',
                'description' => 'Very fast true/false check for whether any unassigned AND untagged open tickets exist. Intended to be polled cheaply to decide whether a deeper look (list_conversations) is needed, or whether it is safe to wait until the next check.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'mailbox_id' => ['type' => 'integer', 'description' => 'Restrict the check to one mailbox. Omit to check across every mailbox the acting user can access.'],
                    ],
                ],
            ],
            [
                'name' => 'list_users',
                'description' => 'List active FreeScout users, optionally restricted to those with access to a mailbox (useful for choosing an assignee).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'mailbox_id' => ['type' => 'integer'],
                    ],
                ],
            ],
        ];
    }

    public static function call($name, array $arguments, User $actingUser)
    {
        switch ($name) {
            case 'list_mailboxes':
                return self::listMailboxes($actingUser);
            case 'list_conversations':
                return self::listConversations($arguments, $actingUser);
            case 'get_conversation':
                return self::getConversation($arguments, $actingUser);
            case 'create_conversation':
                return self::createConversation($arguments, $actingUser);
            case 'reply_to_conversation':
                return self::replyToConversation($arguments, $actingUser);
            case 'add_note':
                return self::addNote($arguments, $actingUser);
            case 'assign_conversation':
                return self::assignConversation($arguments, $actingUser);
            case 'move_conversation':
                return self::moveConversation($arguments, $actingUser);
            case 'change_status':
                return self::changeStatus($arguments, $actingUser);
            case 'tag_conversation':
                return self::tagConversation($arguments, $actingUser, true);
            case 'untag_conversation':
                return self::tagConversation($arguments, $actingUser, false);
            case 'has_new_tickets':
                return self::hasNewTickets($arguments, $actingUser);
            case 'list_users':
                return self::listUsers($arguments, $actingUser);
            default:
                throw new \InvalidArgumentException("Unknown tool: {$name}");
        }
    }

    private static function listMailboxes(User $user)
    {
        $ids = $user->mailboxesIdsCanView();
        $mailboxes = Mailbox::whereIn('id', $ids)->orderBy('name')->get(['id', 'name', 'email']);

        $data = $mailboxes->map(function (Mailbox $m) {
            return ['id' => $m->id, 'name' => $m->name, 'email' => $m->email];
        })->values()->all();

        return self::textResult(['mailboxes' => $data]);
    }

    private static function listConversations(array $args, User $user)
    {
        $mailboxId = (int) ($args['mailbox_id'] ?? 0);
        if (!$mailboxId) {
            return self::errorResult('mailbox_id is required');
        }
        if (!$user->hasAccessToMailbox($mailboxId)) {
            return self::errorResult('You do not have access to this mailbox');
        }

        $q = Conversation::where('mailbox_id', $mailboxId)->where('state', Conversation::STATE_PUBLISHED);

        $folder = $args['folder'] ?? null;
        if ($folder === 'mine') {
            $q->where('user_id', $user->id);
        } elseif ($folder === 'unassigned') {
            $q->whereNull('user_id');
        } elseif ($folder === 'assigned') {
            $q->whereNotNull('user_id');
        } elseif ($folder === 'closed') {
            $q->where('status', Conversation::STATUS_CLOSED);
        }

        if (!empty($args['status'])) {
            $statusConst = self::statusToConst($args['status']);
            if (!$statusConst) {
                return self::errorResult('status must be one of: '.implode(', ', array_keys(self::$statusMap)));
            }
            $q->where('status', $statusConst);
        } elseif (!in_array($folder, ['closed', 'all'], true)) {
            $q->where('status', '!=', Conversation::STATUS_CLOSED)->where('status', '!=', Conversation::STATUS_SPAM);
        }

        if (!empty($args['query'])) {
            $q->where('subject', 'like', '%'.$args['query'].'%');
        }

        $perPage = min(max((int) ($args['per_page'] ?? 25), 1), 50);
        $page = max((int) ($args['page'] ?? 1), 1);

        $total = $q->count();
        $conversations = $q->orderByDesc('last_reply_at')->orderByDesc('created_at')
            ->skip(($page - 1) * $perPage)->take($perPage)
            ->with(['customer', 'user'])
            ->get();

        $data = $conversations->map(function (Conversation $c) {
            return self::summarize($c);
        })->values()->all();

        return self::textResult([
            'mailbox_id' => $mailboxId,
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'conversations' => $data,
        ]);
    }

    /**
     * Existence-only check (no counting, no row hydration) so it stays cheap
     * enough to poll frequently. Unassigned = user_id null; untagged = no row
     * in the Tags module's conversation_tag pivot (if that module isn't
     * installed, every conversation is treated as untagged).
     */
    private static function hasNewTickets(array $args, User $user)
    {
        $mailboxId = isset($args['mailbox_id']) ? (int) $args['mailbox_id'] : null;

        if ($mailboxId) {
            if (!$user->hasAccessToMailbox($mailboxId)) {
                return self::errorResult('You do not have access to this mailbox');
            }
            $mailboxIds = [$mailboxId];
        } else {
            $mailboxIds = $user->mailboxesIdsCanView();
            if (empty($mailboxIds)) {
                return self::textResult(['has_new_tickets' => false]);
            }
        }

        $q = Conversation::whereIn('mailbox_id', $mailboxIds)
            ->where('state', Conversation::STATE_PUBLISHED)
            ->where('status', '!=', Conversation::STATUS_CLOSED)
            ->where('status', '!=', Conversation::STATUS_SPAM)
            ->whereNull('user_id');

        if (self::tagsModuleAvailable()) {
            $q->whereNotExists(function ($query) {
                $query->from('conversation_tag')
                    ->whereColumn('conversation_tag.conversation_id', 'conversations.id');
            });
        }

        return self::textResult(['has_new_tickets' => $q->exists()]);
    }

    private static function getConversation(array $args, User $user)
    {
        $id = (int) ($args['id'] ?? 0);
        if (!$id) {
            return self::errorResult('id is required');
        }

        $c = Conversation::with(['customer', 'user', 'mailbox'])->find($id);
        if (!$c) {
            return self::errorResult('Conversation not found');
        }
        if (!$user->hasAccessToMailbox($c->mailbox_id)) {
            return self::errorResult('You do not have access to this mailbox');
        }

        $threads = $c->threads()->orderBy('created_at')->get()
            ->filter(function (Thread $t) {
                return $t->state !== Thread::STATE_HIDDEN && $t->state !== Thread::STATE_DRAFT;
            })
            ->map(function (Thread $t) {
                return [
                    'id' => $t->id,
                    'type' => self::$threadTypeNames[$t->type] ?? 'unknown',
                    'body' => $t->body,
                    'created_by' => $t->created_by_user_id
                        ? ['type' => 'user', 'id' => $t->created_by_user_id]
                        : ($t->created_by_customer_id ? ['type' => 'customer', 'id' => $t->created_by_customer_id] : null),
                    'created_at' => optional($t->created_at)->toIso8601String(),
                ];
            })->values()->all();

        $data = self::summarize($c);
        $data['threads'] = $threads;

        return self::textResult($data);
    }

    private static function createConversation(array $args, User $user)
    {
        $mailboxId = (int) ($args['mailbox_id'] ?? 0);
        $email = trim($args['customer_email'] ?? '');
        $subject = trim($args['subject'] ?? '');
        $body = $args['body'] ?? '';

        if (!$mailboxId || !$email || !$subject || !$body) {
            return self::errorResult('mailbox_id, customer_email, subject and body are required');
        }
        if (!$user->hasAccessToMailbox($mailboxId)) {
            return self::errorResult('You do not have access to this mailbox');
        }

        $mailbox = Mailbox::find($mailboxId);
        if (!$mailbox) {
            return self::errorResult('Mailbox not found');
        }

        $customerData = [];
        if (!empty($args['customer_name'])) {
            $parts = preg_split('/\s+/', trim($args['customer_name']), 2);
            $customerData['first_name'] = $parts[0];
            if (!empty($parts[1])) {
                $customerData['last_name'] = $parts[1];
            }
        }

        $customer = Customer::create($email, $customerData);
        if (!$customer) {
            return self::errorResult('Could not create/find a customer for that email address');
        }

        $statusConst = !empty($args['status']) ? self::statusToConst($args['status']) : Conversation::STATUS_ACTIVE;
        if (!$statusConst) {
            return self::errorResult('status must be one of: active, pending, closed');
        }

        $data = [
            'type' => Conversation::TYPE_EMAIL,
            'subject' => $subject,
            'mailbox_id' => $mailboxId,
            'source_type' => Conversation::SOURCE_TYPE_API,
            'source_via' => Conversation::PERSON_USER,
            'state' => Conversation::STATE_PUBLISHED,
            'status' => $statusConst,
        ];
        if (!empty($args['assignee_user_id'])) {
            $assignee = User::find((int) $args['assignee_user_id']);
            if (!$assignee || !$assignee->hasAccessToMailbox($mailboxId)) {
                return self::errorResult('assignee_user_id must be a user with access to this mailbox');
            }
            $data['user_id'] = $assignee->id;
        }

        $threads = [[
            'type' => Thread::TYPE_MESSAGE,
            'body' => $body,
            'created_by_user_id' => $user->id,
            'status' => $statusConst,
        ]];

        $result = Conversation::create($data, $threads, $customer);
        if (!$result) {
            return self::errorResult('Failed to create conversation');
        }

        return self::textResult(self::summarize($result['conversation']->fresh(['customer', 'user'])));
    }

    private static function replyToConversation(array $args, User $user)
    {
        $id = (int) ($args['conversation_id'] ?? 0);
        $body = $args['body'] ?? '';
        if (!$id || !$body) {
            return self::errorResult('conversation_id and body are required');
        }

        $c = Conversation::find($id);
        if (!$c) {
            return self::errorResult('Conversation not found');
        }
        if (!$user->hasAccessToMailbox($c->mailbox_id)) {
            return self::errorResult('You do not have access to this mailbox');
        }

        $data = [
            'type' => Thread::TYPE_MESSAGE,
            'body' => $body,
            'created_by_user_id' => $user->id,
        ];
        if (!empty($args['status'])) {
            $statusConst = self::statusToConst($args['status']);
            if (!$statusConst) {
                return self::errorResult('status must be one of: active, pending, closed');
            }
            $data['status'] = $statusConst;
        }

        $thread = Thread::createExtended($data, $c, $c->customer, true);
        if (!$thread) {
            return self::errorResult('Failed to send reply (this conversation may have no customer to reply to)');
        }

        return self::textResult(self::summarize($c->fresh(['customer', 'user'])) + ['thread_id' => $thread->id]);
    }

    private static function addNote(array $args, User $user)
    {
        $id = (int) ($args['conversation_id'] ?? 0);
        $body = $args['body'] ?? '';
        if (!$id || !$body) {
            return self::errorResult('conversation_id and body are required');
        }

        $c = Conversation::find($id);
        if (!$c) {
            return self::errorResult('Conversation not found');
        }
        if (!$user->hasAccessToMailbox($c->mailbox_id)) {
            return self::errorResult('You do not have access to this mailbox');
        }

        $thread = Thread::createExtended([
            'type' => Thread::TYPE_NOTE,
            'body' => $body,
            'created_by_user_id' => $user->id,
        ], $c, $c->customer, true);

        if (!$thread) {
            return self::errorResult('Failed to add note');
        }

        return self::textResult(self::summarize($c->fresh(['customer', 'user'])) + ['thread_id' => $thread->id]);
    }

    private static function assignConversation(array $args, User $actingUser)
    {
        $id = (int) ($args['conversation_id'] ?? 0);
        $c = Conversation::find($id);
        if (!$c) {
            return self::errorResult('Conversation not found');
        }
        if (!$actingUser->hasAccessToMailbox($c->mailbox_id)) {
            return self::errorResult('You do not have access to this mailbox');
        }

        $userId = (array_key_exists('user_id', $args) && $args['user_id'] !== null)
            ? (int) $args['user_id']
            : Conversation::USER_UNASSIGNED;

        if ($userId !== Conversation::USER_UNASSIGNED) {
            $assignee = User::find($userId);
            if (!$assignee) {
                return self::errorResult('Assignee user not found');
            }
            if (!$assignee->hasAccessToMailbox($c->mailbox_id)) {
                return self::errorResult('Assignee does not have access to this mailbox');
            }
        }

        $c->changeUser($userId, $actingUser);

        return self::textResult(self::summarize($c->fresh(['customer', 'user'])));
    }

    private static function moveConversation(array $args, User $actingUser)
    {
        $id = (int) ($args['conversation_id'] ?? 0);
        $targetMailboxId = (int) ($args['mailbox_id'] ?? 0);

        $c = Conversation::find($id);
        if (!$c) {
            return self::errorResult('Conversation not found');
        }
        if (!$actingUser->hasAccessToMailbox($c->mailbox_id)) {
            return self::errorResult('You do not have access to this mailbox');
        }
        if (!$actingUser->hasAccessToMailbox($targetMailboxId)) {
            return self::errorResult('You do not have access to the target mailbox');
        }

        $target = Mailbox::find($targetMailboxId);
        if (!$target) {
            return self::errorResult('Target mailbox not found');
        }

        $c->moveToMailbox($target, $actingUser);

        return self::textResult(self::summarize($c->fresh(['customer', 'user'])));
    }

    private static function changeStatus(array $args, User $actingUser)
    {
        $id = (int) ($args['conversation_id'] ?? 0);
        $statusConst = self::statusToConst($args['status'] ?? null);
        if (!$statusConst) {
            return self::errorResult('status must be one of: '.implode(', ', array_keys(self::$statusMap)));
        }

        $c = Conversation::find($id);
        if (!$c) {
            return self::errorResult('Conversation not found');
        }
        if (!$actingUser->hasAccessToMailbox($c->mailbox_id)) {
            return self::errorResult('You do not have access to this mailbox');
        }

        $c->changeStatus($statusConst, $actingUser);

        return self::textResult(self::summarize($c->fresh(['customer', 'user'])));
    }

    /**
     * FreeScout core has no Tag model - tags are provided (if at all) by the
     * separate, optional Tags module. That module doesn't put a `tags()`
     * relation on Conversation at all (checked against its actual source);
     * reads/writes go through Modules\Tags\Entities\Tag's static helpers
     * (conversationTags(), attachByName(), detachByName()) instead.
     */
    private static function tagConversation(array $args, User $actingUser, $attach)
    {
        $id = (int) ($args['conversation_id'] ?? 0);
        $tags = $args['tags'] ?? [];
        if (!$id || empty($tags)) {
            return self::errorResult('conversation_id and tags are required');
        }

        $c = Conversation::find($id);
        if (!$c) {
            return self::errorResult('Conversation not found');
        }
        if (!$actingUser->hasAccessToMailbox($c->mailbox_id)) {
            return self::errorResult('You do not have access to this mailbox');
        }

        if (!self::tagsModuleAvailable()) {
            return self::errorResult('Tagging is not available: the FreeScout Tags module does not appear to be installed on this instance.');
        }

        try {
            $tagClass = self::TAG_CLASS;

            foreach ($tags as $tagName) {
                if ($attach) {
                    $tagClass::attachByName($tagName, $c->id);
                } else {
                    $tagClass::detachByName($tagName, $c->id);
                }
            }

            return self::textResult(['conversation_id' => $c->id, 'tags' => self::conversationTagNames($c)]);
        } catch (\Throwable $e) {
            return self::errorResult('Tagging failed: the installed Tags module has a different API than expected ('.$e->getMessage().').');
        }
    }

    private static function listUsers(array $args, User $actingUser)
    {
        $mailboxId = isset($args['mailbox_id']) ? (int) $args['mailbox_id'] : null;

        if ($mailboxId) {
            if (!$actingUser->hasAccessToMailbox($mailboxId)) {
                return self::errorResult('You do not have access to this mailbox');
            }
            $mailbox = Mailbox::find($mailboxId);
            if (!$mailbox) {
                return self::errorResult('Mailbox not found');
            }
            $users = $mailbox->users()->where('users.status', User::STATUS_ACTIVE)->get();
        } else {
            $users = User::where('status', User::STATUS_ACTIVE)->get();
        }

        $data = $users->map(function (User $u) {
            return [
                'id' => $u->id,
                'name' => trim($u->first_name.' '.$u->last_name),
                'email' => $u->email,
                'role' => $u->getRoleName(),
            ];
        })->values()->all();

        return self::textResult(['users' => $data]);
    }

    private static function summarize(Conversation $c)
    {
        return [
            'id' => $c->id,
            'number' => $c->number,
            'subject' => $c->subject,
            'status' => self::statusName($c->status),
            'mailbox_id' => $c->mailbox_id,
            'customer' => $c->customer ? [
                'id' => $c->customer->id,
                'email' => $c->customer->getMainEmail(),
                'name' => $c->customer->getFullName(),
            ] : null,
            'assignee' => $c->user ? [
                'id' => $c->user->id,
                'name' => trim($c->user->first_name.' '.$c->user->last_name),
            ] : null,
            'preview' => $c->preview,
            'tags' => self::tagsModuleAvailable() ? self::conversationTagNames($c) : null,
            'created_at' => optional($c->created_at)->toIso8601String(),
            'last_reply_at' => optional($c->last_reply_at)->toIso8601String(),
        ];
    }

    private static function tagsModuleAvailable()
    {
        return class_exists(self::TAG_CLASS);
    }

    private static function conversationTagNames(Conversation $c)
    {
        $tagClass = self::TAG_CLASS;

        return $tagClass::conversationTags($c)->pluck('name')->values()->all();
    }

    private static function statusToConst($name)
    {
        return self::$statusMap[$name] ?? null;
    }

    private static function statusName($const)
    {
        $name = array_search((int) $const, self::$statusMap, true);
        return $name !== false ? $name : 'unknown';
    }

    private static function textResult($data)
    {
        return [
            'content' => [['type' => 'text', 'text' => json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)]],
            'isError' => false,
        ];
    }

    private static function errorResult($message)
    {
        return [
            'content' => [['type' => 'text', 'text' => $message]],
            'isError' => true,
        ];
    }
}
