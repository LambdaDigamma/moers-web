<?php

namespace Modules\Festival\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

class AppConfigRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'platform' => ['required', 'string', Rule::in(self::platforms())],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $platforms = Arr::join(self::platforms(), ', ', ' or ');

        return [
            'platform.required' => "Name the platform of the app: {$platforms}.",
            'platform.in' => "The platform must be {$platforms}.",
        ];
    }

    /**
     * The platforms with app settings: the keys of `festival.app_update`. The documented enum
     * of the `platform` parameter is checked against them in the contract tests.
     *
     * @return list<string>
     */
    public static function platforms(): array
    {
        return array_map('strval', array_keys((array) config('festival.app_update', [])));
    }
}
