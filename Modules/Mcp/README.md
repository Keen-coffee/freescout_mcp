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

## Install or upgrade to 1.1

1. Back up the database and module. Copy `Modules/Mcp` into the FreeScout
   installation. On first install activate **Mcp** under **Manage → Modules**.
2. For an upgrade, run these commands as the FreeScout service user from the
   installation root before reopening access:

   ```sh
   php artisan module:migrate Mcp --force
   php artisan cache:clear
   php artisan config:clear
   php artisan route:clear
   php artisan view:clear
   ```

3. In **Manage → MCP Server**, replace and revoke legacy tokens. They retain
   full tool access under the acting user's permissions and have no expiration.
   Rolling back the migration deletes scoped credentials to avoid widening access.

## Cloud deployment

Use a dedicated HTTPS hostname at the domain root. Set FreeScout's `APP_URL`
to that exact origin, for example `https://support.example.com`. Configure a
trusted certificate, HTTPS-only access, correct proxy IP handling and secure
session cookies. Forward `Authorization` (Bearer and Basic), `MCP-Protocol-Version`
and `Origin`. Route the following paths to FreeScout without caching, browser
challenges or proxy login redirects. The consent page uses FreeScout's own
login, session and CSRF protection.

```text
GET  /.well-known/oauth-protected-resource
GET  /.well-known/oauth-protected-resource/mcp
GET  /.well-known/oauth-authorization-server
POST /mcp/oauth/register
GET, POST /mcp/oauth/authorize
POST /mcp/oauth/token
POST /mcp/oauth/revoke
POST /mcp
```

Some web servers intercept `/.well-known/` for certificate challenges. Route
the OAuth paths above explicitly. Test externally before connecting:

```sh
base=https://support.example.com
curl -i "$base/.well-known/oauth-protected-resource/mcp"
curl -i "$base/.well-known/oauth-authorization-server"
curl -i -X POST "$base/mcp" -H 'Content-Type: application/json' -d '{}'
```

Expect two JSON `200` responses with the correct public URLs, then `401` with
`WWW-Authenticate: Bearer resource_metadata=...`. A browser GET to `/mcp`
can return `405`; this server uses JSON Streamable HTTP without SSE.
Supported protocol revisions: 2025-03-26, 2025-06-18 and 2025-11-25.

## Connect ChatGPT or Claude

- [ChatGPT](https://developers.openai.com/api/docs/guides/custom-mcp-server):
  add a custom MCP server using `https://support.example.com/mcp`, OAuth
  and dynamic client registration (DCR). Leave manual credentials empty.
  The advertised issuer identification supports the stable callback
  `https://chatgpt.com/connector_platform_oauth_redirect`. If ChatGPT shows
  `https://chatgpt.com/connector/oauth/<callback_id>`, set `MCP_CHATGPT_CALLBACK`
  in FreeScout's `.env` to that exact URL, clear config and register again.
- [Claude](https://support.claude.com/en/articles/11175166): add a custom web
  connector at the same URL, choose OAuth and automatic registration (DCR).
  The accepted callback is `https://claude.ai/api/mcp/auth_callback`.

Sign in to FreeScout, select a test mailbox and start with only ticket reading.
Ask the assistant to list mailboxes and read a test ticket. Confirm that no
other mailboxes, notes or write tools are visible. Reconnect to change grants.
Only admins can authorize OAuth by default. Set `MCP_ALLOW_STAFF_OAUTH=true`
and clear config to let active staff grant access within their permissions.
Enable this only if staff are authorized to share customer data with these services.

OAuth uses authorization codes with S256 PKCE, a single `/mcp` audience,
one-hour access tokens and rotating refresh tokens with a 90-day grant lifetime.
`mcp` and `offline_access` are connector scopes. FreeScout applies finer tool
and mailbox permissions on every request. Administrators can revoke a grant
under **Manage → MCP Server**. Registration accepts one exact callback per
client and supports `none`, `client_secret_basic` and `client_secret_post`.

### Manual bearer credentials

For Claude or other clients that accept headers, create a token in **Manage →
MCP Server**. Select the acting user, mailboxes, access and expiration (1–365
days). Copy the token once and use `Authorization: Bearer <token>`. For Claude's
API key option select **Authorization: Bearer** and paste only the token. Everyone
using a shared credential acts as the same FreeScout user.

## Tools

| Tool | Description |
|---|---|
| `list_mailboxes` | Mailboxes the acting user can access. |
| `list_conversations` | List/search conversations in a mailbox (folder, status, subject query, pagination). |
| `get_conversation` | Published messages, newest first; `page` and `per_page` (default 20, max 50). Notes require explicit permission. |
| `has_new_tickets` | Check for unassigned and untagged open tickets in accessible mailboxes. |
| `create_conversation` | Create a new ticket to a customer email. |
| `reply_to_conversation` | Reply to the customer (sends a real email). |
| `add_note` | Add an internal note (not sent to the customer). |
| `assign_conversation` | Assign or unassign a conversation. |
| `move_conversation` | Move a conversation to a different mailbox. |
| `change_status` | Set status: active, pending, closed, spam. |
| `tag_conversation` / `untag_conversation` | Requires the separate FreeScout Tags module; returns a clear error if it isn't installed. |
| `list_users` | Active staff belonging to permitted mailboxes. |

## Notes / limitations

- Keep client confirmation enabled for writes. Ticket content is untrusted.
  Identical sends by the same user to the same target are blocked for five
  minutes, including after an uncertain failure. Check delivery before retrying.
- Tool name, user ID, connection ID and outcome go to the application log.
  Use a persistent shared cache for rate limits (120 requests per connection,
  240 per user and per IP each minute; registration 20 per IP each minute).
- The Tags module is optional. The integration uses `Tag::conversationTags`,
  `attachByName` and `detachByName`.
- From the repository root run `php tests/cloud.php /path/to/vendor/autoload.php`
  with Laravel 5.5, PHP 7.4 and PDO SQLite in an isolated environment. The
  tests use an in-memory database and stand-ins for FreeScout models. Test
  real connector login and email delivery separately in staging.
