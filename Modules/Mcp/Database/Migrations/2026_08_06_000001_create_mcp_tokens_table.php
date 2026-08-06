<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateMcpTokensTable extends Migration
{
    public function up()
    {
        Schema::create('mcp_tokens', function (Blueprint $table) {
            $table->increments('id');
            // Human-readable label shown in Manage > MCP Server (e.g. "Claude Desktop").
            $table->string('name');
            // Only the SHA-256 hash is stored; the plain token is shown once at creation time.
            $table->string('token_hash', 64)->unique();
            // FreeScout user the token acts as: permissions, mailbox access and
            // "created_by"/"replied by" attribution all come from this user.
            $table->unsignedInteger('user_id');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();

            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
        });
    }

    public function down()
    {
        Schema::dropIfExists('mcp_tokens');
    }
}
