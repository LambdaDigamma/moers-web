<?php

namespace Modules\Fuel\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Fuel\Models\FuelReading;
use Modules\Fuel\Services\FuelHistory;

class FuelHistoryRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'grade' => ['sometimes', 'string', Rule::in(FuelReading::GRADES)],
            'period' => ['sometimes', 'string', Rule::in(FuelHistory::PERIODS)],
        ];
    }

    public function messages(): array
    {
        return [
            'grade.in' => 'Bitte E5, E10 oder Diesel auswählen.',
            'period.in' => 'Bitte einen gültigen Zeitraum auswählen.',
        ];
    }
}
