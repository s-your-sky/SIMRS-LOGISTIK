<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('team_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            $table->string('target_role', 40)->default('all')->index();
            $table->text('message');
            $table->timestamps();
        });

        Schema::create('role_tasks', function (Blueprint $table): void {
            $table->id();
            $table->string('target_role', 40)->index();
            $table->string('title');
            $table->string('priority', 20)->default('medium'); // high, medium, low
            $table->date('due_date')->nullable();
            $table->string('action_url')->nullable();
            $table->boolean('is_completed')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('role_tasks');
        Schema::dropIfExists('team_messages');
    }
};
