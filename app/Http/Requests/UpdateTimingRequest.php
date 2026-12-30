<?php

namespace App\Http\Requests;

use App\Models\UpdateTiming;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateTimingRequest extends FormRequest
{
    // The route needs the update-timings permission (resource.permission); another company's timing is a 404
    public function authorize(): bool
    {
        $timing = $this->route('update_timing');
        abort_if(
            $timing instanceof UpdateTiming && ! UpdateTiming::query()->visibleTo($this->user())->whereKey($timing->id)->exists(),
            404
        );

        return true;
    }

    public function rules(): array
    {
        $rules = [
            // Every company's people give a work update this often (WorkUpdateSchedule)
            'updateInterval' => [
                'required', 'string', 'max:255',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $seconds = UpdateTiming::parseSeconds((string) $value);
                    if ($seconds === null) {
                        $fail('Enter a number of minutes or hours, e.g. 30 minutes or 2 hours.');
                    } elseif ($seconds < UpdateTiming::MIN_SECONDS) {
                        $fail('The update interval must be at least 1 minute.');
                    } elseif ($seconds > UpdateTiming::MAX_SECONDS) {
                        $fail('The update interval can be at most 24 hours.');
                    }
                },
            ],
        ];

        // Only a super admin picks the company (none = the default); anyone else's are always their own company's
        if ($this->user()->isSuperAdmin()) {
            $rules['organization_id'] = ['sometimes', 'nullable', 'integer', Rule::exists('organizations', 'id')];
        }

        return $rules;
    }

    /** One timing per company (and one default): it's what that company's people follow */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $timing = $this->route('update_timing');
            $organizationId = $this->targetOrganizationId();
            $taken = UpdateTiming::query()
                ->when($organizationId, fn ($q) => $q->where('organization_id', $organizationId), fn ($q) => $q->whereNull('organization_id'))
                ->when($timing instanceof UpdateTiming, fn ($q) => $q->whereKeyNot($timing->id))
                ->exists();

            if ($taken) {
                $superAdmin = $this->user()->isSuperAdmin();
                $validator->errors()->add(
                    $superAdmin ? 'organization_id' : 'updateInterval',
                    match (true) {
                        ! $superAdmin => 'Your company already has an update timing. Edit that one instead.',
                        $organizationId !== null => 'This organization already has an update timing. Edit that one instead.',
                        default => 'There is already a default update timing. Edit that one instead.',
                    }
                );
            }
        });
    }

    /** The company the timing will belong to */
    private function targetOrganizationId(): ?int
    {
        $timing = $this->route('update_timing');

        if (! $this->user()->isSuperAdmin()) {
            return $timing instanceof UpdateTiming ? $timing->organization_id : $this->user()->organization_id;
        }

        if ($this->has('organization_id')) {
            return $this->filled('organization_id') ? (int) $this->input('organization_id') : null;
        }

        return $timing instanceof UpdateTiming ? $timing->organization_id : null;
    }

    public function attributes(): array
    {
        return [
            'updateInterval' => 'update interval',
            'organization_id' => 'organization',
        ];
    }
}
