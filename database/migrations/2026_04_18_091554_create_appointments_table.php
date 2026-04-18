<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_id')->constrained()->cascadeOnDelete();
            $table->string('patient_id', 20);
            $table->string('full_name', 200);
            $table->string('email');
            $table->dateTime('appointment_date');
            $table->enum('visit_type', ['new_patient', 'follow_up', 'urgent', 'telehealth']);
            $table->timestamps();
            $table->index('import_id');
            $table->index('patient_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('appointments');
    }
};
