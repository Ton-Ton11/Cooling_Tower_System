<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChecklistTemplateItem extends Model
{
    public const CATEGORY_MATERIAL = 'material';
    public const CATEGORY_HAND_TOOL = 'hand_tool';
    public const CATEGORY_POWER_TOOL = 'power_tool';

    public const CATEGORIES = [
        self::CATEGORY_MATERIAL,
        self::CATEGORY_HAND_TOOL,
        self::CATEGORY_POWER_TOOL,
    ];

    protected $table = 'checklist_template_items';

    protected $fillable = [
        'checklist_template_id',
        'inventory_item_id',
        'category',
        'default_quantity',
    ];

    protected function casts(): array
    {
        return [
            'checklist_template_id' => 'integer',
            'inventory_item_id' => 'integer',
            'default_quantity' => 'integer',
        ];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(ChecklistTemplate::class, 'checklist_template_id', 'id');
    }

    public function inventoryItem(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id', 'item_id');
    }
}
