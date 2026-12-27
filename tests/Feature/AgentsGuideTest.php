<?php

use App\Support\Mcp\VatMcpServer;

it('lists exactly the tools of the MCP server in agents.md', function () {
    preg_match('/^### Tools$(.*?)^## /ms', file_get_contents(public_path('agents.md')), $section);
    preg_match_all('/^\| `([a-z_]+)` \|/m', $section[1] ?? '', $rows);

    expect($rows[1])->toEqualCanonicalizing(VatMcpServer::toolNames());
});
