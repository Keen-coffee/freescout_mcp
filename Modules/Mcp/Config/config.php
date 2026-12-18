<?php

return [
    'name' => 'Mcp',
    'allow_staff_oauth' => env('MCP_ALLOW_STAFF_OAUTH', false),
    'chatgpt_callback' => env('MCP_CHATGPT_CALLBACK', 'https://chatgpt.com/connector_platform_oauth_redirect'),
];
