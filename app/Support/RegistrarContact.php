<?php

namespace App\Support;

use App\Models\Setting;
use Throwable;

/**
 * How to reach the registrar's office, as set in System Settings: email, phone, office and hours.
 * Shown in the "Ask the registrar's office" window on the sign-in pages, and as one line on PDFs and notices.
 *
 * Older installations kept one free-text "Registrar contact" (registrar_contact): it is still read,
 * as the email when it looks like one and otherwise as the phone, until the new fields are saved.
 */
final class RegistrarContact
{
    public const FIELDS = ['registrar_email', 'registrar_phone', 'registrar_office', 'registrar_hours'];
    public const LEGACY = 'registrar_contact';

    /** Never throws: the sign-in page must load even before the database is ready. */
    private static function setting(string $name): string
    {
        try {
            return trim((string) Setting::get($name, ''));
        } catch (Throwable) {
            return '';
        }
    }

    /** @return array{email: string, phone: string, office: string, hours: string} */
    public static function details(): array
    {
        $details = [
            'email' => self::setting('registrar_email'),
            'phone' => self::setting('registrar_phone'),
            'office' => self::setting('registrar_office'),
            'hours' => self::setting('registrar_hours'),
        ];

        if ($details['email'] === '' && $details['phone'] === '' && ($legacy = self::setting(self::LEGACY)) !== '') {
            $details[filter_var($legacy, FILTER_VALIDATE_EMAIL) ? 'email' : 'phone'] = $legacy;
        }

        return $details;
    }

    public static function any(): bool
    {
        return collect(self::details())->filter()->isNotEmpty();
    }

    /** Email and phone on one line (for PDF headers and notices), or '' when neither is set. */
    public static function line(): string
    {
        $details = self::details();

        return collect([$details['email'], $details['phone']])->filter()->implode(' · ');
    }

    /** A phone number as a tel: link (digits and a leading +). With several numbers ("… / …"), the first one. */
    public static function telHref(string $phone): string
    {
        $first = trim(preg_split('#[/,;]| or #i', $phone)[0]);

        return 'tel:' . preg_replace('/(?!^\+)[^\d]/', '', $first);
    }
}
