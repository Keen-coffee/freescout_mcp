<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

class AddMcpCloudAccess extends Migration
{
    public function up()
    {
        Schema::table('mcp_tokens', function (Blueprint $table) {
            $table->text('scopes')->nullable();
            $table->text('mailbox_ids')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->string('client_id', 128)->nullable();
            $table->text('resource')->nullable();
            $table->string('challenge', 43)->nullable();
            $table->string('refresh_hash', 64)->nullable()->unique();
            $table->timestamp('refresh_until')->nullable();
        });
        Schema::create('mcp_clients', function (Blueprint $table) {
            $table->string('id', 64)->primary();
            $table->string('secret_hash', 64)->nullable();
            $table->string('method', 32);
            $table->string('redirect_uri', 255);
        });
        Schema::create('mcp_sends', function (Blueprint $table) {
            $table->string('fingerprint', 64)->primary();
            $table->dateTime('expires_at')->index();
        });
    }

    public function down()
    {
        // Never turn a scoped credential into an unrestricted legacy token.
        DB::table('mcp_tokens')->whereNotNull('scopes')->delete();
        Schema::dropIfExists('mcp_sends');
        Schema::dropIfExists('mcp_clients');
        Schema::table('mcp_tokens', function (Blueprint $table) {
            $table->dropUnique(['refresh_hash']);
            $table->dropColumn(['scopes', 'mailbox_ids', 'expires_at', 'client_id',
                'resource', 'challenge', 'refresh_hash', 'refresh_until']);
        });
    }
}
