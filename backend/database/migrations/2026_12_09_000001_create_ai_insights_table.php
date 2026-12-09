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
        if (Schema::hasTable('ai_insights')) {
            return;
        }

        Schema::create('ai_insights', function (Blueprint $table) {
            $table->id();
            $table->string('period_type', 20)->default('monthly');
            $table->string('periode', 120)->index();
            $table->date('reference_date')->nullable()->index();
            $table->string('prediction_engine', 50);
            $table->string('insight_engine', 50);
            $table->string('model_used', 100)->default('Random Forest Regressor');
            $table->decimal('predicted_tomorrow_tx', 8, 2)->nullable();
            $table->decimal('predicted_tomorrow_galon', 8, 2)->nullable();
            $table->json('predictions');
            $table->json('insight');
            $table->json('financial_context')->nullable();
            $table->boolean('is_refresh')->default(false);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ai_insights');
    }
};
