<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Actions\Servers\ApplyServerOverride;
use App\Enums\AccCarClass;
use App\Enums\AccSessionType;
use App\Enums\Game;
use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAccOverrideRequest extends FormRequest
{
    public const int MIN_SESSIONS = 1;

    public const int MAX_SESSIONS = 10;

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
            'server_name' => ['required', 'string', 'max:120'],
            'password' => ['nullable', 'string', 'max:64'],
            'clear_password' => ['sometimes', 'boolean'],
            'track' => ['required', 'string', Rule::exists('tracks', 'token')->where('game', Game::Acc->value)->where('active', true)],
            'car_group' => ['required', Rule::enum(AccCarClass::class)],
            'max_car_slots' => ['required', 'integer', 'between:1,110'],
            'ambient_temp' => ['required', 'integer', 'between:0,50'],
            'cloud_level' => ['required', 'numeric', 'between:0,1'],
            'rain' => ['required', 'numeric', 'between:0,1'],
            'weather_randomness' => ['required', 'integer', 'between:0,7'],
            'pre_race_waiting_time_seconds' => ['required', 'integer', 'between:30,3600'],
            'session_over_time_seconds' => ['required', 'integer', 'between:10,3600'],
            'sessions' => ['required', 'array', 'min:'.self::MIN_SESSIONS, 'max:'.self::MAX_SESSIONS],
            'sessions.*.hour_of_day' => ['required', 'integer', 'between:0,23'],
            'sessions.*.day_of_weekend' => ['required', 'integer', 'between:1,3'],
            'sessions.*.time_multiplier' => ['required', 'integer', 'between:0,24'],
            'sessions.*.session_type' => ['required', Rule::enum(AccSessionType::class)],
            'sessions.*.session_duration_minutes' => ['required', 'integer', 'between:1,1440'],
            'until' => ['nullable', 'date_format:'.ApplyServerOverride::UNTIL_FORMAT],
        ];
    }

    /**
     * @return array<int, Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $types = array_map(fn (mixed $session): mixed => is_array($session) ? ($session['session_type'] ?? null) : null, (array) $this->input('sessions'));

                if (! in_array(AccSessionType::Practice->value, $types, true) && ! in_array(AccSessionType::Qualifying->value, $types, true)) {
                    $validator->errors()->add('sessions', __('admin.accOverride.errPracticeOrQualifying'));
                }
            },
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function accInput(): array
    {
        return $this->validated() + ['clear_password' => false];
    }
}
