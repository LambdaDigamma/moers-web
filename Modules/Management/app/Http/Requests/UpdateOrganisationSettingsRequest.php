<?php

namespace Modules\Management\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Modules\Management\Models\Organisation;

class UpdateOrganisationSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->organisation()) ?? false;
    }

    public function organisation(): Organisation
    {
        return $this->route('organisation');
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'description' => ['nullable', 'string', 'max:10000'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:64', 'regex:/^[0-9+()\\/.\\-\\s]+$/'],
            'website_url' => ['nullable', 'url:http,https', 'max:255'],
            'street' => ['nullable', 'string', 'max:255'],
            'postcode' => ['nullable', 'string', 'max:20'],
            'city' => ['nullable', 'string', 'max:255'],
            'logo' => ['nullable', 'image', 'max:5120'],
            'remove_logo' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Bitte gib einen Namen für die Organisation an.',
            'name.min' => 'Der Name muss mindestens 2 Zeichen lang sein.',
            'name.max' => 'Der Name darf höchstens 255 Zeichen lang sein.',
            'description.max' => 'Die Beschreibung darf höchstens 10.000 Zeichen lang sein.',
            'email.email' => 'Bitte gib eine gültige E-Mail-Adresse an.',
            'email.max' => 'Die E-Mail-Adresse darf höchstens 255 Zeichen lang sein.',
            'phone.regex' => 'Bitte gib eine gültige Telefonnummer an.',
            'phone.max' => 'Die Telefonnummer darf höchstens 64 Zeichen lang sein.',
            'website_url.url' => 'Bitte gib eine gültige Website-URL mit http oder https an.',
            'website_url.max' => 'Die Website-URL darf höchstens 255 Zeichen lang sein.',
            'street.max' => 'Die Straße darf höchstens 255 Zeichen lang sein.',
            'postcode.max' => 'Die Postleitzahl darf höchstens 20 Zeichen lang sein.',
            'city.max' => 'Der Ort darf höchstens 255 Zeichen lang sein.',
            'logo.image' => 'Das Logo muss ein Bild sein.',
            'logo.max' => 'Das Logo darf höchstens 5 MB groß sein.',
        ];
    }

    /**
     * The validated attributes ready for the model; the description column is not nullable.
     *
     * @return array{name: string, description: string, email: ?string, phone: ?string, website_url: ?string, street: ?string, postcode: ?string, city: ?string}
     */
    public function organisationAttributes(): array
    {
        return [
            ...Arr::except($this->validated(), ['logo', 'remove_logo']),
            'description' => $this->validated('description') ?? '',
        ];
    }
}
