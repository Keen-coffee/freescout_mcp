<fieldset>
    <legend>Mailboxes (choose at least one)</legend>
    @foreach ($mailboxes as $mailbox)
        <div><label><input type="checkbox" name="mailbox_ids[]" value="{{ $mailbox->id }}"> {{ $mailbox->name }} ({{ $mailbox->email }})</label></div>
    @endforeach
</fieldset>
<fieldset>
    <legend>Permissions</legend>
    @foreach (\Modules\Mcp\Entities\McpToken::PERMISSIONS as $scope => $label)
        <div><label><input type="checkbox" name="scopes[]" value="{{ $scope }}" {{ $scope === 'tickets:read' ? 'checked disabled' : '' }}> {{ $label }}</label></div>
    @endforeach
</fieldset>
