@extends('layouts.app')

@section('title', __('MCP Server'))

@section('content')
<div class="container">
    <h2>{{ __('MCP Server') }}</h2>
    <p class="text-muted">
        {{ __('Connect Claude, ChatGPT or any MCP-capable AI assistant to this FreeScout instance.') }}
    </p>

    <div class="well">
        <strong>{{ __('Endpoint') }}:</strong> <code>{{ url('/mcp') }}</code><br>
        <strong>{{ __('Auth') }}:</strong> OAuth with automatic registration (ChatGPT or Claude), or <code>Authorization: Bearer &lt;token&gt;</code> (Claude).
        <p>OAuth is available to {{ config('mcp.allow_staff_oauth') ? 'active staff' : 'administrators only' }}. Each user selects mailboxes and permissions when connecting.</p>
    </div>

    @if ($newToken)
        <div class="alert alert-success">
            <strong>{{ __('New token created') }}.</strong>
            {{ __('Copy it now - it will not be shown again') }}:<br>
            <code style="user-select:all;">{{ $newToken }}</code>
        </div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger">
            <ul style="margin:0;">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <table class="table">
        <thead>
            <tr>
                <th>{{ __('Name') }}</th>
                <th>{{ __('Acting as user') }}</th>
                <th>{{ __('Last used') }}</th>
                <th>{{ __('Created') }}</th>
                <th>Access / expiration</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($tokens as $token)
                <tr>
                    <td>{{ $token->name }}</td>
                    <td>{{ $token->user ? trim($token->user->first_name.' '.$token->user->last_name) : __('(deleted user)') }}</td>
                    <td>{{ $token->last_used_at ? $token->last_used_at->diffForHumans() : __('never') }}</td>
                    <td>{{ $token->created_at->format('Y-m-d') }}</td>
                    <td>
                        @if ($token->scopes === null)
                            Legacy: full access, no expiration. Replace and revoke.
                        @else
                            {{ implode(', ', $token->scopes) }}<br>
                            Mailbox IDs: {{ implode(', ', $token->mailbox_ids) }}<br>
                            {{ $token->challenge ? 'Pending until' : 'Expires' }}: {{ $token->refresh_until ?: $token->expires_at }}
                        @endif
                    </td>
                    <td>
                        <form method="POST" action="{{ route('mcp.settings.tokens.destroy', $token->id) }}" onsubmit="return confirm('{{ __('Revoke this token?') }}');" style="display:inline;">
                            {{ csrf_field() }}
                            {{ method_field('DELETE') }}
                            <button type="submit" class="btn btn-xs btn-danger">{{ __('Revoke') }}</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="text-muted">{{ __('No tokens yet.') }}</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <h4>{{ __('Create new token') }}</h4>
    <form method="POST" action="{{ route('mcp.settings.tokens.store') }}" class="form-inline">
        {{ csrf_field() }}
        <div class="form-group">
            <label>{{ __('Name') }}</label>
            <input type="text" name="name" class="form-control" placeholder="{{ __('e.g. Claude Desktop') }}" required>
        </div>
        <div class="form-group">
            <label>{{ __('Acting as') }}</label>
            <select name="user_id" class="form-control" required>
                @foreach ($users as $user)
                    <option value="{{ $user->id }}">{{ trim($user->first_name.' '.$user->last_name) }} ({{ $user->email }})</option>
                @endforeach
            </select>
        </div>
        <label>Days until expiration <input type="number" name="days" min="1" max="365" value="90" required></label>
        @include('mcp::permissions')
        <button type="submit" class="btn btn-primary">{{ __('Create token') }}</button>
    </form>
</div>
@endsection
