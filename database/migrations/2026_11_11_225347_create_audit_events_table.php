<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();

            // Null once the actor's account is gone; the record of what
            // happened must outlive them, so it is never cascaded away.
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();

            // Denormalised on purpose: an audit entry has to stay readable
            // after the actor is deleted and their name is no longer joinable.
            $table->string('actor_name');

            $table->string('action');
            $table->string('subject')->nullable();
            $table->json('context')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_events');
    }
};
