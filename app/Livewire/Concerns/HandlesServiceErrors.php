<?php

namespace App\Livewire\Concerns;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/** Turns service-layer failures into field errors and toasts instead of error pages. */
trait HandlesServiceErrors
{
    protected function toast(string $message, string $type = 'success'): void
    {
        $this->dispatch('toast', type: $type, message: $message);
    }

    /**
     * Copy a ValidationException thrown by a service onto this component's error bag.
     *
     * @param  array<string, string>  $map  service key => form field
     */
    protected function failWith(ValidationException $e, array $map = [], string $fallback = 'form'): void
    {
        foreach ($e->errors() as $key => $messages) {
            $this->addError($map[$key] ?? $key, $messages[0]);
        }
        // Make sure the person sees something even if the key has no input on screen.
        $this->toast($e->validator?->errors()->first() ?? collect($e->errors())->flatten()->first() ?? 'Please check the form.', 'error');
    }

    protected function denied(AuthorizationException $e): void
    {
        $this->toast($e->getMessage() ?: 'You are not allowed to do that.', 'error');
    }
}
