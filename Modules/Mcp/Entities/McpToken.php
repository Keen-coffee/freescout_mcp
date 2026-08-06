<?php

namespace Modules\Mcp\Entities;

use App\User;
use Illuminate\Database\Eloquent\Model;

class McpToken extends Model
{
    protected $table = 'mcp_tokens';

    protected $fillable = ['name', 'token_hash', 'user_id'];

    protected $dates = ['last_used_at'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
