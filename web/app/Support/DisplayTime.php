<?php

namespace App\Support;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;

class DisplayTime
{
    public static function format(?DateTimeInterface $value, string $format = 'j M Y, g:i A'): ?string
    {
        return $value === null
            ? null
            : self::local($value)?->format($format);
    }

    public static function local(?DateTimeInterface $value): ?DateTimeImmutable
    {
        return $value === null
            ? null
            : DateTimeImmutable::createFromInterface($value)
                ->setTimezone(new DateTimeZone(config('app.display_timezone')));
    }

    public static function localInput(?DateTimeInterface $value): string
    {
        return self::format($value, 'Y-m-d\TH:i') ?? '';
    }

    public static function localToUtc(string $value): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat(
            '!Y-m-d\TH:i',
            $value,
            new DateTimeZone(config('app.display_timezone')),
        );
        $errors = DateTimeImmutable::getLastErrors();

        if (
            $date === false
            || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $date->format('Y-m-d\TH:i') !== $value
        ) {
            throw new InvalidArgumentException('The local date and time must use the Y-m-d\\TH:i format.');
        }

        return $date->setTimezone(new DateTimeZone(config('app.timezone')));
    }

    public static function localDayStartUtc(string $date): DateTimeImmutable
    {
        return self::parseLocalDate($date)
            ->setTimezone(new DateTimeZone(config('app.timezone')));
    }

    public static function localDayEndExclusiveUtc(string $date): DateTimeImmutable
    {
        return self::parseLocalDate($date)
            ->modify('+1 day')
            ->setTimezone(new DateTimeZone(config('app.timezone')));
    }

    private static function parseLocalDate(string $date): DateTimeImmutable
    {
        $parsed = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $date,
            new DateTimeZone(config('app.display_timezone')),
        );
        $errors = DateTimeImmutable::getLastErrors();

        if (
            $parsed === false
            || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $parsed->format('Y-m-d') !== $date
        ) {
            throw new InvalidArgumentException('The date must use the Y-m-d format.');
        }

        return $parsed;
    }
}
