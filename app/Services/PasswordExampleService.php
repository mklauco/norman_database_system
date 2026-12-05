<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Generates the example password shown under password fields and remembers
 * the examples shown in this session, so the validation can refuse them.
 */
class PasswordExampleService
{
    public const SESSION_KEY = 'password_examples';

    private const REMEMBERED = 20;

    private const LENGTH = 12;

    private const LOWER = 'abcdefghijkmnpqrstuvwxyz';

    private const UPPER = 'ABCDEFGHJKLMNPQRSTUVWXYZ';

    private const DIGITS = '23456789';

    /**
     * Returns a new random example with upper- and lower-case letters and
     * digits, without look-alike characters, and stores it in the session.
     */
    public function generate(): string
    {
        $characters = [
            $this->pick(self::LOWER),
            $this->pick(self::UPPER),
            $this->pick(self::DIGITS),
        ];

        $all = self::LOWER.self::UPPER.self::DIGITS;

        while (count($characters) < self::LENGTH) {
            $characters[] = $this->pick($all);
        }

        for ($i = count($characters) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$characters[$i], $characters[$j]] = [$characters[$j], $characters[$i]];
        }

        $example = implode('', $characters);

        $examples = session()->get(self::SESSION_KEY, []);
        $examples[] = $example;
        session()->put(self::SESSION_KEY, array_slice($examples, -self::REMEMBERED));

        return $example;
    }

    public function wasShown(string $password): bool
    {
        return in_array($password, session()->get(self::SESSION_KEY, []), true);
    }

    private function pick(string $alphabet): string
    {
        return $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
}
