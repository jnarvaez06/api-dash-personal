<?php

namespace App\Http\Requests\Goals;

class UpdateGoalRequest extends StoreGoalRequest
{
    /**
     * Mismas reglas que al crear, con todos los campos opcionales.
     */
    public function rules(): array
    {
        return [
            'description' => 'sometimes|required|string|max:255',
            'target_amount' => 'sometimes|required|numeric|min:0.01|max:9999999999999.99',
        ] + parent::rules();
    }
}
