<?php

namespace App\Http\Requests\Api\V1\Event;

use App\Enums\EventStatus;
use App\Models\Event;
use App\Rules\JalaliDateRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexEventsRequest extends FormRequest
{
    public function authorize(): bool
    {
        if ($this->routeIs('api.v1.my-events.index')) {
            return $this->user()?->can('viewOwn', Event::class) ?? false;
        }

        if ($this->routeIs('api.v1.admin.events.index')) {
            return $this->user()?->can('manageAny', Event::class) ?? false;
        }

        return true;
    }

    public function rules(): array
    {
        return [
            'search' => ['sometimes', 'string', 'max:255'],
            'category_id' => ['sometimes', 'integer'],
            'location' => ['sometimes', 'string', 'max:255'],
            'start_from' => ['sometimes', new JalaliDateRule],
            'start_to' => ['sometimes', new JalaliDateRule],
            'status' => ['sometimes', 'string', Rule::enum(EventStatus::class)],
            'organizer_id' => ['sometimes', 'integer'],
        ];
    }
}
