<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ServiceForecast extends Model
{
    use HasFactory;

    protected $table = 'service_forecasts';
    protected $primaryKey = 'forecast_id';
    public $incrementing = true;
    protected $keyType = 'int';

    protected $fillable = [
        'user_id',
        'source_booking_id',
        'source_service_name',
        'recommended_service_id',
        'recommended_service_name',
        'unit_summary',
        'last_service_date',
        'predicted_due_date',
        'base_interval_days',
        'adjusted_interval_days',
        'wear_factor',
        'urgency_level',
        'cycle_count',
        'last_reminded_due_date',
        'recommendation_reason',
        'reminder_sent_at',
        'alert_acknowledged_at',
        'manually_adjusted_by',
        'manually_adjusted_at',
        'adjustment_note',
    ];

    protected $casts = [
        'forecast_id' => 'integer',
        'user_id' => 'integer',
        'source_booking_id' => 'integer',
        'recommended_service_id' => 'integer',
        'last_service_date' => 'date',
        'predicted_due_date' => 'date',
        'base_interval_days' => 'integer',
        'adjusted_interval_days' => 'integer',
        'wear_factor' => 'float',
        'cycle_count' => 'integer',
        'last_reminded_due_date' => 'date',
        'reminder_sent_at' => 'datetime',
        'alert_acknowledged_at' => 'datetime',
        'manually_adjusted_by' => 'integer',
        'manually_adjusted_at' => 'datetime',
    ];

    public function customer()
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    public function sourceBooking()
    {
        return $this->belongsTo(Booking::class, 'source_booking_id', 'booking_id');
    }

    public function recommendedService()
    {
        return $this->belongsTo(Service::class, 'recommended_service_id', 'service_id');
    }

    public function adjustedBy()
    {
        return $this->belongsTo(User::class, 'manually_adjusted_by', 'user_id');
    }
}
