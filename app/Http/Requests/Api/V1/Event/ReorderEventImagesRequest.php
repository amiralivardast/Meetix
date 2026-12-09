<?php

namespace App\Http\Requests\Api\V1\Event;

use App\Models\Event;
use Illuminate\Foundation\Http\FormRequest;

class ReorderEventImagesRequest extends FormRequest
{
    public function authorize(): bool
    {
        $event = $this->route('event');

        return $event instanceof Event
            && ($this->user()?->can('update', $event) ?? false);
    }

    public function rules(): array
    {
        return [
            'image_ulids' => ['required', 'array', 'min:1', 'max:5'],
            'image_ulids.*' => ['required', 'string', 'distinct'],
        ];
    }
}
