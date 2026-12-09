<?php

namespace App\Http\Requests\Api\V1\Event;

use App\Models\Event;
use Illuminate\Foundation\Http\FormRequest;

class DeleteEventImageRequest extends FormRequest
{
    public function authorize(): bool
    {
        $event = $this->route('event');

        return $event instanceof Event
            && ($this->user()?->can('update', $event) ?? false);
    }

    public function rules(): array
    {
        return [];
    }
}
