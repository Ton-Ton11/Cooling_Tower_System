<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ToolChecklist extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'Pending';
    public const STATUS_PARTIALLY_APPROVED = 'Partially Approved';
    public const STATUS_APPROVED = 'Approved';
    public const STATUS_PARTIALLY_COMPLETED = 'Partially Completed';
    public const STATUS_COMPLETED = 'Completed';

    protected $table = 'tool_checklists';
    protected $primaryKey = 'checklist_id';
    public $incrementing = true;
    protected $keyType = 'int';

    protected $fillable = [
        'booking_id',
        'technician_id',
        'team_id',
        'checklist_template_id',
        'status',
        'notes',
        'partially_approved_by',
        'partially_approved_at',
        'approved_by',
        'approved_at',
        'partially_completed_by',
        'partially_completed_at',
        'completed_by',
        'completed_at',
    ];

    protected $casts = [
        'checklist_id' => 'integer',
        'booking_id' => 'integer',
        'technician_id' => 'integer',
        'team_id' => 'integer',
        'checklist_template_id' => 'integer',
        'partially_approved_by' => 'integer',
        'approved_by' => 'integer',
        'partially_completed_by' => 'integer',
        'completed_by' => 'integer',
        'partially_approved_at' => 'datetime',
        'approved_at' => 'datetime',
        'partially_completed_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function booking()
    {
        return $this->belongsTo(Booking::class, 'booking_id', 'booking_id');
    }

    public function technician()
    {
        return $this->belongsTo(User::class, 'technician_id', 'user_id');
    }

    public function team()
    {
        return $this->belongsTo(TechnicianTeam::class, 'team_id', 'team_id');
    }

    public function template()
    {
        return $this->belongsTo(ChecklistTemplate::class, 'checklist_template_id', 'id');
    }

    public function partiallyApprovedBy()
    {
        return $this->belongsTo(User::class, 'partially_approved_by', 'user_id');
    }

    public function approvedBy()
    {
        return $this->belongsTo(User::class, 'approved_by', 'user_id');
    }

    public function partiallyCompletedBy()
    {
        return $this->belongsTo(User::class, 'partially_completed_by', 'user_id');
    }

    public function completedBy()
    {
        return $this->belongsTo(User::class, 'completed_by', 'user_id');
    }

    public function items()
    {
        return $this->hasMany(ToolChecklistItem::class, 'checklist_id', 'checklist_id');
    }
}
