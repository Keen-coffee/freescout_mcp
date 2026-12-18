<?php

namespace Modules\Mcp\Entities;

use App\User;
use Illuminate\Database\Eloquent\Model;

class McpToken extends Model
{
    protected $table = 'mcp_tokens';

    protected $fillable = ['name', 'token_hash', 'user_id', 'scopes', 'mailbox_ids',
        'expires_at', 'client_id', 'resource', 'challenge', 'refresh_hash', 'refresh_until'];

    protected $dates = ['last_used_at', 'expires_at', 'refresh_until'];
    protected $casts = ['scopes' => 'array', 'mailbox_ids' => 'array'];
    protected $hidden = ['token_hash', 'refresh_hash', 'challenge'];

    const PERMISSIONS = [
        'tickets:read' => 'Read tickets and customer details',
        'notes:read' => 'Read internal notes',
        'users:read' => 'List mailbox staff and their email addresses',
        'tickets:write' => 'Assign, move and change ticket status',
        'tickets:reply' => 'Send customer replies',
        'tickets:create' => 'Create tickets and email customers',
        'notes:write' => 'Add internal notes',
        'tags:write' => 'Add and remove tags',
    ];

    public function allows($scope)
    {
        // Only pre-upgrade, manually issued credentials have NULL scopes.
        return ($this->client_id === null && $this->getOriginal('scopes') === null && $this->scopes === null)
            || in_array($scope, $this->scopes ?: [], true);
    }

    public function mailboxIds(User $user)
    {
        $ids = $user->mailboxesIdsCanView();
        return $this->mailbox_ids === null && $this->client_id === null
            ? $ids : array_values(array_intersect($ids, $this->mailbox_ids ?: []));
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
