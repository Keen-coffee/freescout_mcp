@extends('layouts.app')
@section('title', 'Authorize FreeScout access')
@section('content')
<div class="container">
    <h2>Connect {{ $name }} to FreeScout?</h2>
    <p>Signed in as {{ $user->email }}. Continue only if you started this connection in {{ $name }}.</p>
    <p>The selected data may be sent to {{ $name }}. Access lasts up to 90 days, including when you are offline.
        Your FreeScout administrator can revoke it under Manage → MCP Server.</p>
    <form method="POST" action="{{ route('mcp.consent') }}">
        {{ csrf_field() }}
        <input type="hidden" name="nonce" value="{{ $nonce }}">
        @include('mcp::permissions')
        <button class="btn btn-default" name="decision" value="deny">Cancel</button>
        <button class="btn btn-primary" name="decision" value="allow">Allow selected access</button>
    </form>
</div>
@endsection
