<?php

namespace Modules\Mcp\Http\Controllers;

use App\Http\Controllers\Controller;
use App\User;
use App\Mailbox;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Modules\Mcp\Entities\McpToken;

class McpSettingsController extends Controller
{
    public function index(Request $request)
    {
        $tokens = McpToken::with('user')->orderByDesc('created_at')->get();
        $users = User::where('status', User::STATUS_ACTIVE)->orderBy('first_name')->get();
        $newToken = $request->session()->pull('mcp_new_token');

        $mailboxes = Mailbox::orderBy('name')->get();
        return view('mcp::settings.index', compact('tokens', 'users', 'newToken', 'mailboxes'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:191',
            'user_id' => 'required|exists:users,id',
            'mailbox_ids' => 'required|array|min:1',
            'mailbox_ids.*' => 'integer|exists:mailboxes,id',
            'scopes' => 'array',
            'scopes.*' => 'string|in:'.implode(',', array_keys(McpToken::PERMISSIONS)),
            'days' => 'required|integer|min:1|max:365',
        ]);

        $user = User::where('status', User::STATUS_ACTIVE)->findOrFail($request->user_id);
        if (array_diff($request->mailbox_ids, $user->mailboxesIdsCanView())) {
            return back()->withErrors(['mailbox_ids' => 'Select only mailboxes the acting user can access.']);
        }
        $plainToken = 'fsmcp_'.Str::random(48);

        McpToken::create([
            'name' => $request->name,
            'token_hash' => hash('sha256', $plainToken),
            'user_id' => $request->user_id,
            'mailbox_ids' => array_map('intval', $request->mailbox_ids),
            'scopes' => array_values(array_unique(array_merge(['tickets:read'], $request->input('scopes', [])))),
            'expires_at' => now()->addDays((int) $request->days),
        ]);

        return redirect()->route('mcp.settings.index')
            ->with('mcp_new_token', $plainToken)
            ->with('flash_success_floating', __('MCP token created'));
    }

    public function destroy($id)
    {
        McpToken::findOrFail($id)->delete();

        return redirect()->route('mcp.settings.index')
            ->with('flash_success_floating', __('MCP token revoked'));
    }
}
