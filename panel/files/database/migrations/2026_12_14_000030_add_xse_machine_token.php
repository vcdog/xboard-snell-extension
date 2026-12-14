<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('xse_native_scopes',fn(Blueprint $t)=>$t->text('machine_token_enc')->nullable());
    }
    public function down(): void {
        // Authentication continues to use token_hash in both versions.
        Schema::table('xse_native_scopes',fn(Blueprint $t)=>$t->dropColumn('machine_token_enc'));
    }
};
