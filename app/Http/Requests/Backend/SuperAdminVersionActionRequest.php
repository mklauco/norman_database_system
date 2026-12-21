<?php

declare(strict_types=1);

namespace App\Http\Requests\Backend;

/**
 * A version action that only a super_admin may do: the toggle, the processing details and the rejection.
 */
abstract class SuperAdminVersionActionRequest extends VersionActionRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('super_admin') ?? false;
    }
}
