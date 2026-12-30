<?php

namespace App\Rules;

use App\Models\Organization;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Fails when a company with this name is already registered (Organization::findByName, which ignores
 * case, spacing and punctuation). A company is registered once, by its owner; its other people are
 * added by its admin on My Team.
 */
class CompanyNotRegistered implements ValidationRule
{
    /**
     * @param  int|null  $exceptId  the company being renamed, which may keep its own name
     * @param  string  $hint  what the person can do instead, added after the message
     */
    public function __construct(
        private readonly ?int $exceptId = null,
        private readonly string $hint = '',
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        $existing = Organization::findByName($value, $this->exceptId);

        if ($existing) {
            $fail(trim("The company \"{$existing->name}\" is already registered. {$this->hint}"));
        }
    }
}
