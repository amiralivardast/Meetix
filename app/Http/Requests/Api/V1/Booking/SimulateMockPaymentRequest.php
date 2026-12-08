<?php

namespace App\Http\Requests\Api\V1\Booking;

use App\Enums\UserRole;
use App\Models\Booking;
use Illuminate\Foundation\Http\FormRequest;

class SimulateMockPaymentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $booking = $this->route('booking');

        return app()->environment(['local', 'testing'])
            && $this->user()?->role === UserRole::CUSTOMER
            && $booking instanceof Booking
            && $booking->user_id === $this->user()->id;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'succeeds' => ['required', 'boolean'],
        ];
    }
}
