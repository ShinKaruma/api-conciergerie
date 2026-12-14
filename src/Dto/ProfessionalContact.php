<?php

declare(strict_types=1);

namespace App\Dto;

final class ProfessionalContact
{
    public static function email(string $input): ?string
    {
        $email = trim($input);
        if ($email === '') {
            return null;
        }
        if (strlen($email) > 180 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('invalid_professional_email');
        }

        return $email;
    }

    public static function phone(string $input): ?string
    {
        $phone = trim($input);
        if ($phone === '') {
            return null;
        }
        $digits = preg_replace('/[^0-9]/', '', $phone);
        if (strlen($phone) > 80 || !preg_match('/^\+?[0-9(). -]+$/D', $phone)
            || strlen($digits) < 3 || strlen($digits) > 20) {
            throw new \InvalidArgumentException('invalid_professional_phone');
        }

        return $phone;
    }
}
