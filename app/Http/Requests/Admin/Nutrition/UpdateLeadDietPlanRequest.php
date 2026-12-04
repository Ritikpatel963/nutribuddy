<?php

namespace App\Http\Requests\Admin\Nutrition;

class UpdateLeadDietPlanRequest extends ReviewLeadDietPlanRequest
{
    public function rules(): array
    {
        return [
            'foods' => ['required', 'array'], 'foods.*' => ['integer', 'exists:foods,id'],
            'supplement_product_ids' => ['nullable', 'array'], 'supplement_product_ids.*' => ['integer', 'exists:products,id'],
            'supplement_recommendations' => ['nullable', 'array'],
            'supplement_recommendations.*.flavour' => ['nullable', 'string', 'max:255'],
            'supplement_recommendations.*.dosage' => ['nullable', 'string', 'max:255'],
            'supplement_recommendations.*.routine' => ['nullable', 'string', 'max:255'],
            'supplement_recommendations.*.note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
