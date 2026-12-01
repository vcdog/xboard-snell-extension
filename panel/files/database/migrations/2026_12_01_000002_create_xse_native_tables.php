<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('xse_native_scopes', function (Blueprint $t) {
            $t->id();
            $t->string('name',100);
            $t->string('kind',16);
            $t->string('token_hash',64)->unique();
            $t->boolean('enabled')->default(false);
            $t->unsignedBigInteger('last_seen')->default(0);
        });
        Schema::create('xse_native_nodes', function (Blueprint $t) {
            $t->unsignedBigInteger('node_id')->primary();
            $t->unsignedBigInteger('scope_id')->index();
            $t->string('endpoint_hash',64)->unique();
            $t->text('derivation_key_enc');
            $t->boolean('enabled')->default(false);
        });
        Schema::create('xse_native_receipts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('scope_id');
            $t->unsignedBigInteger('node_id');
            $t->string('report_id',32);
            $t->string('digest',64);
            $t->longText('payload');
            $t->unsignedBigInteger('received_at');
            $t->unique(['scope_id','report_id']);
            $t->index(['node_id','received_at']);
        });
    }
    public function down(): void
    {
        // Destructive rollback: disable scopes, drain nodes and export receipts first.
        Schema::dropIfExists('xse_native_receipts');
        Schema::dropIfExists('xse_native_nodes');
        Schema::dropIfExists('xse_native_scopes');
    }
};
