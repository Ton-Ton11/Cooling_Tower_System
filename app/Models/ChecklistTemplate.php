<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChecklistTemplate extends Model
{
    protected $table = 'checklist_templates';

    protected $fillable = [
        'name',
        'service_id',
        'created_by',
        'is_active',
        'archived_at',
    ];

    protected function casts(): array
    {
        return [
            'service_id' => 'integer',
            'created_by' => 'integer',
            'is_active' => 'boolean',
            'archived_at' => 'datetime',
        ];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class, 'service_id', 'service_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'user_id');
    }

    public function unitTypes(): BelongsToMany
    {
        return $this->belongsToMany(
            UnitType::class,
            'checklist_template_unit_types',
            'checklist_template_id',
            'unit_type_id'
        )->withTimestamps();
    }

    public function items(): HasMany
    {
        return $this->hasMany(ChecklistTemplateItem::class, 'checklist_template_id', 'id');
    }

    public function checklists(): HasMany
    {
        return $this->hasMany(ToolChecklist::class, 'checklist_template_id', 'id');
    }
}
