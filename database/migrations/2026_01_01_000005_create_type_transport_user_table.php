<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('type_transport_user', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('type_transport_id')->constrained('types_autorisation')->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['user_id', 'type_transport_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('type_transport_user');
    }
};
