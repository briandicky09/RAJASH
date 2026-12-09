<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AiInsight extends Model
{
    use HasFactory;

    protected $fillable = [
        'period_type',
        'periode',
        'reference_date',
        'prediction_engine',
        'insight_engine',
        'model_used',
        'predicted_tomorrow_tx',
        'predicted_tomorrow_galon',
        'predictions',
        'insight',
        'financial_context',
        'is_refresh',
    ];

    protected function casts(): array
    {
        return [
            'reference_date' => 'date:Y-m-d',
            'predicted_tomorrow_tx' => 'float',
            'predicted_tomorrow_galon' => 'float',
            'predictions' => 'array',
            'insight' => 'array',
            'financial_context' => 'array',
            'is_refresh' => 'boolean',
        ];
    }
}
