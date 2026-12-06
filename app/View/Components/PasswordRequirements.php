<?php

declare(strict_types=1);

namespace App\View\Components;

use App\Services\PasswordExampleService;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/**
 * Grey hint under a new-password field: the password rules and a fresh
 * example that the validation refuses.
 */
class PasswordRequirements extends Component
{
    public readonly string $example;

    public function __construct(PasswordExampleService $passwordExamples)
    {
        $this->example = $passwordExamples->generate();
    }

    public function render(): View|Closure|string
    {
        return view('components.password-requirements');
    }
}
