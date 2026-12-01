<?php

namespace App\Models\Nutrition;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DietPlanMeal extends Model
{
    protected $table = 'diet_plan_meals';

    protected $fillable = [
        'diet_plan_id',
        'meal_slot',
        'timing',
        'focus',
        'sort_order',
        'day_index',
    ];

    /**
     * Get the diet plan this meal belongs to.
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(DietPlan::class, 'diet_plan_id');
    }

    /**
     * Get all items in this meal.
     */
    public function items(): HasMany
    {
        return $this->hasMany(DietPlanItem::class, 'diet_plan_meal_id');
    }

    /**
     * Scope: Get meals by slot type
     */
    public function scopeBySlot($query, string $slot)
    {
        return $query->where('meal_slot', $slot);
    }

    /**
     * Scope: Order by meal time (breakfast → lunch → snack → dinner)
     */
    public function scopeOrderByMealTime($query)
    {
        return $query->orderByRaw(
            "CASE meal_slot WHEN 'Breakfast' THEN 1 WHEN 'Morning Snack' THEN 2 WHEN 'Lunch' THEN 3 WHEN 'Snack' THEN 4 WHEN 'Evening Snack' THEN 5 WHEN 'Dinner' THEN 6 ELSE 99 END"
        );
    }
}
