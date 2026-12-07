<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\AccCarClass;
use App\Models\Track;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Stringable;

class StoreAccProposalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, ValidationRule|Stringable|Closure|string>>
     */
    public function rules(): array
    {
        return [
            'track_id' => ['bail', 'required', 'integer', function (string $attribute, mixed $value, Closure $fail): void {
                if (! Track::query()->accProposable()->whereKey((int) $value)->exists()) {
                    $fail(__('props.errTrack'));
                }
            }],
            'category' => ['required', Rule::enum(AccCarClass::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'track_id.required' => __('props.errTrack'),
            'track_id.integer' => __('props.errTrack'),
            'category.required' => __('props.errCategory'),
            'category.enum' => __('props.errCategory'),
        ];
    }

    public function category(): AccCarClass
    {
        return AccCarClass::from((string) $this->validated('category'));
    }
}
