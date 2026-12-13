<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_log_archives', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->binary('payload');
            $table->unsignedInteger('entry_count');
            $table->string('sha256', 64);
            $table->timestamp('archived_at')->useCurrent();
            $table->index('archived_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_log_archives');
    }
};
