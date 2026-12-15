<?php

declare(strict_types=1);

namespace Tests\Fuzz\Support;

/**
 * Who sends the request, as far as record visibility is concerned.
 */
final class Actor
{
    /**
     * @param  list<string>  $roles
     */
    public function __construct(
        public readonly string $label,
        public readonly ?int $userId = null,
        public readonly array $roles = [],
    ) {}

    public static function anonymous(): self
    {
        return new self('anonymous');
    }

    public function isAnonymous(): bool
    {
        return $this->userId === null;
    }

    public function isSuper(): bool
    {
        return in_array('super_admin', $this->roles, true);
    }

    public function isAdmin(): bool
    {
        return $this->isSuper() || in_array('admin', $this->roles, true);
    }

    public function seesProtected(): bool
    {
        return in_array('admin', $this->roles, true) || in_array('empodat', $this->roles, true);
    }
}
