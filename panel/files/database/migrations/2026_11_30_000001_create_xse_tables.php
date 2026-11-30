<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('xse_agents', function (Blueprint $t) {
            $t->id(); $t->string('name', 100);
            $t->boolean('enabled')->default(true);
            $t->boolean('billing')->default(false);
            $t->string('enroll_hash', 64)->nullable(); $t->unsignedBigInteger('enroll_expires')->nullable();
            $t->string('token_hash', 64)->nullable();
            $t->unsignedInteger('public_start'); $t->unsignedInteger('public_end');
            $t->unsignedInteger('backend_start'); $t->unsignedInteger('backend_end');
            $t->unsignedBigInteger('last_seen')->default(0);
            $t->text('versions')->nullable(); $t->string('agent_version', 64)->nullable();
        });
        Schema::create('xse_instances', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('agent_id'); $t->unsignedBigInteger('node_id'); $t->unsignedBigInteger('user_id');
            $t->unsignedInteger('port'); $t->unsignedInteger('backend_port');
            $t->text('psk_enc'); $t->text('shadow_enc');
            $t->string('config_hash',64); $t->unsignedBigInteger('revision')->default(1);
            $t->boolean('desired')->default(false); $t->boolean('ready')->default(false);
            $t->unsignedBigInteger('last_report')->default(0); $t->string('fault',64)->default('pending');
            $t->unsignedBigInteger('observed_u')->default(0); $t->unsignedBigInteger('observed_d')->default(0);
            $t->unsignedBigInteger('charged_u')->default(0); $t->unsignedBigInteger('charged_d')->default(0);
            $t->unique(['node_id','user_id']); $t->unique(['agent_id','port']); $t->unique(['agent_id','backend_port']);
            $t->index(['agent_id','desired']);
        });
    }
    public function down(): void
    {
        // Do not run while any Snell agent or node is enabled. This removes secrets and the ledger.
        Schema::dropIfExists('xse_instances'); Schema::dropIfExists('xse_agents');
    }
};
