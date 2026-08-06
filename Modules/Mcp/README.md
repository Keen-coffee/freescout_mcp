# FreeScout MCP Server

A FreeScout module that exposes conversations (tickets) to AI assistants —
Claude, ChatGPT, or any other [Model Context Protocol](https://modelcontextprotocol.io)
client — as a set of tools: list mailboxes, search/read conversations, create
tickets, reply, add internal notes, assign, move between mailboxes, change
status, and tag/untag (if the FreeScout Tags module is installed).

It runs entirely inside your existing FreeScout installation and talks to
FreeScout's own Eloquent models directly (`Conversation`, `Thread`,
`Mailbox`, `Customer`) — no separate FreeScout API module required. Actions
taken through it (replies, status changes, assignments) go through the same
model methods the FreeScout web UI uses, so notifications and outgoing
emails behave the same way they would if a user did it by hand.

## Install

1. Copy the `Mcp` folder into your FreeScout installation's `Modules/`
   directory, so you have `Modules/Mcp/module.json`.
2. In FreeScout, go to **Manage > Modules** and activate **Mcp**. This runs
   the module's migration, creating the `mcp_tokens` table.
3. Go to **Manage > MCP Server**, and create a token:
   - **Name**: a label for the client, e.g. "Claude".
   - **Acting as**: the FreeScout user whose permissions and mailbox access
     the token will use. All actions taken via this token (replies,
     assignments, etc.) are attributed to this user.
4. Copy the generated token — it is only shown once.

## Connect a client

The server is reachable at:

```
POST https://your-freescout-domain/mcp
Authorization: Bearer <token>
```

It implements the MCP [Streamable HTTP transport](https://modelcontextprotocol.io/specification/2025-03-26/basic/transports)
(JSON responses only, no SSE stream).

- **Claude.ai / Claude Desktop**: Settings → Connectors → Add custom
  connector, using the URL above and the token as a bearer credential.
- **Clients that only support local (stdio) MCP servers**: run a bridge such
  as [`mcp-remote`](https://www.npmjs.com/package/mcp-remote), pointing it at
  the URL/token above.

## Tools

| Tool | Description |
|---|---|
| `list_mailboxes` | Mailboxes the acting user can access. |
| `list_conversations` | List/search conversations in a mailbox (folder, status, subject query, pagination). |
| `get_conversation` | Full conversation detail, including thread/message history. |
| `create_conversation` | Create a new ticket to a customer email. |
| `reply_to_conversation` | Reply to the customer (sends a real email). |
| `add_note` | Add an internal note (not sent to the customer). |
| `assign_conversation` | Assign or unassign a conversation. |
| `move_conversation` | Move a conversation to a different mailbox. |
| `change_status` | Set status: active, pending, closed, spam. |
| `tag_conversation` / `untag_conversation` | Requires the separate FreeScout Tags module; returns a clear error if it isn't installed. |
| `list_users` | Active users, optionally scoped to a mailbox (for picking an assignee). |

## Notes / limitations

- FreeScout core ships no built-in API-key auth and no `Tag` model —
  both are addressed above (module-issued tokens; graceful tagging
  fallback). If you install the official Tags module, tagging works as long
  as it exposes a `tags()` relation on `Conversation`.
- Every tool call enforces the acting user's real mailbox access
  (`User::hasAccessToMailbox()`), so a token can only be used against
  mailboxes that user is a member of (or all mailboxes, if that user is an
  admin).
- Built and tested against FreeScout `master` (Laravel 5.5, PHP >= 7.1) as
  of 2026-08.
