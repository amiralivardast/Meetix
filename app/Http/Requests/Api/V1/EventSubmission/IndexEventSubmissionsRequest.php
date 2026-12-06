<?php

namespace App\Http\Requests\Api\V1\EventSubmission;

use App\Enums\EventSubmissionStatus;
use App\Enums\EventSubmissionType;
use App\Models\EventSubmission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class IndexEventSubmissionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('viewAny', EventSubmission::class);

        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['sometimes', 'string', Rule::enum(EventSubmissionStatus::class)],
            'type' => ['sometimes', 'string', Rule::enum(EventSubmissionType::class)],
            'search' => ['sometimes', 'string', 'max:255'],
        ];
    }
}
