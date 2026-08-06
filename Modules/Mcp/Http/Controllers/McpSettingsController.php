<?php

namespace Modules\Mcp\Http\Controllers;

use App\Http\Controllers\Controller;
use App\User;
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

        return view('mcp::settings.index', compact('tokens', 'users', 'newToken'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:191',
            'user_id' => 'required|exists:users,id',
        ]);

        $plainToken = 'fsmcp_'.Str::random(48);

        McpToken::create([
            'name' => $request->name,
            'token_hash' => hash('sha256', $plainToken),
            'user_id' => $request->user_id,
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
